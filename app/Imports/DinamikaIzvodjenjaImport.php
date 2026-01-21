<?php

namespace App\Imports;

use App\Models\DinamikaIzvodjenja;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class DinamikaIzvodjenjaImport implements ToModel, WithHeadingRow
{
    protected $extra;

    public function __construct(array $extra = [])
    {
        $this->extra = $extra;
    }

    public function model(array $row)
    {
        // First column: sifra_ugovaranja (stored only in dinamika_izvodjenja)
        // Second column: sifra (used to find kategorije for both dinamika and plan)
        
        if (empty($row['sifra'])) return null;

        // Get sifra_ugovaranja from first column (if exists)
        $sifra_ugovaranja = $row['sifra_ugovaranja'] ?? null;

        // Use 'sifra' (second column) to find kategorije
        $pozicija = PozicijaRadova::with('vrsta.grupa')
            ->where('sifra', $row['sifra'])
            ->first();

        $grupa_id = null;
        $vrsta_id = null;
        $pozicija_id = null;

        if ($pozicija) {
            // Ako postoji pozicija
            $pozicija_id = $pozicija->id;
            $vrsta_id = $pozicija->vrsta->id ?? null;
            $grupa_id = $pozicija->vrsta->grupa->id ?? null;
        } else {
            // Ako nema pozicije, pokušaj da nađeš vrstu radova
            $vrsta = VrstaRadova::with('grupa')
                ->where('sifra', $row['sifra'])
                ->first();

            if ($vrsta) {
                $vrsta_id = $vrsta->id;
                $grupa_id = $vrsta->grupa->id ?? null;
            } else {
                // Ako nema ni vrste, pokušaj da nađeš grupu radova
                $grupa = GrupaRadova::where('sifra', $row['sifra'])->first();
                if ($grupa) {
                    $grupa_id = $grupa->id;
                }
            }
        }
        
        if (!$pozicija_id && !$vrsta_id && !$grupa_id) {
            return null;
        }
        // Format datuma iz Excela - čuvamo u pocetak_ir, kraj_ir i potpisivanje_ugovora
        $pocetak_ir = null;
        $kraj_ir = null;
        $potpisivanje_ugovora = null;
        
        if (isset($row['start']) && !empty($row['start'])) {
            try {
                $startValue = is_numeric($row['start']) ? (int)$row['start'] : strtotime($row['start']);
                if ($startValue) {
                    $pocetak_ir = is_numeric($row['start']) 
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($startValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($row['start'])->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $pocetak_ir = null;
            }
        }
        
        if (isset($row['finish']) && !empty($row['finish'])) {
            try {
                $finishValue = is_numeric($row['finish']) ? (int)$row['finish'] : strtotime($row['finish']);
                if ($finishValue) {
                    $kraj_ir = is_numeric($row['finish'])
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($finishValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($row['finish'])->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $kraj_ir = null;
            }
        }
        
        if (isset($row['contract']) && !empty($row['contract'])) {
            try {
                $contractValue = is_numeric($row['contract']) ? (int)$row['contract'] : strtotime($row['contract']);
                if ($contractValue) {
                    $potpisivanje_ugovora = is_numeric($row['contract'])
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($contractValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($row['contract'])->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $potpisivanje_ugovora = null;
            }
        }

        return DinamikaIzvodjenja::create([
            'project_id' => $this->extra['project_id'] ?? null,
            'tender_id' => $this->extra['tender_id'] ?? null,
            'user_id' => $this->extra['user_id'] ?? null,
            'plan_ugovaranja_id' => $this->extra['plan_ugovaranja_id'] ?? null,
            'sifra_ugovaranja' => $sifra_ugovaranja,  // First column from Excel
            'grupa_radova_id' => $grupa_id,
            'vrsta_radova_id' => $vrsta_id,
            'pozicija_radova_id' => $pozicija_id,
            'opis_radova' => $row['activity'] ?? null,
            'pocetak_ir' => $pocetak_ir,
            'kraj_ir' => $kraj_ir,
            'potpisivanje_ugovora' => $potpisivanje_ugovora,  // Contract date from Excel
            'napomene' => $row['duration'] ?? null,
            'planirana_vrednost_radova' => null,
            'verzija_br' => $this->extra['verzija_br'] ?? 1,  // Koristi verziju direktno iz kontrolera
            'import_file_name' => $this->extra['import_file_name'] ?? null,
            'import_file_google_id' => $this->extra['import_file_google_id'] ?? null,
            'import_date' => $this->extra['import_date'] ?? null,
        ]);

        // return PlanUgovaranja::create([
        //     'grupa_radova_id' => $row['grupa_radova_id'],
        //     'vrsta_radova_id' => $row['vrsta_radova_id'],
        //     'pozicija_radova_id' => $row['pozicija_radova_id'],
        //     'project_id' => $this->extra['project_id'] ?? null,
        //     'user_id' => $this->extra['user_id'] ?? null,
        //     'tender_id' => $this->extra['tender_id'] ?? null,
        //     'verzija_dinamike_br' =>  $this->extra['verzija_br'] ?? null,
        //     'grupa_radova' => isset($row['activities'])
        //         ? \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', trim($row['activities'])), 255, '')
        //         : null,
        //     'status' => 'nije_ugovoreno',
        //     'pocetak_ir' => $planirani_pocetak,
        //     'napomene' => 'Trajanje radova: ' . $row['duration'] . '.' ?? null,
        //     'vrednost_radova' => $row['cost'] ?? null,
        // ]);
    }
}
