<?php

namespace App\Services\OfferComparison;

use App\Models\OfferComparison;
use App\Models\OfferComparisonSheetBlob;
use App\Support\ExcelSheetCopy;
use Illuminate\Support\Facades\Schema;

/**
 * Heavy Excel snapshots live per sheet so open/show only loads the active sheet(s).
 * Light keys (cell_notes, FI, value_columns, …) stay on offer_comparisons.meta.
 */
class OfferComparisonSheetBlobStore
{
    public const HEAVY_KEYS = [
        'excel_grids',
        'excel_grid_rows',
        'excel_sheet_grids',
        'excel_formula_grids',
        'excel_recap_tables',
    ];

    public function tableReady(): bool
    {
        return Schema::hasTable('offer_comparison_sheet_blobs');
    }

    public function clearAll(OfferComparison $comparison): void
    {
        if (! $this->tableReady()) {
            return;
        }

        OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparison->id)
            ->delete();
    }

    /**
     * Upis/merge sheet payload-a za jedan dokument — bez brisanja ostalih blobova.
     *
     * @param  array<string, mixed>  $excelGrids
     * @param  array<string, mixed>  $sheetGrids
     * @param  array<string, mixed>  $formulaGrids
     * @param  array<string, mixed>  $recapTables
     * @param  array<string, mixed>  $gridRows
     * @param  array<string, array{file?: string, sheet?: string}>  $matchSheetMap
     */
    public function upsertSheets(
        OfferComparison $comparison,
        array $excelGrids,
        array $sheetGrids,
        array $formulaGrids,
        array $recapTables,
        array $gridRows,
        array $matchSheetMap = [],
    ): void {
        if (! $this->tableReady()) {
            return;
        }

        $byKey = $this->payloadsByKey(
            $excelGrids,
            $sheetGrids,
            $formulaGrids,
            $recapTables,
            $gridRows,
            $matchSheetMap,
            null
        );
        if ($byKey === []) {
            return;
        }

        $now = now();
        $existingByKey = [];
        OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparison->id)
            ->get(['id', 'source_file', 'source_sheet', 'payload'])
            ->each(function (OfferComparisonSheetBlob $blob) use (&$existingByKey) {
                $existingByKey[OfferComparisonSheetBlob::packKey(
                    (string) $blob->source_file,
                    (string) $blob->source_sheet
                )] = $blob;
            });

        // The database columns are limited to 191 characters. Two different
        // source names can therefore become the same storage key after
        // truncation. Keep pending rows keyed by the normalized DB key so one
        // batch can never contain duplicate unique-key values.
        $pending = [];
        foreach ($byKey as $key => $payload) {
            [$file, $sheet] = OfferComparisonSheetBlob::unpackKey((string) $key);
            $file = mb_substr($file, 0, 191);
            $sheet = mb_substr($sheet, 0, 191);
            $packKey = OfferComparisonSheetBlob::packKey($file, $sheet);
            $existing = $existingByKey[$packKey] ?? $existingByKey[(string) $key] ?? null;

            if ($existing instanceof OfferComparisonSheetBlob) {
                $merged = $this->mergeSheetPayload(
                    $this->payloadArray($existing->payload, (int) $existing->getKey(), (int) $comparison->id),
                    $payload
                );
                OfferComparisonSheetBlob::query()->whereKey($existing->id)->update([
                    'payload' => json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                    'updated_at' => $now,
                ]);

                continue;
            }

            $row = [
                'offer_comparison_id' => $comparison->id,
                'source_file' => $file,
                'source_sheet' => $sheet,
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (isset($pending[$packKey])) {
                $row['payload'] = json_encode(
                    $this->mergeSheetPayload(
                        json_decode((string) $pending[$packKey]['payload'], true) ?: [],
                        $payload
                    ),
                    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
                );
            }
            $pending[$packKey] = $row;
        }

        foreach (array_chunk(array_values($pending), 50) as $chunk) {
            // A retry or two workers can reach this point at the same time.
            // Do not fail the whole analysis because the other worker inserted
            // the same sheet between the read and this insert.
            OfferComparisonSheetBlob::query()->insertOrIgnore($chunk);
        }

        // If another worker won the insert race, merge this worker's payload
        // into the row that now exists instead of silently dropping it.
        foreach ($pending as $packKey => $row) {
            $blob = OfferComparisonSheetBlob::query()
                ->where('offer_comparison_id', $comparison->id)
                ->where('source_file', $row['source_file'])
                ->where('source_sheet', $row['source_sheet'])
                ->first(['id', 'payload']);
            if (! $blob) {
                continue;
            }
            $merged = $this->mergeSheetPayload(
                $this->payloadArray($blob->payload, (int) $blob->getKey(), (int) $comparison->id),
                json_decode((string) $row['payload'], true) ?: []
            );
            $blob->update([
                'payload' => json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Merge sheet payloads without losing row-level or formula-cache data.
     *
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return array<string, mixed>
     */
    private function mergeSheetPayload(array $old, array $new): array
    {
        $merged = array_replace($old, $new);
        foreach (['grid_rows', 'formula_cache_rows'] as $key) {
            if (is_array($old[$key] ?? null) || is_array($new[$key] ?? null)) {
                $merged[$key] = array_replace(
                    is_array($old[$key] ?? null) ? $old[$key] : [],
                    is_array($new[$key] ?? null) ? $new[$key] : []
                );
            }
        }

        return $merged;
    }

    /**
     * Replace all sheet blobs from in-memory heavy meta arrays, then strip them from $meta.
     *
     * @param  array<string, mixed>  $meta
     * @param  array<string, array{file?: string, sheet?: string}>  $matchSheetMap  match_key => [file, sheet]
     * @return array<string, mixed>
     */
    public function replaceAllAndStripMeta(OfferComparison $comparison, array $meta, array $matchSheetMap = []): array
    {
        if (! $this->tableReady()) {
            return $meta;
        }

        $this->replaceAll(
            $comparison,
            is_array($meta['excel_grids'] ?? null) ? $meta['excel_grids'] : [],
            is_array($meta['excel_sheet_grids'] ?? null) ? $meta['excel_sheet_grids'] : [],
            is_array($meta['excel_formula_grids'] ?? null) ? $meta['excel_formula_grids'] : [],
            is_array($meta['excel_recap_tables'] ?? null) ? $meta['excel_recap_tables'] : [],
            is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [],
            $matchSheetMap,
            is_array($meta['excel_formula_value_cache'] ?? null) ? $meta['excel_formula_value_cache'] : null
        );

        return $this->stripHeavy($meta);
    }

    /**
     * @param  array<string, mixed>  $excelGrids
     * @param  array<string, mixed>  $sheetGrids
     * @param  array<string, mixed>  $formulaGrids
     * @param  array<string, mixed>  $recapTables
     * @param  array<string, mixed>  $gridRows
     * @param  array<string, array{file?: string, sheet?: string}>  $matchSheetMap
     * @param  array<string, mixed>|null  $formulaCache
     */
    public function replaceAll(
        OfferComparison $comparison,
        array $excelGrids,
        array $sheetGrids,
        array $formulaGrids,
        array $recapTables,
        array $gridRows,
        array $matchSheetMap = [],
        ?array $formulaCache = null
    ): void {
        if (! $this->tableReady()) {
            return;
        }

        $byKey = $this->payloadsByKey(
            $excelGrids,
            $sheetGrids,
            $formulaGrids,
            $recapTables,
            $gridRows,
            $matchSheetMap === [] ? $this->matchSheetMapFromLines($comparison) : $matchSheetMap,
            $formulaCache
        );

        OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparison->id)
            ->delete();

        $now = now();
        $rows = [];
        foreach ($byKey as $key => $payload) {
            [$file, $sheet] = OfferComparisonSheetBlob::unpackKey((string) $key);
            $rows[] = [
                'offer_comparison_id' => $comparison->id,
                'source_file' => mb_substr($file, 0, 191),
                'source_sheet' => mb_substr($sheet, 0, 191),
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($rows, 50) as $chunk) {
            OfferComparisonSheetBlob::query()->insert($chunk);
        }
    }

    /**
     * @param  array<string, mixed>  $excelGrids
     * @param  array<string, mixed>  $sheetGrids
     * @param  array<string, mixed>  $formulaGrids
     * @param  array<string, mixed>  $recapTables
     * @param  array<string, mixed>  $gridRows
     * @param  array<string, array{file?: string, sheet?: string}>  $matchSheetMap
     * @param  array<string, mixed>|null  $formulaCache
     * @return array<string, array<string, mixed>>
     */
    private function payloadsByKey(
        array $excelGrids,
        array $sheetGrids,
        array $formulaGrids,
        array $recapTables,
        array $gridRows,
        array $matchSheetMap,
        ?array $formulaCache
    ): array {
        $byKey = [];
        foreach ($excelGrids as $key => $grid) {
            $byKey[(string) $key]['excel_grid'] = $grid;
        }
        foreach ($sheetGrids as $key => $grid) {
            $byKey[(string) $key]['sheet_grid'] = $grid;
        }
        foreach ($formulaGrids as $key => $grid) {
            $byKey[(string) $key]['formula_grid'] = $grid;
        }
        foreach ($recapTables as $key => $table) {
            $byKey[(string) $key]['recap_table'] = $table;
        }

        foreach ($gridRows as $matchKey => $row) {
            $map = $matchSheetMap[(string) $matchKey] ?? null;
            if (! is_array($map)) {
                continue;
            }
            $key = OfferComparisonSheetBlob::packKey(
                (string) ($map['file'] ?? ''),
                (string) ($map['sheet'] ?? '')
            );
            if ($key === '||') {
                continue;
            }
            $byKey[$key]['grid_rows'][(string) $matchKey] = $row;
        }

        if (is_array($formulaCache) && is_array($formulaCache['by_match_key'] ?? null)) {
            foreach ($formulaCache['by_match_key'] as $matchKey => $values) {
                $map = $matchSheetMap[(string) $matchKey] ?? null;
                if (! is_array($map)) {
                    continue;
                }
                $key = OfferComparisonSheetBlob::packKey(
                    (string) ($map['file'] ?? ''),
                    (string) ($map['sheet'] ?? '')
                );
                if ($key === '||') {
                    continue;
                }
                $byKey[$key]['formula_cache_rows'][(string) $matchKey] = $values;
            }
        }

        return $byKey;
    }

    /**
     * Persist heavy keys currently on meta into blobs, then save light meta.
     *
     * @param  array<string, mixed>  $meta
     */
    public function writeMeta(OfferComparison $comparison, array $meta): void
    {
        if (! $this->tableReady()) {
            $comparison->update(['meta' => $meta]);

            return;
        }

        $hasHeavy = false;
        foreach (self::HEAVY_KEYS as $key) {
            if (! empty($meta[$key]) && is_array($meta[$key])) {
                $hasHeavy = true;
                break;
            }
        }
        if (! $hasHeavy && ! empty($meta['excel_formula_value_cache']['by_match_key']) && is_array($meta['excel_formula_value_cache']['by_match_key'])) {
            $hasHeavy = true;
        }
        if ($hasHeavy) {
            $meta = $this->mergeHydratedThenReplace($comparison, $meta);
        }

        $light = $this->stripHeavy($meta);
        $light['sheet_blobs'] = 1;
        $comparison->update(['meta' => $light]);
        // Keep hydrated heavy data in memory for the rest of the request.
        $comparison->meta = $meta;
        $comparison->syncOriginalAttribute('meta');
    }

    /**
     * When meta only has a subset of sheets hydrated, merge with existing blobs before replace.
     *
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function mergeHydratedThenReplace(OfferComparison $comparison, array $meta): array
    {
        $existing = $this->loadPayloads($comparison->id);
        $grids = is_array($meta['excel_grids'] ?? null) ? $meta['excel_grids'] : [];
        $sheetGrids = is_array($meta['excel_sheet_grids'] ?? null) ? $meta['excel_sheet_grids'] : [];
        $formulaGrids = is_array($meta['excel_formula_grids'] ?? null) ? $meta['excel_formula_grids'] : [];
        $recap = is_array($meta['excel_recap_tables'] ?? null) ? $meta['excel_recap_tables'] : [];
        $gridRows = is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [];
        $cache = is_array($meta['excel_formula_value_cache'] ?? null) ? $meta['excel_formula_value_cache'] : null;

        foreach ($existing as $key => $payload) {
            if (! isset($grids[$key]) && isset($payload['excel_grid'])) {
                $grids[$key] = $payload['excel_grid'];
            }
            if (! isset($sheetGrids[$key]) && isset($payload['sheet_grid'])) {
                $sheetGrids[$key] = $payload['sheet_grid'];
            }
            if (! isset($formulaGrids[$key]) && isset($payload['formula_grid'])) {
                $formulaGrids[$key] = $payload['formula_grid'];
            }
            if (! isset($recap[$key]) && isset($payload['recap_table'])) {
                $recap[$key] = $payload['recap_table'];
            }
            foreach (is_array($payload['grid_rows'] ?? null) ? $payload['grid_rows'] : [] as $mk => $row) {
                if (! array_key_exists($mk, $gridRows)) {
                    $gridRows[$mk] = $row;
                }
            }
        }

        $this->replaceAll(
            $comparison,
            $grids,
            $sheetGrids,
            $formulaGrids,
            $recap,
            $gridRows,
            $this->matchSheetMapFromLines($comparison),
            $cache
        );

        $meta['excel_grids'] = $grids;
        $meta['excel_sheet_grids'] = $sheetGrids;
        $meta['excel_formula_grids'] = $formulaGrids;
        $meta['excel_recap_tables'] = $recap;
        $meta['excel_grid_rows'] = $gridRows;

        return $meta;
    }

    /**
     * @param  array{sheets: list<array{file?: string, sheet?: string}>, bid_ids?: list<int>}  $pick
     */
    public function hydrateForPick(OfferComparison $comparison, array $pick, bool $keepSiblingSheets = false): void
    {
        if (! $this->tableReady()) {
            return;
        }
        $this->migrateLegacyIfNeeded($comparison);

        $files = [];
        $sheets = [];
        foreach ($pick['sheets'] ?? [] as $row) {
            $file = trim((string) ($row['file'] ?? ''));
            $sheet = trim((string) ($row['sheet'] ?? ''));
            if ($file !== '') {
                $files[$file] = true;
            }
            if ($sheet !== '') {
                $sheets[$sheet] = true;
                $short = ExcelSheetCopy::shortSheet($sheet);
                if ($short !== '') {
                    $sheets[$short] = true;
                }
            }
        }

        // Prvo samo indeks (bez payload) — inače se za 200-redovni sheet
        // iz DB vuče ceo fajl sa svim sheetovima i otvaranje traje minut.
        $indexQuery = OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparison->id)
            ->select(['id', 'source_file', 'source_sheet']);
        if ($files !== []) {
            $indexQuery->whereIn('source_file', array_keys($files));
        }
        $index = $indexQuery->get();
        if (! $keepSiblingSheets && $sheets !== []) {
            $index = $index->filter(function (OfferComparisonSheetBlob $blob) use ($sheets) {
                $name = trim((string) $blob->source_sheet);
                $short = ExcelSheetCopy::shortSheet($name);

                return isset($sheets[$name]) || ($short !== '' && isset($sheets[$short]));
            })->values();
        }
        $ids = $index->pluck('id')->filter()->values()->all();
        if ($ids === []) {
            $this->applyBlobsToMeta($comparison, collect());

            return;
        }
        $blobs = OfferComparisonSheetBlob::query()
            ->whereIn('id', $ids)
            ->get();

        $this->applyBlobsToMeta($comparison, $blobs);
    }

    public function hydrateAll(OfferComparison $comparison): void
    {
        if (! $this->tableReady()) {
            return;
        }
        $this->migrateLegacyIfNeeded($comparison);
        $blobs = OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparison->id)
            ->get();
        $this->applyBlobsToMeta($comparison, $blobs);
    }

    /**
     * Lightweight: headers for column pickers (Postavke).
     * Keeps only file/sheet/headers — never the full 800+ row grids.
     *
     * @param  list<array{file?: string, sheet?: string}>|null  $onlySheets  null = all sheets
     * @return array<string, array{file: string, sheet: string, headers: list<mixed>}>
     */
    public function excelGridsOnly(OfferComparison $comparison, ?array $onlySheets = null): array
    {
        if (! $this->tableReady()) {
            return $this->headerMapsFromMeta($comparison);
        }
        $this->migrateLegacyIfNeeded($comparison);

        $wanted = null;
        if (is_array($onlySheets) && $onlySheets !== []) {
            $wanted = [];
            foreach ($onlySheets as $row) {
                $file = trim((string) ($row['file'] ?? ''));
                $sheet = trim((string) ($row['sheet'] ?? ''));
                $wanted[OfferComparisonSheetBlob::packKey($file, $sheet)] = true;
                if ($file !== '') {
                    $wanted['file:'.$file] = true;
                }
            }
        }

        $out = [];
        $query = OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparison->id)
            ->select(['id', 'source_file', 'source_sheet', 'payload']);
        if ($wanted !== null) {
            $files = [];
            foreach ($onlySheets ?? [] as $row) {
                $file = trim((string) ($row['file'] ?? ''));
                if ($file !== '') {
                    $files[$file] = true;
                }
            }
            if ($files !== []) {
                $query->whereIn('source_file', array_keys($files));
            }
        }

        foreach ($query->cursor() as $blob) {
            $file = (string) $blob->source_file;
            $sheet = (string) $blob->source_sheet;
            $key = OfferComparisonSheetBlob::packKey($file, $sheet);
            if ($wanted !== null && ! isset($wanted[$key]) && ! isset($wanted['file:'.$file])) {
                continue;
            }
            $payload = $this->payloadArray($blob->payload, (int) $blob->getKey(), (int) $comparison->id);
            $headers = $this->columnHeadersFromPayload($payload);
            // Free payload ASAP — blobs can be multi‑MB with Excel copy rows.
            unset($payload, $blob->payload);
            if ($headers === []) {
                continue;
            }
            $out[$key] = [
                'file' => $file,
                'sheet' => $sheet,
                'headers' => $headers,
            ];
        }
        if ($out !== []) {
            return $out;
        }

        return $this->headerMapsFromMeta($comparison);
    }

    /**
     * @return array<string, array{file: string, sheet: string, headers: list<mixed>}>
     */
    private function headerMapsFromMeta(OfferComparison $comparison): array
    {
        $out = [];
        foreach (['excel_grids', 'excel_sheet_grids', 'excel_recap_tables'] as $metaKey) {
            $grids = is_array($comparison->meta[$metaKey] ?? null) ? $comparison->meta[$metaKey] : [];
            foreach ($grids as $key => $grid) {
                if (! is_array($grid) || isset($out[(string) $key])) {
                    continue;
                }
                [$keyFile, $keySheet] = OfferComparisonSheetBlob::unpackKey((string) $key);
                $file = trim((string) ($grid['file'] ?? ''));
                $sheet = trim((string) ($grid['sheet'] ?? ''));
                $file = $file !== '' ? $file : $keyFile;
                $sheet = $sheet !== '' ? $sheet : $keySheet;
                $headers = $this->columnHeadersFromGrid($grid);
                if ($headers === []) {
                    continue;
                }
                $out[(string) $key] = [
                    'file' => $file,
                    'sheet' => $sheet,
                    'headers' => $headers,
                ];
            }
        }

        return $out;
    }

    /**
     * The payload column is legacy longText, so some rows may be JSON-encoded
     * twice and arrive from the array cast as a JSON string.
     *
     * @return array<string, mixed>
     */
    private function payloadArray(mixed $payload, int $blobId, int $comparisonId): array
    {
        if (is_array($payload)) {
            return $payload;
        }

        if (is_string($payload) && trim($payload) !== '') {
            $decoded = json_decode($payload, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        if ($payload !== null && $payload !== '') {
            logger()->warning('Offer comparison sheet blob payload is not a JSON object.', [
                'offer_comparison_id' => $comparisonId,
                'sheet_blob_id' => $blobId,
                'payload_type' => get_debug_type($payload),
            ]);
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<mixed>
     */
    private function columnHeadersFromPayload(array $payload): array
    {
        foreach (['excel_grid', 'sheet_grid', 'recap_table'] as $key) {
            $grid = is_array($payload[$key] ?? null) ? $payload[$key] : [];
            $headers = $this->columnHeadersFromGrid($grid);
            if ($headers !== []) {
                return $headers;
            }
        }

        return [];
    }

    /**
     * Visual sheet grids store column letters and widths instead of header labels.
     *
     * @param  array<string, mixed>  $grid
     * @return list<mixed>
     */
    private function columnHeadersFromGrid(array $grid): array
    {
        $headers = array_values(is_array($grid['headers'] ?? null) ? $grid['headers'] : []);
        if ($headers !== []) {
            return $headers;
        }

        $columns = array_values(is_array($grid['cols'] ?? null) ? $grid['cols'] : []);
        if ($columns === []) {
            return [];
        }

        $labels = [];
        foreach ($columns as $index => $column) {
            $letter = is_array($column) ? trim((string) ($column['letter'] ?? '')) : '';
            $labels[] = $letter !== '' ? 'Kolona '.$letter : 'Kolona '.($index + 1);
        }

        return $labels;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, OfferComparisonSheetBlob>  $blobs
     */
    private function applyBlobsToMeta(OfferComparison $comparison, $blobs): void
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $meta['excel_grids'] = [];
        $meta['excel_sheet_grids'] = [];
        $meta['excel_formula_grids'] = [];
        $meta['excel_recap_tables'] = [];
        $meta['excel_grid_rows'] = [];
        $cacheByKey = [];
        $cacheBySheet = is_array($meta['excel_formula_value_cache']['by_sheet'] ?? null)
            ? $meta['excel_formula_value_cache']['by_sheet']
            : [];

        foreach ($blobs as $blob) {
            $key = OfferComparisonSheetBlob::packKey(
                (string) $blob->source_file,
                (string) $blob->source_sheet
            );
            $payload = $this->payloadArray($blob->payload, (int) $blob->getKey(), (int) $comparison->id);
            if (isset($payload['excel_grid'])) {
                $meta['excel_grids'][$key] = $payload['excel_grid'];
            }
            if (isset($payload['sheet_grid'])) {
                $meta['excel_sheet_grids'][$key] = $payload['sheet_grid'];
            }
            if (isset($payload['formula_grid'])) {
                $meta['excel_formula_grids'][$key] = $payload['formula_grid'];
            }
            if (isset($payload['recap_table'])) {
                $meta['excel_recap_tables'][$key] = $payload['recap_table'];
            }
            foreach (is_array($payload['grid_rows'] ?? null) ? $payload['grid_rows'] : [] as $mk => $row) {
                $meta['excel_grid_rows'][(string) $mk] = $row;
            }
            foreach (is_array($payload['formula_cache_rows'] ?? null) ? $payload['formula_cache_rows'] : [] as $mk => $values) {
                $cacheByKey[(string) $mk] = $values;
            }
        }

        if ($cacheByKey !== [] || $cacheBySheet !== []) {
            $meta['excel_formula_value_cache'] = [
                'by_match_key' => $cacheByKey,
                'by_sheet' => $cacheBySheet,
                'errors' => is_array($meta['excel_formula_value_cache']['errors'] ?? null)
                    ? $meta['excel_formula_value_cache']['errors']
                    : [],
                'at' => $meta['excel_formula_value_cache']['at'] ?? null,
            ];
        } else {
            unset($meta['excel_formula_value_cache']);
        }

        $comparison->meta = $meta;
        $comparison->syncOriginalAttribute('meta');
    }

    public function migrateLegacyIfNeeded(OfferComparison $comparison): void
    {
        if (! $this->tableReady()) {
            return;
        }
        if ((int) ($comparison->meta['sheet_blobs'] ?? 0) === 1) {
            return;
        }
        $hasBlob = OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparison->id)
            ->exists();
        if ($hasBlob) {
            $meta = is_array($comparison->meta) ? $comparison->meta : [];
            $meta['sheet_blobs'] = 1;
            foreach (self::HEAVY_KEYS as $key) {
                unset($meta[$key]);
            }
            $comparison->update(['meta' => $meta]);
            $comparison->meta = $meta;
            $comparison->syncOriginalAttribute('meta');

            return;
        }

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $hasLegacy = false;
        foreach (['excel_grids', 'excel_grid_rows', 'excel_formula_grids', 'excel_sheet_grids'] as $key) {
            if (! empty($meta[$key]) && is_array($meta[$key])) {
                $hasLegacy = true;
                break;
            }
        }
        if (! $hasLegacy) {
            return;
        }

        $meta = $this->replaceAllAndStripMeta($comparison, $meta);
        $meta['sheet_blobs'] = 1;
        $comparison->update(['meta' => $meta]);
        $comparison->meta = $meta;
        $comparison->syncOriginalAttribute('meta');
    }

    /**
     * @return array<string, array{file: string, sheet: string}>
     */
    public function matchSheetMapFromLines(OfferComparison $comparison): array
    {
        $map = [];
        $lines = $comparison->relationLoaded('lines')
            ? $comparison->lines
            : $comparison->lines()->get(['match_key', 'source_file', 'source_sheet']);
        foreach ($lines as $line) {
            $map[(string) $line->match_key] = [
                'file' => trim((string) ($line->source_file ?? '')),
                'sheet' => trim((string) ($line->source_sheet ?? '')),
            ];
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public function stripHeavy(array $meta): array
    {
        foreach (self::HEAVY_KEYS as $key) {
            unset($meta[$key]);
        }
        // Keep thin formula cache (by_sheet / errors); row values live in sheet blobs.
        if (isset($meta['excel_formula_value_cache']) && is_array($meta['excel_formula_value_cache'])) {
            $cache = $meta['excel_formula_value_cache'];
            unset($cache['by_match_key']);
            $meta['excel_formula_value_cache'] = $cache;
        }

        return $meta;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadPayloads(int $comparisonId): array
    {
        $out = [];
        $blobs = OfferComparisonSheetBlob::query()
            ->where('offer_comparison_id', $comparisonId)
            ->get();
        foreach ($blobs as $blob) {
            $key = OfferComparisonSheetBlob::packKey(
                (string) $blob->source_file,
                (string) $blob->source_sheet
            );
            $out[$key] = $this->payloadArray($blob->payload, (int) $blob->getKey(), $comparisonId);
        }

        return $out;
    }
}
