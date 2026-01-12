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
        //  if (!preg_match('/^\d+\.\d+\.\d+\.(?:[a-zA-Z])?$/', $row['sifra'])) return null;
        if ($row['sifra'] == null) return null;

        // Pokušaj prvo da nađeš poziciju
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
        // Format datuma iz Excela
        $planirani_pocetak = null;
        $planirani_kraj = null;
        
        if (isset($row['start']) && !empty($row['start'])) {
            try {
                $startValue = is_numeric($row['start']) ? (int)$row['start'] : strtotime($row['start']);
                if ($startValue) {
                    $planirani_pocetak = is_numeric($row['start']) 
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($startValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($row['start'])->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $planirani_pocetak = null;
            }
        }
        
        if (isset($row['finish']) && !empty($row['finish'])) {
            try {
                $finishValue = is_numeric($row['finish']) ? (int)$row['finish'] : strtotime($row['finish']);
                if ($finishValue) {
                    $planirani_kraj = is_numeric($row['finish'])
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($finishValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($row['finish'])->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $planirani_kraj = null;
            }
        }

        return DinamikaIzvodjenja::create([
            'project_id' => $this->extra['project_id'] ?? null,
            'tender_id' => $this->extra['tender_id'] ?? null,
            'user_id' => $this->extra['user_id'] ?? null,
            'plan_ugovaranja_id' => $this->extra['plan_ugovaranja_id'] ?? null,
            'grupa_radova_id' => $grupa_id,
            'vrsta_radova_id' => $vrsta_id,
            'pozicija_radova_id' => $pozicija_id,
            'opis' => $row['activity'] ?? null,
            'planirani_pocetak' => $planirani_pocetak,
            'planirani_kraj' => $planirani_kraj,
            'napomene' => $row['duration'] ?? null,
            'vrednost_radova' => null,
            'verzija_br' => ($this->extra['verzija_br'] ?? 0) + 1,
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
