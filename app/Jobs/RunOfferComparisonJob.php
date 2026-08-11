<?php

namespace App\Jobs;

use App\Models\OfferComparison;
use App\Services\OfferComparison\OfferComparisonRunner;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class RunOfferComparisonJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 600;

    /**
     * @param  array<string, string>  $localPaths  predmer|bid_{id} => absolute path
     */
    public function __construct(
        public int $comparisonId,
        public array $localPaths = [],
    ) {}

    public function handle(OfferComparisonRunner $runner): void
    {
        $comparison = OfferComparison::find($this->comparisonId);
        if (! $comparison) {
            return;
        }

        try {
            $runner->run($comparison, $this->localPaths);
        } catch (\Throwable $e) {
            Log::error('RunOfferComparisonJob failed', [
                'id' => $this->comparisonId,
                'error' => $e->getMessage(),
            ]);
        } finally {
            foreach ($this->localPaths as $path) {
                if (is_string($path) && is_file($path)) {
                    @unlink($path);
                }
            }
        }
    }
}
