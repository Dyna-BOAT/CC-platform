<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ImportPartners extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'import:partners {file}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import pratners data';

    public function handle()
    {
        $filePath = 'app/svi_poslovni_partneri_fin.csv';
        $logErrors = storage_path('app/sporni_podaci.csv');

        if (!file_exists($filePath)) {
            $this->error("File not found: $filePath");
            return 1;
        }

        $handle = fopen($filePath, 'r'); // otvaramo CSV fajl
        if ($handle === false) {
            $this->error("Cannot open file: $filePath");
            return 1;
        }

        $badHandle = fopen($logErrors, 'w'); // otvorimo fajl za problematične redove
        if ($badHandle === false) {
            $this->error("Cannot open log file: $logErrors");
            return 1;
        }

        $rowNumber = 0;

        while (($data = fgetcsv($handle, 1000, ',')) !== false) {
            $rowNumber++;

            if (count($data) > 4) {
                //Proveri zasto ne upisuje u file za errors
                fputcsv($badHandle, array_merge([$rowNumber], $data, ['Too many columns']));
                continue;
            }

            $naziv = $data[0] ?? null;
            $mesto = $data[1] ?? null;
            $drzava = $data[2] ?? null;
            $pib = $data[3] ?? null;
            $identifikacioni_broj = $data[4] ?? null;
                try {
                    DB::table('poslovni_partner')->insert([
                        'naziv' => $naziv,
                        'mesto' => $mesto,
                        'drzava' => $drzava,
                        'pib' => $pib,
                        'identifikacioni_broj' => $identifikacioni_broj,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } catch (QueryException $e) {
                    // hvata MySQL grešku
                    // fputcsv($badHandle, array_merge($data, [$e->getMessage()]));
                    continue; // nastavi sa sledećim redom
                }
        }

        fclose($handle);
        fclose($badHandle);

        $this->info("CSV import finished. Problematic rows saved to: $logErrors");
    }
}
