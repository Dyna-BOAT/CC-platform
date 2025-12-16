<?php

namespace App\Imports;

use App\Models\DinamikaIzvodjenja;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use Illuminate\Foundation\Exceptions\Renderer\Exception;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Excel;
use Maatwebsite\Excel\Facades\Excel as FacadesExcel;

class DinamikaIzvodjenjaImport implements ToModel, WithHeadingRow
{
    protected $extra;

    public function __construct(array $extra = [])
    {
        $this->extra = $extra;
    }



    public function model(array $row)
    {
        if (!preg_match('/^\d+\.\d+\.\d+\.(?:[a-zA-Z])?$/', $row['sifra'])) return null;

        $pozicija = PozicijaRadova::with('vrsta.grupa')
            ->where('sifra', $row['sifra'])
            ->first();


        // dd($pozicija->vrsta->id);

        if (!$pozicija) return null;

        // Format datuma iz Excela
        $planirani_pocetak = isset($row['start']) ?  Carbon::createFromTimestamp(strtotime('1900-01-01') + ($row['start'] - 2) * 86400)->format('Y-m-d') : null;
        $planirani_kraj = isset($row['finish']) ?  Carbon::createFromTimestamp(strtotime('1900-01-01') + ($row['finish'] - 2) * 86400)->format('Y-m-d') : null;

        try {
            $dinamika = DinamikaIzvodjenja::create([
                'project_id' => $this->extra['project_id'] ?? null,
                'tender_id' => $this->extra['tender_id'] ?? null,
                'user_id' => $this->extra['user_id'] ?? null,
                'plan_ugovaranja_id' => $this->extra['plan_ugovaranja_id'] ?? null,
                'grupa_radova_id' => $pozicija->vrsta->grupa->id ?? null,
                'vrsta_radova_id' => $pozicija->vrsta->id ?? null,
                'pozicija_radova_id' => $pozicija->id ?? null,
                'opis' => $row['activity'] ?? null,
                'planirani_pocetak' => $planirani_pocetak,
                'planirani_kraj' => $planirani_kraj,
                'napomene' => $row['duration'] ?? null,
                'vrednost_radova' => null,
                'verzija_br' => $this->extra['verzija_br'] + 1 ?? null,
            ]);
        } catch (Exception $e) {
            dd($e);
        }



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
