<?php

namespace App\Services\OfferComparison;

use App\Models\ListaPonuda;
use App\Models\OfferComparison;
use App\Models\OfferComparisonBid;
use App\Models\OfferComparisonSheetStatus;
use App\Support\OfferPriceFormat;
use App\Support\PredmerHeaderColumns;
use Illuminate\Support\Str;

/**
 * JSON props for the Vue/Inertia offer-comparison show page (Phase 2).
 */
class OfferComparisonShowPresenter
{
    /**
     * @param  array<string, mixed>  $diff
     * @param  array<string, mixed>  $composed
     * @param  list<array{key: string, file: string, sheet: string, rows: int}>  $sheetFilterOptions
     * @param  array<string, mixed>  $fillStats
     * @param  array<string, mixed>  $cellNotes
     * @param  array<int, true>  $stampedBidIds
     * @param  list<array<string, mixed>>  $pecatIstorija
     * @param  array<string, mixed>  $viewPrefs
     * @param  array<string, mixed>  $selectedValue
     * @return array<string, mixed>
     */
    public function present(
        OfferComparison $comparison,
        array $diff,
        array $composed,
        array $sheetFilterOptions,
        string $sheetFilterSelected,
        array $fillStats,
        array $cellNotes,
        array $stampedBidIds,
        array $pecatIstorija,
        array $viewPrefs,
        array $selectedValue,
        bool $canEditObrada,
        bool $canViewLog,
        bool $marginDefined,
        float $marginPercent,
        string $priceFormat,
        bool $izlaznaLocked,
        bool $hidePredmerPrices,
        bool $showPositionTracking,
        bool $izlaznaZipReady,
        bool $canDownloadIzlaznaAnytime,
        int $lineTotal,
        int $gridPreviewCount,
        ?string $gridPickLabel,
        array $formulaErrors = [],
        $izlaznaDrafts = null,
        array $priceColumnPicker = [],
    ): array {
        $bids = $comparison->bids;
        $bidCounts = is_array($fillStats['bid_counts'] ?? null) ? $fillStats['bid_counts'] : [];
        $fillTotal = max(1, (int) ($fillStats['total'] ?? 0));
        $excelGrids = is_array($comparison->meta['excel_grids'] ?? null) ? $comparison->meta['excel_grids'] : [];
        $priceFormula = is_array($comparison->meta['price_formula'] ?? null) ? $comparison->meta['price_formula'] : [];
        $pecatLinije = is_array($comparison->meta['pecat_linije'] ?? null) ? $comparison->meta['pecat_linije'] : [];
        $valueColumns = is_array($comparison->meta['value_columns'] ?? null) ? $comparison->meta['value_columns'] : [];

        $activeFile = '';
        $activeSheet = '';
        if ($sheetFilterSelected !== '') {
            // packSheet uses rawurlencode(file)."\t".rawurlencode(sheet)
            $decoded = explode("\t", $sheetFilterSelected, 2);
            if (count($decoded) === 2) {
                $activeFile = rawurldecode($decoded[0]);
                $activeSheet = rawurldecode($decoded[1]);
            }
        }
        if ($activeFile === '' && $activeSheet === '' && $sheetFilterOptions !== []) {
            $activeFile = (string) ($sheetFilterOptions[0]['file'] ?? '');
            $activeSheet = (string) ($sheetFilterOptions[0]['sheet'] ?? '');
        }

        $gridKey = trim($activeFile).'||'.trim($activeSheet);
        $sheetMeta = is_array($excelGrids[$gridKey] ?? null) ? $excelGrids[$gridKey] : [];
        if ($sheetMeta === []) {
            foreach ($excelGrids as $grid) {
                if (! is_array($grid)) {
                    continue;
                }
                if (trim((string) ($grid['file'] ?? '')) === trim($activeFile)
                    && trim((string) ($grid['sheet'] ?? '')) === trim($activeSheet)) {
                    $sheetMeta = $grid;
                    break;
                }
            }
        }

        $headers = array_values(is_array($sheetMeta['headers'] ?? null) ? $sheetMeta['headers'] : []);
        $sheetValueColumns = is_array($valueColumns[$gridKey] ?? null)
            ? $valueColumns[$gridKey]
            : (is_array($valueColumns[trim($activeFile).'||'.trim($activeSheet)] ?? null)
                ? $valueColumns[trim($activeFile).'||'.trim($activeSheet)]
                : []);
        $unitPriceIndexes = [];
        if (isset($sheetValueColumns['cena_indexes']) && is_array($sheetValueColumns['cena_indexes'])) {
            foreach ($sheetValueColumns['cena_indexes'] as $idx) {
                $unitPriceIndexes[] = (int) $idx;
            }
        }
        if (array_key_exists('cena', $sheetValueColumns) && $sheetValueColumns['cena'] !== null && $sheetValueColumns['cena'] !== '') {
            $unitPriceIndexes[] = (int) $sheetValueColumns['cena'];
        }
        $formulaJcLabel = trim((string) ($priceFormula['jedinicna'] ?? ''));
        foreach ($headers as $index => $label) {
            $text = PredmerHeaderColumns::scalarLabel($label);
            $kind = PredmerHeaderColumns::kind($text);
            if (PredmerHeaderColumns::isUnitPriceKind($kind)) {
                $unitPriceIndexes[] = (int) $index;
            }
            if ($formulaJcLabel !== '' && $text === $formulaJcLabel) {
                $unitPriceIndexes[] = (int) $index;
            }
            foreach (['jedinicna_rad', 'jedinicna_materijal'] as $formulaDualKey) {
                $dualLabel = trim((string) ($priceFormula[$formulaDualKey] ?? ''));
                if ($dualLabel !== '' && $text === $dualLabel) {
                    $unitPriceIndexes[] = (int) $index;
                }
            }
        }
        $unitPriceIndexes = array_values(array_unique($unitPriceIndexes));
        $unitPriceLookup = array_fill_keys($unitPriceIndexes, true);

        $headerMeta = [];
        foreach ($headers as $index => $label) {
            $text = PredmerHeaderColumns::scalarLabel($label);
            $kind = PredmerHeaderColumns::kind($text);
            $isUnitPrice = isset($unitPriceLookup[(int) $index]);
            if ($isUnitPrice && $kind !== 'ukupno' && $kind !== 'kolicina') {
                $kind = 'cena';
            }
            $headerMeta[] = [
                'index' => (int) $index,
                'label' => is_scalar($label) ? (string) $label : $text,
                'field' => PredmerHeaderColumns::field($text),
                'kind' => $kind,
                'is_unit_price' => $isUnitPrice && $kind !== 'ukupno' && $kind !== 'kolicina',
            ];
        }

        $bidColumns = [
            ['key' => 'kolicina', 'label' => 'Kol.'],
            ['key' => 'cena', 'label' => 'JC'],
            ['key' => 'ukupno', 'label' => 'Uk.'],
        ];

        $rows = [];
        foreach ($diff['rows'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $lineId = (int) ($row['line_id'] ?? 0);
            $matchKey = (string) ($row['match_key'] ?? '');
            $bidsOut = [];
            foreach ($bids as $bid) {
                $cell = is_array($row['bids'][(string) $bid->id] ?? null)
                    ? $row['bids'][(string) $bid->id]
                    : (is_array($row['bids'][$bid->id] ?? null) ? $row['bids'][$bid->id] : []);
                $noteJc = $cellNotes[$matchKey]['b:'.$bid->id.':jc'] ?? null;
                $bidsOut[(string) $bid->id] = [
                    'kolicina' => $cell['kolicina'] ?? null,
                    'cena' => $cell['cena'] ?? null,
                    'ukupno' => $cell['ukupno'] ?? null,
                    'css' => (string) ($cell['css'] ?? ''),
                    'missing' => (bool) ($cell['missing'] ?? false),
                    'cena_diff' => (bool) ($cell['cena_diff'] ?? false),
                    'note_jc' => is_array($noteJc) ? [
                        'text' => (string) ($noteJc['text'] ?? ''),
                        'name' => (string) ($noteJc['name'] ?? ''),
                    ] : null,
                ];
            }

            $gridCells = is_array($row['grid_cells'] ?? null) ? array_values($row['grid_cells']) : [];
            $gridFormulas = is_array($row['grid_formulas'] ?? null) ? array_values($row['grid_formulas']) : [];
            $formulaValues = is_array($row['grid_formula_values'] ?? null) ? array_values($row['grid_formula_values']) : [];

            $rows[] = [
                'line_id' => $lineId,
                'match_key' => $matchKey,
                'sort_order' => (int) ($row['sort_order'] ?? 0),
                'sifra' => $row['sifra'] ?? null,
                'redni_broj' => $row['redni_broj'] ?? null,
                'opis' => Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags((string) ($row['opis_html'] ?? ''))) ?: ''), 500),
                'opis_html' => (string) ($row['opis_html'] ?? ''),
                'jm' => $row['jm'] ?? null,
                'in_predmer' => (bool) ($row['in_predmer'] ?? false),
                'van_obrade' => (bool) ($row['van_obrade'] ?? false),
                'nije_pozicija' => (bool) ($row['nije_pozicija'] ?? false),
                'naknadni_radovi' => (bool) ($row['naknadni_radovi'] ?? false),
                'fali_materijal' => (bool) ($row['fali_materijal'] ?? false),
                'fali_izvodjenje' => (bool) ($row['fali_izvodjenje'] ?? false),
                'filters' => array_values($row['filters'] ?? []),
                'source_file' => (string) ($row['source_file'] ?? ''),
                'source_sheet' => (string) ($row['source_sheet'] ?? ''),
                'excel_row' => $row['excel_row'] ?? null,
                'selected_bid_id' => $row['selected_bid_id'] ?? null,
                'selected_rad_bid_id' => $row['selected_rad_bid_id'] ?? null,
                'selected_materijal_bid_id' => $row['selected_materijal_bid_id'] ?? null,
                'predmer_kolicina' => $row['predmer_kolicina'] ?? null,
                'predmer_cena' => $row['predmer_cena'] ?? null,
                'predmer_ukupno' => $row['predmer_ukupno'] ?? null,
                'fi_percent' => \App\Support\NultaKalkulacija::percent($comparison, $lineId),
                'grid_cells' => $this->stringifyCells($gridCells),
                'grid_formulas' => $gridFormulas,
                'grid_formula_values' => $formulaValues,
                'bids' => $bidsOut,
                'pecat' => is_array($pecatLinije[(string) $lineId] ?? null) ? $pecatLinije[(string) $lineId] : null,
            ];
        }

        $bidList = $bids->map(function (OfferComparisonBid $bid) use ($stampedBidIds, $bidCounts, $fillTotal) {
            $picked = (int) ($bidCounts[(int) $bid->id] ?? 0);

            return [
                'id' => (int) $bid->id,
                'label' => $bid->displayLabel(),
                'tip' => (string) ($bid->tip_angazovanja ?? 'radimaterijal'),
                'tip_label' => $bid->tipAngazovanjaLabel(),
                'rucna' => $bid->isRucnaKalkulacija(),
                'manual' => $bid->isManualEntry(),
                'worked_by' => $bid->workedByUser?->name,
                'stamped' => isset($stampedBidIds[(int) $bid->id]),
                'file_name' => (string) ($bid->file_name ?? ''),
                'file_url' => (string) ($bid->file_url ?? ''),
                'comment' => (string) ($bid->comment ?? ''),
                'picked' => $picked,
                'picked_percent' => (int) round(100 * $picked / $fillTotal),
            ];
        })->values()->all();

        $tipOptions = collect(ListaPonuda::tipAngazovanjaOptions())
            ->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])
            ->values()
            ->all();

        $id = (int) $comparison->id;

        return [
            'comparison' => [
                'id' => $id,
                'title' => (string) $comparison->title,
                'status' => (string) $comparison->status,
                'tender_id' => $comparison->tender_id ? (int) $comparison->tender_id : null,
                'tender_name' => $comparison->tender?->name,
                'project_id' => $comparison->project_id ? (int) $comparison->project_id : null,
                'project_name' => $comparison->project?->name,
                'price_format' => OfferPriceFormat::normalize($priceFormat),
                'price_formula' => $priceFormula,
                'value_columns' => $valueColumns[$gridKey] ?? ($valueColumns[trim($activeFile).'||'.trim($activeSheet)] ?? null),
            ],
            'sheet' => [
                'file' => $activeFile,
                'name' => $activeSheet,
                'selected_key' => $sheetFilterSelected,
                'options' => array_map(static function (array $opt) {
                    return [
                        'key' => (string) ($opt['key'] ?? ''),
                        'file' => (string) ($opt['file'] ?? ''),
                        'sheet' => (string) ($opt['sheet'] ?? ''),
                        'rows' => (int) ($opt['rows'] ?? 0),
                        'label' => trim(
                            (($opt['file'] ?? '') !== '' ? (string) $opt['file'].' · ' : '')
                            .((string) ($opt['sheet'] ?? 'Sheet'))
                        ),
                    ];
                }, $sheetFilterOptions),
                'headers' => $headerMeta,
                'unit_price_indexes' => $unitPriceIndexes,
                'pick_label' => $gridPickLabel,
            ],
            'bids' => $bidList,
            'bid_columns' => $bidColumns,
            'rows' => $rows,
            'counts' => $diff['counts'] ?? [],
            'fill' => $fillStats,
            'selected_value' => $selectedValue,
            'composed_total' => $composed['total'] ?? null,
            'formula_errors' => array_values($formulaErrors),
            'pecat' => [
                'history' => $pecatIstorija,
                'linije' => $pecatLinije,
                'stamped_bid_ids' => array_keys($stampedBidIds),
            ],
            'view_prefs' => $viewPrefs,
            'permissions' => [
                'can_edit' => $canEditObrada,
                'can_view_log' => $canViewLog,
                'izlazna_locked' => $izlaznaLocked,
                'hide_predmer_prices' => $hidePredmerPrices,
                'show_position_tracking' => $showPositionTracking,
                'izlazna_zip_ready' => $izlaznaZipReady,
                'can_download_izlazna_anytime' => $canDownloadIzlaznaAnytime,
            ],
            'margin' => [
                'defined' => $marginDefined,
                'percent' => $marginPercent,
            ],
            'meta' => [
                'line_total' => $lineTotal,
                'grid_preview_count' => $gridPreviewCount,
                'izlazna_published' => $comparison->izlaznaPublished(),
            ],
            'price_formats' => collect(OfferPriceFormat::options())
                ->map(fn (array $opt, string $key) => ['key' => $key, 'label' => $opt['label']])
                ->values()
                ->all(),
            'postavka' => $this->postavkaProps($comparison, $izlaznaDrafts),
            'price_column_picker' => [
                'unique_headers' => array_values($priceColumnPicker['unique_headers'] ?? []),
                'recap_sheets' => array_values($priceColumnPicker['recap_sheets'] ?? []),
            ],
            'predmer_files' => $this->predmerFilesProps($sheetFilterOptions, $fillStats, $comparison),
            'bid_sheets' => $this->bidSheetsProps($comparison, $sheetFilterOptions),
            'tip_options' => $tipOptions,
            'urls' => [
                'index' => route('offer-comparison.index', array_filter([
                    'tender_id' => $comparison->tender_id,
                    'project_id' => $comparison->project_id,
                ])),
                'show' => route('offer-comparison.show', $comparison),
                'log' => route('offer-comparison.log', $comparison),
                'stamp' => route('offer-comparison.stamp', $comparison),
                'formulas' => route('offer-comparison.formulas.refresh', $comparison),
                'cell_note' => route('offer-comparison.cell-note', $comparison),
                'cell_history' => route('offer-comparison.cell-history', $comparison),
                'select_tpl' => url('/poredjenje-ponuda/'.$id.'/linija/__LINE__/izbor'),
                'predmer_fi_tpl' => url('/poredjenje-ponuda/'.$id.'/linija/__LINE__/predmer-fi'),
                'izlazna_zip' => route('offer-comparison.izlazna-zip', $comparison),
                'izlazna_zip_bez' => route('offer-comparison.izlazna-zip', ['comparison' => $comparison, 'dodatne' => 0]),
                'izlazna_zip_sa' => route('offer-comparison.izlazna-zip', ['comparison' => $comparison, 'dodatne' => 1]),
                'price_format' => route('offer-comparison.price-format', $comparison),
                'draft_save' => route('offer-comparison.izlazna-draft.save', $comparison),
                'obrada_dokument' => route('offer-comparison.obrada-dokument', $comparison),
                'value_columns' => route('offer-comparison.value-columns', $comparison),
                'sheet_ready' => route('offer-comparison.sheet-ready', $comparison),
                'sheets' => route('offer-comparison.sheets', $comparison),
                'manual_bid' => route('offer-comparison.bids.manual', $comparison),
                'bid_comment_tpl' => url('/poredjenje-ponuda/'.$id.'/bids/__BID__/komentar'),
                'tenders' => route('tenders.index'),
                'view_prefs' => route('offer-comparison.view-prefs', $comparison),
            ],
        ];
    }

    /**
     * @param  list<array{key: string, file: string, sheet: string, rows: int}>  $sheetFilterOptions
     * @return array{items: list<array<string, mixed>>, predmer_sheet_names: list<string>}
     */
    private function bidSheetsProps(OfferComparison $comparison, array $sheetFilterOptions): array
    {
        $available = is_array($comparison->meta['available_sheets']['bids'] ?? null)
            ? $comparison->meta['available_sheets']['bids']
            : [];
        $byFile = is_array($comparison->meta['available_sheets_by_file']['bids'] ?? null)
            ? $comparison->meta['available_sheets_by_file']['bids']
            : [];

        $statuses = [];
        if ($comparison->relationLoaded('sheetStatuses')) {
            foreach ($comparison->sheetStatuses as $status) {
                $source = (string) ($status->source_key ?? '');
                if (! str_starts_with($source, 'bid:')) {
                    continue;
                }
                $statuses[OfferComparisonSheetStatus::lookupKey($source, (string) $status->sheet_name)] = [
                    'is_ready' => (bool) $status->is_ready,
                    'ready_by_name' => $status->readyByUser?->name,
                    'ready_at' => optional($status->ready_at)?->format('d.m. H:i'),
                ];
            }
        }

        $predmerNames = [];
        foreach ($sheetFilterOptions as $opt) {
            $name = (string) ($opt['sheet'] ?? '');
            if ($name !== '') {
                $predmerNames[$name] = true;
            }
        }
        $predmerSheetNames = array_keys($predmerNames);

        $items = [];
        foreach ($comparison->bids as $bid) {
            $bidId = (int) $bid->id;
            $sheets = array_values(array_filter(array_map('strval', $available[(string) $bidId] ?? $available[$bidId] ?? [])));
            if ($sheets === []) {
                continue;
            }
            $saved = $bid->selected_sheets;
            $chosen = is_array($saved);
            $pairs = is_array($bid->meta['sheet_pairs'] ?? null) ? $bid->meta['sheet_pairs'] : [];
            $fileMeta = is_array($byFile[(string) $bidId] ?? null) ? $byFile[(string) $bidId] : [];
            $sheetRows = [];
            foreach ($sheets as $sheetName) {
                $lookup = OfferComparisonSheetStatus::lookupKey(OfferComparisonSheetStatus::bidKey($bidId), $sheetName);
                $st = $statuses[$lookup] ?? null;
                $sheetRows[] = [
                    'name' => $sheetName,
                    'enabled' => ! $chosen || in_array($sheetName, array_map('strval', $saved), true),
                    'paired_predmer' => (string) ($pairs[$sheetName] ?? ''),
                    'is_ready' => (bool) ($st['is_ready'] ?? false),
                    'ready_by_name' => $st['ready_by_name'] ?? null,
                    'ready_at' => $st['ready_at'] ?? null,
                ];
            }
            $items[] = [
                'bid_id' => $bidId,
                'label' => $bid->displayLabel(),
                'file_name' => (string) ($fileMeta['file_name'] ?? $bid->file_name ?? ''),
                'worked_by' => $bid->workedByUser?->name,
                'sheets' => $sheetRows,
            ];
        }

        return [
            'items' => $items,
            'predmer_sheet_names' => $predmerSheetNames,
        ];
    }

    /**
     * @param  list<array{key: string, file: string, sheet: string, rows: int}>  $sheetFilterOptions
     * @param  array<string, mixed>  $fillStats
     * @return list<array<string, mixed>>
     */
    private function predmerFilesProps(array $sheetFilterOptions, array $fillStats, OfferComparison $comparison): array
    {
        $popunjeno = array_fill_keys(array_map('strval', $fillStats['popunjeno'] ?? []), true);
        $statuses = [];
        if ($comparison->relationLoaded('sheetStatuses')) {
            foreach ($comparison->sheetStatuses as $status) {
                if ((string) ($status->source_key ?? '') !== 'predmer') {
                    continue;
                }
                $statuses[(string) $status->sheet_name] = [
                    'is_ready' => (bool) $status->is_ready,
                    'ready_by_name' => $status->readyByUser?->name,
                    'ready_at' => optional($status->ready_at)?->format('d.m. H:i'),
                ];
            }
        }

        $byFile = [];
        foreach ($sheetFilterOptions as $opt) {
            $file = (string) ($opt['file'] ?? '');
            $sheet = (string) ($opt['sheet'] ?? '');
            if ($file === '' && $sheet === '') {
                continue;
            }
            if (! isset($byFile[$file])) {
                $byFile[$file] = [
                    'file' => $file,
                    'sheets' => [],
                ];
            }
            $sheetShort = preg_match('/^F\d+:\s*(.+)$/u', $sheet, $m) ? $m[1] : $sheet;
            $status = $statuses[$sheet] ?? $statuses[$sheetShort] ?? null;
            $popKeyA = $file.'|'.$sheetShort;
            $popKeyB = $file.'|'.$sheet;
            $byFile[$file]['sheets'][] = [
                'key' => (string) ($opt['key'] ?? ''),
                'name' => $sheet,
                'short' => $sheetShort,
                'rows' => (int) ($opt['rows'] ?? 0),
                'is_ready' => (bool) ($status['is_ready'] ?? false),
                'ready_by_name' => $status['ready_by_name'] ?? null,
                'ready_at' => $status['ready_at'] ?? null,
                'popunjeno' => isset($popunjeno[$popKeyA]) || isset($popunjeno[$popKeyB]),
            ];
        }

        return array_values($byFile);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\OfferComparisonIzlaznaDraft>|iterable|null  $izlaznaDrafts
     * @return array<string, mixed>
     */
    private function postavkaProps(OfferComparison $comparison, $izlaznaDrafts): array
    {
        $drafts = collect($izlaznaDrafts ?? $comparison->izlaznaDrafts ?? []);
        $open = $drafts
            ->filter(fn ($d) => is_object($d) && method_exists($d, 'isPublished') && ! $d->isPublished())
            ->sortByDesc(fn ($d) => (int) ($d->version_no ?? 0))
            ->first();

        return [
            'open_draft' => $open ? [
                'id' => (int) $open->id,
                'version_no' => (int) $open->version_no,
                'publish_url' => route('offer-comparison.izlazna-draft.publish', [$comparison, $open]),
            ] : null,
            'draft_count' => $drafts->count(),
        ];
    }

    /**
     * @param  list<mixed>  $cells
     * @return list<string>
     */
    private function stringifyCells(array $cells): array
    {
        $out = [];
        foreach ($cells as $raw) {
            if (is_array($raw)) {
                $parts = [];
                array_walk_recursive($raw, function ($item) use (&$parts) {
                    if (is_string($item) || is_numeric($item)) {
                        $text = trim((string) $item);
                        if ($text !== '') {
                            $parts[] = $text;
                        }
                    }
                });
                $out[] = trim(implode(' ', $parts));
            } elseif (is_string($raw) || is_numeric($raw)) {
                $out[] = trim((string) $raw);
            } else {
                $out[] = '';
            }
        }

        return $out;
    }
}
