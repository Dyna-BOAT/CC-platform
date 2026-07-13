<?php

namespace App\Console\Commands;

use App\Jobs\ProcessDocumentForAIJob;
use App\Models\AiDocument;
use App\Models\ProjectWeeklyReport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AiIndexDocumentsCommand extends Command
{
    protected $signature = 'ai:index-documents
                            {--sync : Run jobs synchronously}
                            {--seed-from-mysql : Seed ai_documents from MySQL text fields}
                            {--limit=100 : Max documents to process}';

    protected $description = 'Index ai_documents into Qdrant (chunk + embed + upsert)';

    public function handle(): int
    {
        if ($this->option('seed-from-mysql')) {
            $seeded = $this->seedFromMysql();
            $this->info("Seeded {$seeded} document(s) from MySQL text fields.");
        }

        $limit = max(1, (int) $this->option('limit'));
        $query = AiDocument::query()
            ->where('status', 'active')
            ->whereNotNull('content')
            ->where('content', '!=', '')
            ->orderBy('id')
            ->limit($limit);

        $docs = $query->get();
        if ($docs->isEmpty()) {
            $this->warn('No active ai_documents with content found.');

            return self::SUCCESS;
        }

        $sync = (bool) $this->option('sync');
        foreach ($docs as $doc) {
            if ($sync) {
                ProcessDocumentForAIJob::dispatchSync($doc->id);
                $this->line("Indexed #{$doc->id} {$doc->title}");
            } else {
                ProcessDocumentForAIJob::dispatch($doc->id);
                $this->line("Queued #{$doc->id} {$doc->title}");
            }
        }

        $this->info('Done: '.$docs->count().' document(s).');

        return self::SUCCESS;
    }

    private function seedFromMysql(): int
    {
        $count = 0;

        if (Schema::hasTable('project_weekly_reports')) {
            $reports = ProjectWeeklyReport::query()
                ->orderByDesc('id')
                ->limit(50)
                ->get();

            foreach ($reports as $report) {
                $parts = array_filter([
                    $report->rezime_nedelje ?? null,
                    $report->vreme_uslovi ?? null,
                    $report->odstupanja ?? null,
                    $report->bznr_kvalitet ?? null,
                    $report->plan_naredne_nedelje ?? null,
                ], fn ($v) => filled($v));

                $content = trim(implode("\n\n", $parts));
                if ($content === '') {
                    continue;
                }

                AiDocument::query()->updateOrCreate(
                    [
                        'source' => 'mysql',
                        'external_id' => 'weekly_report:'.$report->id,
                    ],
                    [
                        'project_id' => $report->project_id ?? null,
                        'document_type' => 'site_report',
                        'title' => 'Nedeljni izveštaj #'.$report->id,
                        'content' => $content,
                        'version' => 1,
                        'status' => 'active',
                        'collection_key' => 'site_reports',
                    ]
                );
                $count++;
            }
        }

        // Generic: scan known longText tables if present
        foreach ($this->commMailTables() as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $rows = \DB::table($table)
                ->whereNotNull('body')
                ->where('body', '!=', '')
                ->orderByDesc('id')
                ->limit(30)
                ->get(['id', 'project_id', 'subject', 'body']);

            foreach ($rows as $row) {
                $content = trim(strip_tags((string) $row->body));
                if ($content === '') {
                    continue;
                }

                AiDocument::query()->updateOrCreate(
                    [
                        'source' => 'mysql',
                        'external_id' => $table.':'.$row->id,
                    ],
                    [
                        'project_id' => $row->project_id ?? null,
                        'document_type' => 'meeting',
                        'title' => $row->subject ?: Str::limit($content, 60),
                        'content' => $content,
                        'version' => 1,
                        'status' => 'active',
                        'collection_key' => 'meetings',
                    ]
                );
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return list<string>
     */
    private function commMailTables(): array
    {
        return [
            'project_comm_mail_dopisi',
            'project_comm_mail_rfi',
            'project_comm_mail_rfc',
            'project_comm_mail_ms',
            'project_comm_mail_obavestenja',
        ];
    }
}
