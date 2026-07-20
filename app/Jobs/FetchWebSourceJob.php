<?php

namespace App\Jobs;

use App\Models\AiWebSource;
use App\Services\AI\Web\WebSourceIngestService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class FetchWebSourceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(
        public readonly int $webSourceId,
        public readonly bool $indexSync = false,
        public readonly bool $ignoreRateLimit = false,
        public readonly bool $force = false,
    ) {}

    public function handle(WebSourceIngestService $ingest): void
    {
        $source = AiWebSource::query()->findOrFail($this->webSourceId);
        $ingest->ingest($source, $this->indexSync, $this->ignoreRateLimit, $this->force);
    }
}
