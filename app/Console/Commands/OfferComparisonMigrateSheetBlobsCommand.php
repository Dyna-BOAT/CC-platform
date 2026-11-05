<?php

namespace App\Console\Commands;

use App\Models\OfferComparison;
use App\Models\OfferComparisonSheetBlob;
use App\Services\OfferComparison\OfferComparisonSheetBlobStore;
use Illuminate\Console\Command;

/**
 * One-shot: move heavy Excel meta into offer_comparison_sheet_blobs (Phase 1).
 * Does not change pečat / formula / grid UX — only storage layout.
 */
class OfferComparisonMigrateSheetBlobsCommand extends Command
{
    protected $signature = 'offer-comparison:migrate-sheet-blobs
                            {--id= : Migrate a single offer comparison id}
                            {--dry-run : Report what would migrate without writing}';

    protected $description = 'Split legacy offer_comparisons.meta Excel blobs into per-sheet rows.';

    public function handle(OfferComparisonSheetBlobStore $blobStore): int
    {
        if (! $blobStore->tableReady()) {
            $this->error('Table offer_comparison_sheet_blobs is missing. Run the migration first.');

            return self::FAILURE;
        }

        @ini_set('memory_limit', '1024M');

        $onlyId = $this->option('id') !== null && $this->option('id') !== ''
            ? (int) $this->option('id')
            : null;
        $dryRun = (bool) $this->option('dry-run');

        $query = OfferComparison::query()->orderBy('id');
        if ($onlyId !== null && $onlyId > 0) {
            $query->where('id', $onlyId);
        }

        $total = (int) $query->count();
        if ($total === 0) {
            $this->warn('No offer comparisons found.');

            return self::SUCCESS;
        }

        $this->info(($dryRun ? '[dry-run] ' : '')."Scanning {$total} comparison(s)…");

        $migrated = 0;
        $already = 0;
        $failed = 0;

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $query->toBase()->select('id')->orderBy('id')->chunkById(25, function ($rows) use (
            $blobStore,
            $dryRun,
            &$migrated,
            &$already,
            &$failed,
            $bar
        ) {
            foreach ($rows as $row) {
                $id = (int) $row->id;
                try {
                    $comparison = OfferComparison::query()->find($id);
                    if (! $comparison) {
                        $bar->advance();

                        continue;
                    }

                    $meta = is_array($comparison->meta) ? $comparison->meta : [];
                    if ((int) ($meta['sheet_blobs'] ?? 0) === 1) {
                        $already++;
                        $bar->advance();

                        continue;
                    }

                    $hasLegacy = false;
                    foreach (OfferComparisonSheetBlobStore::HEAVY_KEYS as $key) {
                        if (! empty($meta[$key]) && is_array($meta[$key])) {
                            $hasLegacy = true;
                            break;
                        }
                    }
                    $hasBlobRows = OfferComparisonSheetBlob::query()
                        ->where('offer_comparison_id', $id)
                        ->exists();

                    if (! $hasLegacy && ! $hasBlobRows) {
                        if (! $dryRun) {
                            $meta['sheet_blobs'] = 1;
                            $comparison->update(['meta' => $meta]);
                        }
                        $already++;
                        $bar->advance();

                        continue;
                    }

                    if ($dryRun) {
                        $migrated++;
                        $bar->advance();

                        continue;
                    }

                    $blobStore->migrateLegacyIfNeeded($comparison);
                    $fresh = OfferComparison::query()->find($id);
                    if ($fresh && (int) (($fresh->meta['sheet_blobs'] ?? 0)) === 1) {
                        $migrated++;
                    } else {
                        $failed++;
                        $this->newLine();
                        $this->warn("Comparison #{$id}: migrate did not set sheet_blobs=1.");
                    }
                } catch (\Throwable $e) {
                    $failed++;
                    $this->newLine();
                    $this->error("Comparison #{$id}: ".$e->getMessage());
                }

                $bar->advance();
                unset($comparison, $fresh, $meta);
                gc_collect_cycles();
            }
        });

        $bar->finish();
        $this->newLine(2);
        $this->line("Migrated: {$migrated}");
        $this->line("Already ok: {$already}");
        if ($failed > 0) {
            $this->error("Failed: {$failed}");

            return self::FAILURE;
        }

        $this->info($dryRun ? 'Dry run finished.' : 'Done.');

        return self::SUCCESS;
    }
}
