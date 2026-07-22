<?php

namespace App\Jobs;

use App\Models\Project;
use App\Services\AI\Drive\DriveDocumentTextIngestService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class IngestDriveDocumentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout;

    public function __construct(
        public readonly int $projectId,
        public readonly ?int $limit = null,
        public readonly bool $queueIndex = false,
    ) {
        $this->timeout = max(60, (int) config('ai.drive_ingest.job_timeout', 600));
    }

    public function handle(DriveDocumentTextIngestService $ingest): void
    {
        $project = Project::query()->findOrFail($this->projectId);
        $ingest->ingestProject($project, $this->limit);

        if (! $this->queueIndex) {
            return;
        }

        $docs = \App\Models\AiDocument::query()
            ->where('project_id', $project->id)
            ->where('source', 'drive')
            ->where('status', 'active')
            ->whereNotNull('content')
            ->where('content', '!=', '')
            ->orderByDesc('updated_at')
            ->limit($this->limit ?? 500)
            ->get();

        foreach ($docs as $doc) {
            if ($doc->needsAiIndexing()) {
                ProcessDocumentForAIJob::dispatch($doc->id);
            }
        }
    }
}
