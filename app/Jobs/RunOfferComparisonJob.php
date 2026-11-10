<?php

namespace App\Jobs;

use App\Models\OfferComparison;
use App\Services\OfferComparison\OfferComparisonRunner;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Ne koristi ShouldQueue — pokreće se via dispatch()->afterResponse()
 * da izbegne nginx/Cloudflare 504 i radi i bez queue:work.
 * Veliki predmeri (više Excela) mogu trajati dugo; ignore_user_abort + set_time_limit(0).
 */
class RunOfferComparisonJob
{
    use Dispatchable, SerializesModels;

    /**
     * @param  array<string, mixed>  $localPaths  predmer|predmer_extra|bid_{id} => path(s)
     */
    public function __construct(
        public int $comparisonId,
        public array $localPaths = [],
    ) {}

    public function handle(?OfferComparisonRunner $runner = null): void
    {
        $runner ??= app(OfferComparisonRunner::class);

        @ignore_user_abort(true);
        @set_time_limit(0);
        @ini_set('memory_limit', '-1');
        if ((string) ini_get('memory_limit') !== '-1') {
            @ini_set('memory_limit', '3072M');
        }

        $comparison = OfferComparison::query()->find($this->comparisonId);
        if (! $comparison) {
            return;
        }

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $meta['processing_started_at'] = now()->toIso8601String();
        $meta['processing_pid'] = getmypid() ?: null;
        $comparison->update([
            'status' => 'processing',
            'error_message' => null,
            'meta' => $meta,
        ]);

        $names = is_array($meta['predmer_file_names'] ?? null) ? $meta['predmer_file_names'] : [];
        $docs = is_array($meta['predmer_drive_docs'] ?? null) ? $meta['predmer_drive_docs'] : [];
        $guessTotal = max(count($names), count($docs), 1);
        $runner->reportProgress($comparison, [
            'done' => 0,
            'total' => $guessTotal,
            'phase' => 'start',
            'current' => null,
            'message' => 'Proces obrade je startovan (PID '.((string) getmypid()).')…',
        ]);

        $paths = $this->localPaths;
        if ($paths === [] && is_array($meta['run_local_paths'] ?? null)) {
            $paths = $meta['run_local_paths'];
        }

        try {
            $runner->run($comparison, is_array($paths) ? $paths : []);
        } catch (\Throwable $e) {
            Log::error('RunOfferComparisonJob failed', [
                'id' => $this->comparisonId,
                'error' => $e->getMessage(),
            ]);
            $fresh = OfferComparison::query()->find($this->comparisonId);
            if ($fresh && $fresh->status !== 'ready') {
                $fresh->update([
                    'status' => 'failed',
                    'error_message' => Str::limit($e->getMessage(), 1000),
                ]);
            }
        } finally {
            // Ne briši run_local_paths na fail — treba za retry. Briši samo temp kopije.
            if (($fresh = OfferComparison::query()->find($this->comparisonId)) && $fresh->status === 'ready') {
                $this->cleanupPaths($paths);
                $m = is_array($fresh->meta) ? $fresh->meta : [];
                unset($m['run_local_paths'], $m['processing_pid']);
                $m['processing_finished_at'] = now()->toIso8601String();
                $fresh->update(['meta' => $m]);
            } else {
                $fresh = OfferComparison::query()->find($this->comparisonId);
                if ($fresh) {
                    $m = is_array($fresh->meta) ? $fresh->meta : [];
                    unset($m['processing_pid']);
                    $m['processing_finished_at'] = now()->toIso8601String();
                    $fresh->update(['meta' => $m]);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $paths
     */
    private function cleanupPaths(array $paths): void
    {
        foreach ($paths as $path) {
            if (is_array($path)) {
                $this->cleanupPaths($path);

                continue;
            }
            if (! is_string($path) || $path === '' || ! is_file($path)) {
                continue;
            }
            // Briši samo temp / run inbox kopije, ne Drive kes.
            if (str_contains($path, DIRECTORY_SEPARATOR.'offer-comparisons'.DIRECTORY_SEPARATOR)
                || str_contains($path, 'offer_up_')
                || str_starts_with($path, sys_get_temp_dir())) {
                @unlink($path);
            }
        }
    }
}
