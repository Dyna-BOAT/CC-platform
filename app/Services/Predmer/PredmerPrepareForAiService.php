<?php

namespace App\Services\Predmer;

use App\Http\Adapter\TenderStorage;
use App\Models\Kategorije\GrupaRadova;
use App\Models\PredmerPrepareDraft;
use App\Models\PredmerPrepareDraftSource;
use App\Models\Project;
use App\Services\Predmer\Contracts\PredmerAiEnrichmentAgent;
use App\Support\PredmerSheetClassifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class PredmerPrepareForAiService
{
    public function __construct(
        private readonly TenderStorage $storage,
        private readonly TenderPredmerFileCollector $fileCollector,
        private readonly PredmerExcelReader $excelReader,
        private readonly PredmerZipExtractor $zipExtractor,
        private readonly PredmerRowNormalizer $normalizer,
        private readonly PredmerRowMerger $rowMerger,
        private readonly PredmerRowSorter $sorter,
        private readonly PredmerQuantityResolver $quantityResolver,
        private readonly PredmerAiEnrichmentAgent $aiAgent,
        private readonly PredmerLocalUploadService $localUpload,
        private readonly PredmerPdfReader $pdfReader,
    ) {}

    /**
     * @return array{entries: list<array<string, mixed>>, grouped_by_sheet: array<string, list<array<string, mixed>>>}
     */
    public function discoverSheets(Project $project): array
    {
        $files = $this->resolveFiles($project);
        if ($files === []) {
            return ['entries' => [], 'grouped_by_sheet' => []];
        }

        $grupe = GrupaRadova::query()->orderBy('naziv')->get(['id', 'sifra', 'naziv']);
        $entries = [];
        $temps = [];

        try {
            foreach ($files as $file) {
                if ($file['extension'] === 'pdf') {
                    $sheet = $this->pdfReader->virtualSheetName($file['name']);
                    $entry = $this->sheetEntry($file, $file['name'], $sheet, $grupe);
                    $entry['source_kind'] = 'pdf';
                    $entry['default_selected'] = PredmerPdfReader::looksLikePredmerName($file['name']);
                    $entries[] = $entry;
                    continue;
                }

                if ($file['extension'] === 'zip') {
                    $z = $this->openLocalCopy($file, $temps);
                    foreach ($this->zipExtractor->extractExcelFiles($z) as $inner) {
                        $temps[] = $inner;
                        $innerName = basename($inner);
                        foreach ($this->excelReader->listSheetNames($inner) as $sheet) {
                            $entries[] = $this->sheetEntry($file, $innerName, $sheet, $grupe);
                        }
                    }
                    continue;
                }

                $local = $this->openLocalCopy($file, $temps);
                foreach ($this->excelReader->listSheetNames($local) as $sheet) {
                    $entries[] = $this->sheetEntry($file, $file['name'], $sheet, $grupe);
                }
            }
        } finally {
            $this->cleanupTemps($temps, $files);
        }

        $categorized = $this->categorizedSheetKeys($project);
        foreach ($entries as &$entry) {
            $entry['kategorije_obradjene'] = $this->sheetWasCategorized($entry, $categorized);
        }
        unset($entry);

        $grouped = [];
        foreach ($entries as $entry) {
            $grouped[$entry['sheet']][] = $entry;
        }
        ksort($grouped, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'entries' => $entries,
            'grouped_by_sheet' => $grouped,
        ];
    }

    /**
     * @param  list<string>|null  $selectedSheetKeys  npr. ["path/to/file.xlsx::KLIMATIZACIJA"]
     * @param  array<string, int>  $sheetGrupaMap  sheet key => grupa_radova_id (eksplicitni izbor sa forme)
     */
    public function prepare(
        Project $project,
        bool $runAi = true,
        ?array $selectedSheetKeys = null,
        array $sheetGrupaMap = []
    ): array {
        $tender = $project->tender;
        $files = $this->resolveFiles($project);
        if ($files === []) {
            throw new \RuntimeException(
                'Nema predmera u dokumentaciji ni sačuvanog fajla. Uploadujte dokument ispod.'
            );
        }

        $sources = [
            'scan_paths' => [[
                'label' => 'dokumentacija_i_arhiva',
                'path' => $this->localUpload->relativeDir($project),
            ]],
            'prihvacena_ponuda' => null,
        ];
        $resolved = [
            'folder_path' => $this->localUpload->relativeDir($project),
            'verzija_br' => null,
            'source_label' => 'dokumentacija_i_arhiva',
            'prihvacena' => false,
        ];

        $grupeById = GrupaRadova::query()
            ->orderBy('naziv')
            ->get(['id', 'sifra', 'naziv'])
            ->keyBy('id');

        $rawRows = [];
        $temps = [];
        $loadedSheets = [];
        $loadedSheetEntries = [];
        try {
            foreach ($files as $file) {
                $sheetFilter = $this->sheetFilterForFile($file['path'], $selectedSheetKeys);
                if ($sheetFilter === []) {
                    continue;
                }
                if (
                    ($file['extension'] ?? '') === 'pdf'
                    && ($selectedSheetKeys === null || $selectedSheetKeys === [])
                    && ! PredmerPdfReader::looksLikePredmerName($file['name'] ?? '')
                ) {
                    continue;
                }

                $fileLabel = $file['name'];
                if (! empty($file['source_label'])) {
                    $fileLabel = '['.$file['source_label'].'] '.$fileLabel;
                }
                if ($file['extension'] === 'zip') {
                    $z = $this->openLocalCopy($file, $temps);
                    foreach ($this->zipExtractor->extractExcelFiles($z) as $inner) {
                        $temps[] = $inner;
                        $innerLabel = $fileLabel.'::'.basename($inner);
                        $this->readInto(
                            $inner,
                            $innerLabel,
                            $rawRows,
                            $sheetFilter,
                            $loadedSheets,
                            $loadedSheetEntries,
                            $file['path'],
                            $sheetGrupaMap,
                            $grupeById,
                            basename($inner)
                        );
                    }
                    continue;
                }
                $local = $this->openLocalCopy($file, $temps);
                $this->readInto(
                    $local,
                    $fileLabel,
                    $rawRows,
                    $sheetFilter,
                    $loadedSheets,
                    $loadedSheetEntries,
                    $file['path'],
                    $sheetGrupaMap,
                    $grupeById,
                    $file['name']
                );
            }
        } finally {
            $this->cleanupTemps($temps, $files);
        }

        $normalized = [];
        foreach ($rawRows as $item) {
            $grupaNaziv = $item['grupa_radova_naziv']
                ?? $item['sheet'];
            $meta = [
                'source_file' => $item['source_file'],
                'source_sheet' => $item['sheet'],
                'source_row' => $item['row_number'],
                'grupa_radova' => $grupaNaziv,
                'grupa_radova_id' => $item['grupa_radova_id'] ?? null,
                'grupa_radova_sifra' => $item['grupa_radova_sifra'] ?? null,
                'file_path' => $item['file_path'] ?? null,
            ];
            $row = $this->normalizer->normalize($item['cells'], $meta);
            $gridValues = array_values($item['grid_values'] ?? []);
            $gridHeaders = array_values($item['grid_headers'] ?? []);
            if (! $row) {
                $text = trim(implode(' ', array_filter(array_map(
                    fn ($value) => is_scalar($value) ? trim((string) $value) : '',
                    $gridValues
                ), fn ($value) => $value !== '')));
                if ($text === '') {
                    continue;
                }
                $row = array_merge($meta, [
                    'row_type' => 'kontekst',
                    'opis_aktivnosti' => mb_substr($text, 0, 500),
                ]);
            }
            $row['grid_headers'] = $gridHeaders;
            $row['grid_values'] = $gridValues;
            $row['file_path'] = $item['file_path'] ?? ($row['file_path'] ?? null);
            $normalized[] = $row;
        }
        if (empty($normalized)) {
            throw new \RuntimeException('Nijedan red predmera nije prepoznat za izabrane grupe (sheet-ove).');
        }

        // Jedna Excel pozicija često zauzima više fizičkih redova: nastavak opisa,
        // dimenzija/podpozicija, JM i količina. Prvo ih spojimo, pa tek onda
        // sortiramo i rešavamo konačnu količinu.
        $merged = $this->rowMerger->merge($normalized);
        $rows = $this->quantityResolver->resolve($this->sorter->sort($merged));
        usort($rows, function (array $a, array $b): int {
            $file = strcmp((string) ($a['source_file'] ?? ''), (string) ($b['source_file'] ?? ''));
            if ($file !== 0) {
                return $file;
            }
            $sheet = strcmp((string) ($a['source_sheet'] ?? ''), (string) ($b['source_sheet'] ?? ''));
            if ($sheet !== 0) {
                return $sheet;
            }

            return ((int) ($a['source_row'] ?? 0)) <=> ((int) ($b['source_row'] ?? 0));
        });
        foreach ($rows as $index => &$ordered) {
            $ordered['sort_index'] = $index + 1;
        }
        unset($ordered);
        $stats = [];
        foreach ($rows as $r) {
            $st = $r['kolicina_status'] ?? 'ok';
            $stats[$st] = ($stats[$st] ?? 0) + 1;
        }

        $payload = [
            'meta' => array_merge($resolved, [
                'project_id' => $project->id,
                'project_name' => $project->name,
                'tender_id' => $tender?->id,
                'files_scanned' => count($files),
                'scan_sources' => array_map(fn ($s) => [
                    'label' => $s['label'],
                    'path' => $s['path'],
                    'prihvacena' => $s['prihvacena'] ?? false,
                ], $sources['scan_paths']),
                'prihvacena_ponuda_verzija' => $sources['prihvacena_ponuda']?->verzija_br,
                'selected_sheets' => $selectedSheetKeys ?? [],
                'sheet_grupa_map' => $sheetGrupaMap,
                'loaded_sheets' => $loadedSheets,
                'loaded_sheet_entries' => array_values($loadedSheetEntries),
                'row_count_sorted' => count($rows),
                'kolicina_stats' => $stats,
                'prepared_at' => now()->toIso8601String(),
                'source' => $tender ? 'drive' : 'local',
            ]),
            'rows' => $rows,
            'warnings' => [],
        ];

        return $runAi ? $this->aiAgent->enrich($payload) : $payload;
    }

    /**
     * @return list<array{path: string, name: string, extension: string, source_label?: string, local_path?: string}>
     */
    private function resolveFiles(Project $project): array
    {
        $files = $this->localUpload->listFiles($project);
        $tender = $project->tender;
        if (! $tender) {
            return $files;
        }

        $seen = [];
        foreach ($files as $file) {
            $seen[mb_strtolower((string) $file['name'])] = true;
        }
        foreach ($this->collectPredmerFiles($tender) as $file) {
            $name = mb_strtolower((string) ($file['name'] ?? ''));
            if ($name !== '' && isset($seen[$name])) {
                continue;
            }
            $seen[$name] = true;
            $files[] = $file;
        }

        return $files;
    }

    /**
     * Dokumentacija tendera, bez foldera ponuda.
     *
     * @return array{files: list<array<string, mixed>>, scan_sources: list<array<string, mixed>>, error: ?string}
     */
    public function documentationStatus(Project $project): array
    {
        $tender = $project->tender;
        if (! $tender) {
            return ['files' => [], 'scan_sources' => [], 'error' => null];
        }

        $scan = [[
            'path' => 'Tenderi/'.$tender->name,
            'label' => 'dokumentacija',
            'exclude_dirs' => ['Tenderske Ponude', 'ZapisniciSastanaka'],
        ]];

        try {
            return [
                'files' => $this->fileCollector->collectFromSources($scan),
                'scan_sources' => $scan,
                'error' => null,
            ];
        } catch (\Throwable $e) {
            return ['files' => [], 'scan_sources' => $scan, 'error' => $e->getMessage()];
        }
    }

    /**
     * @return array<string, true> imena fajlova koja su već prošla pripremu
     */
    public function processedFileNames(Project $project): array
    {
        if (! Schema::hasTable('predmer_prepare_draft_sources')) {
            return [];
        }

        $draftIds = PredmerPrepareDraft::query()
            ->where('project_id', $project->id)
            ->pluck('id');
        if ($draftIds->isEmpty()) {
            return [];
        }

        $names = [];
        $sources = PredmerPrepareDraftSource::query()
            ->whereIn('predmer_prepare_draft_id', $draftIds)
            ->get(['source_file', 'file_path']);
        foreach ($sources as $source) {
            foreach ([$source->source_file, $source->file_path] as $raw) {
                $base = mb_strtolower(trim(basename((string) $raw)));
                if ($base !== '' && $base !== '.' && $base !== '..') {
                    $names[$base] = true;
                }
            }
        }

        return $names;
    }

    /**
     * @param  array{path: string, name: string, extension: string, local_path?: string}  $file
     * @param  list<string>  $temps
     */
    private function openLocalCopy(array $file, array &$temps): string
    {
        if (! empty($file['local_path']) && is_file($file['local_path'])) {
            return $file['local_path'];
        }

        $local = $this->storage->downloadToTempFile($file['path']);
        $temps[] = $local;

        return $local;
    }

    /**
     * @param  list<string>  $temps
     * @param  list<array{local_path?: string}>  $files
     */
    private function cleanupTemps(array $temps, array $files): void
    {
        $keep = [];
        foreach ($files as $f) {
            if (! empty($f['local_path'])) {
                $keep[$f['local_path']] = true;
            }
        }
        foreach ($temps as $t) {
            if (isset($keep[$t])) {
                continue;
            }
            @is_file($t) && @unlink($t);
        }
    }

    /**
     * @return list<array{path: string, name: string, extension: string, source_label?: string}>
     */
    private function collectPredmerFiles($tender): array
    {
        return $this->fileCollector->collectFromSources([[
            'path' => 'Tenderi/'.$tender->name,
            'label' => 'dokumentacija',
            'exclude_dirs' => ['Tenderske Ponude', 'ZapisniciSastanaka'],
        ]]);
    }

    /**
     * Sheetovi čiji redovi u pripremi već imaju kategoriju, pre generisanja dinamike.
     *
     * @return array<string, true>
     */
    private function categorizedSheetKeys(Project $project): array
    {
        if (! Schema::hasTable('predmer_prepare_drafts') || ! Schema::hasTable('predmer_prepare_draft_sources')) {
            return [];
        }

        $draftIds = PredmerPrepareDraft::query()
            ->where('project_id', $project->id)
            ->pluck('id');
        if ($draftIds->isEmpty()) {
            return [];
        }

        $keys = [];
        if (Schema::hasTable('predmer_prepare_draft_rows')) {
            $sources = PredmerPrepareDraftSource::query()
                ->whereIn('predmer_prepare_draft_id', $draftIds)
                ->whereHas('rows', function ($query) {
                    $query->whereNotNull('grupa_radova_id')
                        ->orWhereNotNull('vrsta_radova_id')
                        ->orWhereNotNull('pozicija_radova_id')
                        ->orWhereNotNull('podpozicija_radova_id');
                })
                ->get(['file_path', 'source_sheet', 'source_file']);

            foreach ($sources as $source) {
                $sheet = trim((string) $source->source_sheet);
                if ($sheet === '') {
                    continue;
                }
                $path = trim((string) $source->file_path);
                $file = trim((string) $source->source_file);
                if ($path !== '') {
                    $keys[$path.'::'.$sheet] = true;
                }
                if ($file !== '') {
                    $keys[mb_strtolower($file).'::'.mb_strtolower($sheet)] = true;
                }
            }
        }

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $entry
     * @param  array<string, true>  $keys
     */
    private function sheetWasCategorized(array $entry, array $keys): bool
    {
        $key = (string) ($entry['key'] ?? '');
        if ($key !== '' && isset($keys[$key])) {
            return true;
        }
        $file = mb_strtolower(trim((string) ($entry['file_name'] ?? '')));
        $sheet = mb_strtolower(trim((string) ($entry['sheet'] ?? '')));
        if ($file !== '' && $sheet !== '' && isset($keys[$file.'::'.$sheet])) {
            return true;
        }

        return false;
    }

    /**
     * @param  array{path: string, name: string, extension: string, source_label?: string}  $file
     * @param  Collection<int, GrupaRadova>  $grupe
     * @return array<string, mixed>
     */
    private function sheetEntry(array $file, string $displayFileName, string $sheet, Collection $grupe): array
    {
        $grupa = $this->matchGrupaRadova($sheet, $grupe);

        return [
            'key' => $file['path'].'::'.$sheet,
            'file_path' => $file['path'],
            'file_name' => $displayFileName,
            'source_label' => $file['source_label'] ?? null,
            'sheet' => $sheet,
            'grupa_radova_id' => $grupa?->id,
            'grupa_radova_naziv' => $grupa?->naziv,
            'grupa_radova_sifra' => $grupa?->sifra,
            'default_selected' => PredmerSheetClassifier::isLikelyPositionSheet($sheet),
            'source_kind' => strtolower((string) ($file['extension'] ?? '')) === 'pdf' ? 'pdf' : 'excel',
        ];
    }

    /**
     * @param  list<string>|null  $selectedSheetKeys
     * @return list<string>|null  null = svi sheet-ovi u fajlu
     */
    private function sheetFilterForFile(string $filePath, ?array $selectedSheetKeys): ?array
    {
        if ($selectedSheetKeys === null || $selectedSheetKeys === []) {
            return null;
        }

        $sheets = [];
        foreach ($selectedSheetKeys as $key) {
            if (! is_string($key) || ! str_contains($key, '::')) {
                continue;
            }
            [$path, $sheet] = explode('::', $key, 2);
            if ($path === $filePath && trim($sheet) !== '') {
                $sheets[] = $sheet;
            }
        }

        return $sheets;
    }

    /**
     * @param  list<string>|null  $sheetFilter
     * @param  array<string, int>  $loadedSheets
     * @param  array<int, array<string, mixed>>  $loadedSheetEntries
     * @param  array<string, int>  $sheetGrupaMap
     * @param  Collection<int|string, GrupaRadova>  $grupeById
     */
    private function readInto(
        string $local,
        string $label,
        array &$rawRows,
        ?array $sheetFilter,
        array &$loadedSheets,
        array &$loadedSheetEntries,
        string $filePath,
        array $sheetGrupaMap,
        Collection $grupeById,
        string $sourceFileName = ''
    ): void {
        $ext = strtolower(pathinfo($sourceFileName !== '' ? $sourceFileName : $local, PATHINFO_EXTENSION));
        $parsed = $ext === 'pdf'
            ? $this->pdfReader->readFile($local, $sourceFileName !== '' ? $sourceFileName : $label, $sheetFilter)
            : $this->excelReader->readFile($local, $sheetFilter);

        foreach ($parsed as $item) {
            $loadedSheets[$item['sheet']] = ($loadedSheets[$item['sheet']] ?? 0) + 1;
            $sheetKey = $filePath.'::'.$item['sheet'];
            $grupaId = isset($sheetGrupaMap[$sheetKey]) ? (int) $sheetGrupaMap[$sheetKey] : 0;
            $grupa = $grupaId > 0 ? ($grupeById->get($grupaId) ?? null) : null;

            if (! $grupa) {
                $grupa = $this->matchGrupaRadova($item['sheet'], $grupeById);
            }

            if (! isset($loadedSheetEntries[$sheetKey])) {
                $loadedSheetEntries[$sheetKey] = [
                    'key' => $sheetKey,
                    'file_path' => $filePath,
                    'file_name' => $label,
                    'source_label' => null,
                    'sheet' => $item['sheet'],
                    'grupa_radova_id' => $grupa?->id,
                    'grupa_radova_naziv' => $grupa?->naziv,
                    'grupa_radova_sifra' => $grupa?->sifra,
                ];
            }

            $rawRows[] = [
                'source_file' => $label,
                'sheet' => $item['sheet'],
                'row_number' => $item['row_number'],
                'cells' => $item['cells'],
                'file_path' => $filePath,
                'grupa_radova_id' => $grupa?->id,
                'grupa_radova_naziv' => $grupa?->naziv,
                'grupa_radova_sifra' => $grupa?->sifra,
                'grid_headers' => array_values($item['grid_headers'] ?? []),
                'grid_values' => array_values($item['grid_values'] ?? []),
            ];
        }
    }

    /**
     * @param  Collection<int, GrupaRadova>  $grupe
     */
    private function matchGrupaRadova(string $sheetName, Collection $grupe): ?GrupaRadova
    {
        $needle = mb_strtolower(trim($sheetName));
        if ($needle === '') {
            return null;
        }

        foreach ($grupe as $grupa) {
            $naziv = mb_strtolower(trim((string) $grupa->naziv));
            if ($naziv !== '' && $naziv === $needle) {
                return $grupa;
            }
        }

        foreach ($grupe as $grupa) {
            $naziv = mb_strtolower(trim((string) $grupa->naziv));
            if ($naziv !== '' && (str_contains($needle, $naziv) || str_contains($naziv, $needle))) {
                return $grupa;
            }
        }

        return null;
    }
}
