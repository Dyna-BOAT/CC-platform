<?php

namespace App\Console\Commands;

use App\Models\AiDocument;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class PredmerSyncPlaybookCommand extends Command
{
    protected $signature = 'predmer:sync-playbook
                            {--index : Pokreni ai:index-documents za source=predmer_playbook --sync}';

    protected $description = 'Sinhronizuj resources/ai/predmer-playbook/*.md u ai_documents (Qdrant kolekcija predmer_playbook)';

    public function handle(): int
    {
        $dir = (string) config('predmer.playbook.path', resource_path('ai/predmer-playbook'));
        if (! is_dir($dir)) {
            $this->error('Playbook folder ne postoji: '.$dir);

            return self::FAILURE;
        }

        $synced = 0;
        foreach (File::files($dir) as $file) {
            if (! in_array(strtolower($file->getExtension()), ['md', 'txt'], true)) {
                continue;
            }

            $content = (string) File::get($file->getPathname());
            $title = $this->titleFromContent($content, $file->getFilenameWithoutExtension());
            $externalId = 'predmer_playbook:'.Str::slug($file->getFilenameWithoutExtension());

            $doc = AiDocument::query()->firstOrNew(['external_id' => $externalId]);
            $doc->fill([
                'project_id' => null,
                'document_type' => 'predmer_playbook',
                'source' => 'predmer_playbook',
                'title' => $title,
                'content' => $content,
                'content_hash' => hash('sha256', $content),
                'mime_type' => 'text/markdown',
                'status' => 'active',
                'collection_key' => 'predmer_playbook',
            ]);
            $doc->save();
            $synced++;
            $this->line("  ✓ {$title} (ai_documents #{$doc->id})");
        }

        $this->info("Sinhronizovano {$synced} playbook fajl(ova).");

        if ($this->option('index') && $synced > 0) {
            $this->call('ai:index-documents', [
                '--source' => 'predmer_playbook',
                '--sync' => true,
                '--limit' => max(50, $synced),
            ]);
        } else {
            $this->line('Za indeks u Qdrant: php artisan predmer:sync-playbook --index');
        }

        return self::SUCCESS;
    }

    private function titleFromContent(string $content, string $fallback): string
    {
        if (preg_match('/^title:\s*(.+)$/mi', $content, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/^#\s+(.+)$/m', $content, $m)) {
            return trim($m[1]);
        }

        return Str::headline(str_replace('-', ' ', $fallback));
    }
}
