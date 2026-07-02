<?php

namespace App\Services\Predmer;

use App\Http\Adapter\TenderStorage;
use App\Models\Project;
use App\Services\Predmer\Contracts\PredmerAiEnrichmentAgent;

class PredmerPrepareForAiService
{
    public function __construct(
        private readonly TenderStorage $storage,
        private readonly TenderLatestPonudaPathResolver $pathResolver,
        private readonly TenderPredmerFileCollector $fileCollector,
        private readonly PredmerExcelReader $excelReader,
        private readonly PredmerZipExtractor $zipExtractor,
        private readonly PredmerRowNormalizer $normalizer,
        private readonly PredmerRowSorter $sorter,
        private readonly PredmerQuantityResolver $quantityResolver,
        private readonly PredmerAiEnrichmentAgent $aiAgent,
    ) {}

    public function prepare(Project $project, bool $runAi = true): array
    {
        $tender = $project->tender;
        if (!$tender) {
            throw new \RuntimeException('Projekat nema tender.');
        }
        $sources = $this->pathResolver->resolveSources($tender);
        $resolved = $this->pathResolver->resolve($tender);
        $files = $this->fileCollector->collectFromSources($sources['scan_paths']);
        if (empty($files)) {
            $paths = implode(', ', array_map(fn ($s) => $s['path'], $sources['scan_paths']));
            throw new \RuntimeException('Nema Excel/ZIP predmera u: '.$paths);
        }

        $rawRows = [];
        $temps = [];
        try {
            foreach ($files as $file) {
                $fileLabel = $file['name'];
                if (! empty($file['source_label'])) {
                    $fileLabel = '['.$file['source_label'].'] '.$fileLabel;
                }
                if ($file['extension'] === 'zip') {
                    $z = $this->storage->downloadToTempFile($file['path']);
                    $temps[] = $z;
                    foreach ($this->zipExtractor->extractExcelFiles($z) as $inner) {
                        $temps[] = $inner;
                        $this->readInto($inner, $fileLabel.'::'.basename($inner), $rawRows);
                    }
                    continue;
                }
                $local = $this->storage->downloadToTempFile($file['path']);
                $temps[] = $local;
                $this->readInto($local, $fileLabel, $rawRows);
            }
        } finally {
            foreach ($temps as $t) {
                @is_file($t) && @unlink($t);
            }
        }

        $normalized = [];
        foreach ($rawRows as $item) {
            $row = $this->normalizer->normalize($item['cells'], [
                'source_file' => $item['source_file'],
                'source_sheet' => $item['sheet'],
                'source_row' => $item['row_number'],
            ]);
            if ($row) {
                $normalized[] = $row;
            }
        }
        if (empty($normalized)) {
            throw new \RuntimeException('Nijedan red predmera nije prepoznat.');
        }

        $rows = $this->quantityResolver->resolve($this->sorter->sort($normalized));
        $stats = [];
        foreach ($rows as $r) {
            $st = $r['kolicina_status'] ?? 'ok';
            $stats[$st] = ($stats[$st] ?? 0) + 1;
        }

        $payload = [
            'meta' => array_merge($resolved, [
                'project_id' => $project->id,
                'tender_id' => $tender->id,
                'files_scanned' => count($files),
                'scan_sources' => array_map(fn ($s) => [
                    'label' => $s['label'],
                    'path' => $s['path'],
                    'prihvacena' => $s['prihvacena'] ?? false,
                ], $sources['scan_paths']),
                'prihvacena_ponuda_verzija' => $sources['prihvacena_ponuda']?->verzija_br,
                'row_count_sorted' => count($rows),
                'kolicina_stats' => $stats,
                'prepared_at' => now()->toIso8601String(),
            ]),
            'rows' => $rows,
            'warnings' => [],
        ];

        return $runAi ? $this->aiAgent->enrich($payload) : $payload;
    }

    private function readInto(string $local, string $label, array &$rawRows): void
    {
        foreach ($this->excelReader->readFile($local) as $item) {
            $rawRows[] = [
                'source_file' => $label,
                'sheet' => $item['sheet'],
                'row_number' => $item['row_number'],
                'cells' => $item['cells'],
            ];
        }
    }
}
