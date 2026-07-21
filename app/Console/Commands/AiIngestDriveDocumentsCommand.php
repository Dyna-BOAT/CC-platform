<?php

namespace App\Console\Commands;

use App\Jobs\IngestDriveDocumentsJob;
use App\Jobs\ProcessDocumentForAIJob;
use App\Models\AiDocument;
use App\Models\Project;
use App\Services\AI\Drive\DriveDocumentTextIngestService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class AiIngestDriveDocumentsCommand extends Command
{
    protected $signature = 'ai:ingest-drive-documents
                            {project? : Project ID}
                            {--all : Ingest for all projects with Google Drive}
                            {--limit= : Max files per project}
                            {--index : Queue Qdrant indexing after ingest}
                            {--sync : Run synchronously (no queue)}';

    protected $description = 'Extract text from project Drive documents into ai_documents';

    public function handle(DriveDocumentTextIngestService $ingest): int
    {
        $projects = $this->resolveProjects();
        if ($projects->isEmpty()) {
            return self::FAILURE;
        }

        $limit = $this->option('limit') !== null ? max(1, (int) $this->option('limit')) : null;
        $queueIndex = (bool) $this->option('index');
        $sync = (bool) $this->option('sync');

        foreach ($projects as $project) {
            $this->info("Projekat #{$project->id} — {$project->name}");

            if ($sync) {
                $stats = $ingest->ingestProject($project, $limit);
                $this->line("  scanned={$stats['scanned']} ingested={$stats['ingested']} skipped={$stats['skipped']} failed={$stats['failed']}");
                foreach ($stats['errors'] as $error) {
                    $this->warn('  '.$error);
                }

                if ($queueIndex) {
                    $this->indexProjectDocuments($project->id, $limit, true);
                }

                continue;
            }

            IngestDriveDocumentsJob::dispatch($project->id, $limit, $queueIndex);
            $this->line('  queued ingest job');
        }

        if (! $sync) {
            $this->info('Ingest job-ovi su u redu.');
        }

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, Project>
     */
    private function resolveProjects(): Collection
    {
        if ($this->option('all')) {
            return Project::query()
                ->whereNotNull('google_refresh_token')
                ->orderBy('id')
                ->get();
        }

        $projectId = $this->argument('project');
        if ($projectId === null) {
            $this->error('Navedi project ID ili koristi --all.');

            return collect();
        }

        $project = Project::query()->find((int) $projectId);
        if (! $project) {
            $this->error('Projekat nije pronađen.');

            return collect();
        }

        return collect([$project]);
    }

    private function indexProjectDocuments(int $projectId, ?int $limit, bool $sync): void
    {
        $query = AiDocument::query()
            ->where('project_id', $projectId)
            ->where('source', 'drive')
            ->where('status', 'active')
            ->whereNotNull('content')
            ->where('content', '!=', '')
            ->orderByDesc('updated_at');

        if ($limit !== null) {
            $query->limit($limit);
        }

        foreach ($query->get() as $doc) {
            if ($sync) {
                ProcessDocumentForAIJob::dispatchSync($doc->id);
                $this->line("  indexed #{$doc->id} {$doc->title}");
            } else {
                ProcessDocumentForAIJob::dispatch($doc->id);
            }
        }
    }
}
