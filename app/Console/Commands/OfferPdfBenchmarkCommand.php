<?php

namespace App\Console\Commands;

use App\Services\DocumentAi\BoqExtractor;
use App\Services\DocumentAi\DocumentAiRouter;
use Illuminate\Console\Command;

class OfferPdfBenchmarkCommand extends Command
{
    protected $signature = 'offer-pdf:benchmark {path : PDF fajl ili folder}';

    protected $description = 'Uporedi Document AI providere na PDF ponudi (Docling / PP-Structure / native OCR)';

    public function handle(DocumentAiRouter $router, BoqExtractor $extractor): int
    {
        $path = $this->argument('path');
        $files = [];
        if (is_dir($path)) {
            foreach (glob(rtrim($path, '/\\').'/*.{pdf,PDF}') ?: [] as $f) {
                $files[] = $f;
            }
        } elseif (is_file($path)) {
            $files[] = $path;
        } else {
            $this->error('Fajl/folder ne postoji: '.$path);

            return self::FAILURE;
        }

        if ($files === []) {
            $this->warn('Nema PDF fajlova.');

            return self::FAILURE;
        }

        foreach ($files as $file) {
            $this->info('=== '.basename($file).' ===');
            $t0 = microtime(true);
            try {
                $doc = $router->analyze($file, basename($file));
                $items = $extractor->extract($doc);
                $ms = (int) round((microtime(true) - $t0) * 1000);
                $this->line(sprintf(
                    'provider=%s tables=%d items=%d chars=%d time=%dms',
                    $doc->source,
                    count($doc->tables),
                    count($items),
                    mb_strlen($doc->text !== '' ? $doc->text : $doc->markdown),
                    $ms
                ));
                foreach (array_slice($items, 0, 5) as $it) {
                    $this->line('  - '.($it['sifra'] ?? '?').' | '.mb_substr((string) ($it['opis'] ?? ''), 0, 60)
                        .' | '.$it['kolicina'].' '.$it['jm']);
                }
                if (count($items) > 5) {
                    $this->line('  … +'.(count($items) - 5).' more');
                }
            } catch (\Throwable $e) {
                $this->error($e->getMessage());
            }
            $this->newLine();
        }

        return self::SUCCESS;
    }
}
