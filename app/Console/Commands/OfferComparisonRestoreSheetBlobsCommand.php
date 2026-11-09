<?php

namespace App\Console\Commands;

use App\Models\OfferComparison;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Undo offer-comparison:migrate-sheet-blobs — put Excel meta back into offer_comparisons.meta.
 * Needed after rolling code back to a revision that still reads excel_* from meta only.
 */
class OfferComparisonRestoreSheetBlobsCommand extends Command
{
    protected $signature = 'offer-comparison:restore-sheet-blobs
                            {--id= : Restore a single offer comparison id}
                            {--dry-run : Report only}';

    protected $description = 'Merge offer_comparison_sheet_blobs payloads back into offer_comparisons.meta excel_* keys.';

    public function handle(): int
    {
        if (! Schema::hasTable('offer_comparison_sheet_blobs')) {
            $this->warn('Table offer_comparison_sheet_blobs does not exist — nothing to restore.');

            return self::SUCCESS;
        }

        @ini_set('memory_limit', '1024M');
        $dry = (bool) $this->option('dry-run');
        $onlyId = $this->option('id') !== null && $this->option('id') !== ''
            ? (int) $this->option('id')
            : null;

        $ids = DB::table('offer_comparison_sheet_blobs')
            ->when($onlyId, fn ($q) => $q->where('offer_comparison_id', $onlyId))
            ->distinct()
            ->orderBy('offer_comparison_id')
            ->pluck('offer_comparison_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($ids === []) {
            $this->info('No sheet blob rows found.');

            return self::SUCCESS;
        }

        $this->info(($dry ? '[dry-run] ' : '').'Restoring '.count($ids).' comparison(s)…');
        $ok = 0;
        $failed = 0;

        foreach ($ids as $id) {
            try {
                $comparison = OfferComparison::query()->find($id);
                if (! $comparison) {
                    $this->warn("Comparison #{$id} missing — skip.");
                    continue;
                }

                $blobs = DB::table('offer_comparison_sheet_blobs')
                    ->where('offer_comparison_id', $id)
                    ->get(['source_file', 'source_sheet', 'payload']);

                $meta = is_array($comparison->meta) ? $comparison->meta : [];
                $grids = is_array($meta['excel_grids'] ?? null) ? $meta['excel_grids'] : [];
                $sheetGrids = is_array($meta['excel_sheet_grids'] ?? null) ? $meta['excel_sheet_grids'] : [];
                $formulaGrids = is_array($meta['excel_formula_grids'] ?? null) ? $meta['excel_formula_grids'] : [];
                $recap = is_array($meta['excel_recap_tables'] ?? null) ? $meta['excel_recap_tables'] : [];
                $gridRows = is_array($meta['excel_grid_rows'] ?? null) ? $meta['excel_grid_rows'] : [];
                $cache = is_array($meta['excel_formula_value_cache'] ?? null) ? $meta['excel_formula_value_cache'] : [];
                $byMatch = is_array($cache['by_match_key'] ?? null) ? $cache['by_match_key'] : [];

                foreach ($blobs as $blob) {
                    $payload = json_decode((string) $blob->payload, true);
                    if (! is_array($payload)) {
                        continue;
                    }
                    $key = trim((string) $blob->source_file).'||'.trim((string) $blob->source_sheet);
                    if (isset($payload['excel_grid']) && is_array($payload['excel_grid'])) {
                        $grids[$key] = $payload['excel_grid'];
                    }
                    if (isset($payload['sheet_grid']) && is_array($payload['sheet_grid'])) {
                        $sheetGrids[$key] = $payload['sheet_grid'];
                    }
                    if (isset($payload['formula_grid']) && is_array($payload['formula_grid'])) {
                        $formulaGrids[$key] = $payload['formula_grid'];
                    }
                    if (isset($payload['recap_table']) && is_array($payload['recap_table'])) {
                        $recap[$key] = $payload['recap_table'];
                    }
                    foreach (is_array($payload['grid_rows'] ?? null) ? $payload['grid_rows'] : [] as $mk => $row) {
                        $gridRows[(string) $mk] = $row;
                    }
                    foreach (is_array($payload['formula_cache_rows'] ?? null) ? $payload['formula_cache_rows'] : [] as $mk => $vals) {
                        $byMatch[(string) $mk] = $vals;
                    }
                }

                if ($grids === [] && $sheetGrids === [] && $formulaGrids === [] && $recap === [] && $gridRows === []) {
                    $this->warn("Comparison #{$id}: blobs empty — skip.");
                    continue;
                }

                $meta['excel_grids'] = $grids;
                $meta['excel_sheet_grids'] = $sheetGrids;
                $meta['excel_formula_grids'] = $formulaGrids;
                $meta['excel_recap_tables'] = $recap;
                $meta['excel_grid_rows'] = $gridRows;
                if ($byMatch !== []) {
                    $cache['by_match_key'] = $byMatch;
                    $meta['excel_formula_value_cache'] = $cache;
                }
                unset($meta['sheet_blobs']);

                if (! $dry) {
                    $comparison->update(['meta' => $meta]);
                }
                $ok++;
                $this->line("  #{$id}: grids=".count($grids).' rows='.count($gridRows).' formula='.count($formulaGrids));
            } catch (\Throwable $e) {
                $failed++;
                $this->error("Comparison #{$id}: ".$e->getMessage());
            }
        }

        $this->info("Restored: {$ok}".($failed ? " · failed: {$failed}" : ''));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
