<?php

namespace App\Imports;

use App\Models\DinamikaIzvodjenja;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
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

        // Get sifra_ugovaranja from first column (if exists) and normalize it
        $sifra_ugovaranja = $row['sifra_ugovaranja'] ?? null;
        if (is_string($sifra_ugovaranja)) {
            $sifra_ugovaranja = trim($sifra_ugovaranja);
            // remove trailing dots and spaces (e.g. "1.3.0.")
            $sifra_ugovaranja = rtrim($sifra_ugovaranja, ". \t\n\r");
            // collapse multiple internal whitespace
            $sifra_ugovaranja = preg_replace('/\s+/', ' ', $sifra_ugovaranja);
            if ($sifra_ugovaranja === '') $sifra_ugovaranja = null;
        }

        // Use 'sifra' (second column) to find kategorije
        // Try to find in order: Podpozicija -> Pozicija -> Vrsta -> Grupa
        
        $grupa_id = null;
        $vrsta_id = null;
        $pozicija_id = null;
        $podpozicija_id = null;

        // 1. Try Podpozicija first
        $podpozicija = PodpozicijaRadova::with('pozicija.vrsta.grupa')
            ->where('sifra', $row['sifra'])
            ->first();

        if ($podpozicija) {
            $podpozicija_id = $podpozicija->id;
            $pozicija_id = $podpozicija->pozicija->id ?? null;
            $vrsta_id = $podpozicija->pozicija->vrsta->id ?? null;
            $grupa_id = $podpozicija->pozicija->vrsta->grupa->id ?? null;
        } else {
            // 2. Try Pozicija
            $pozicija = PozicijaRadova::with('vrsta.grupa')
                ->where('sifra', $row['sifra'])
                ->first();

            if ($pozicija) {
                $pozicija_id = $pozicija->id;
                $vrsta_id = $pozicija->vrsta->id ?? null;
                $grupa_id = $pozicija->vrsta->grupa->id ?? null;
            } else {
                // 3. Try Vrsta
                $vrsta = VrstaRadova::with('grupa')
                    ->where('sifra', $row['sifra'])
                    ->first();

                if ($vrsta) {
                    $vrsta_id = $vrsta->id;
                    $grupa_id = $vrsta->grupa->id ?? null;
                } else {
                    // 4. Try Grupa
                    $grupa = GrupaRadova::where('sifra', $row['sifra'])->first();
                    if ($grupa) {
                        $grupa_id = $grupa->id;
                    }
                }
            }
        }
        
        if (!$podpozicija_id && !$pozicija_id && !$vrsta_id && !$grupa_id) {
            return null;
        }
        
        // Format datuma iz Excela
        // Nova struktura kolona (SRPSKI NAZIVI):
        // 4. planirani_pocetak (Planirani početak) -> pocetak_ir za Plan i Dinamiku
        // 5. planirani_kraj (Planirani kraj) -> kraj_ir za Plan i Dinamiku  
        // 6. datum_ugovaranja (Datum potpisivanja ugovora) -> potpisivanje_ugovora za Plan i Dinamiku
        // 7. datum_pocetka_radova (Datum početka radova) -> realni_pocetak za Dinamiku
        // 8. datum_kraja_radova (Datum kraja radova) -> realni_kraj za Dinamiku
        
        $pocetak_ir = null;  // Planirani početak
        $kraj_ir = null;  // Planirani kraj
        $potpisivanje_ugovora = null;  // Datum potpisivanja ugovora
        $realni_pocetak = null;  // Datum početka radova
        $realni_kraj = null;  // Datum kraja radova
        
        // Planirani početak (planirani_pocetak)
        if (isset($row['planirani_pocetak']) && !empty($row['planirani_pocetak'])) {
            try {
                $startValue = is_numeric($row['planirani_pocetak']) ? (int)$row['planirani_pocetak'] : strtotime($row['planirani_pocetak']);
                if ($startValue) {
                    $pocetak_ir = is_numeric($row['planirani_pocetak']) 
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($startValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($row['planirani_pocetak'])->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $pocetak_ir = null;
            }
        }
        
        // Planirani kraj (planirani_kraj)
        if (isset($row['planirani_kraj']) && !empty($row['planirani_kraj'])) {
            try {
                $finishValue = is_numeric($row['planirani_kraj']) ? (int)$row['planirani_kraj'] : strtotime($row['planirani_kraj']);
                if ($finishValue) {
                    $kraj_ir = is_numeric($row['planirani_kraj'])
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($finishValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($row['planirani_kraj'])->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $kraj_ir = null;
            }
        }
        
        // Datum potpisivanja ugovora (datum_ugovaranja)
        if (isset($row['datum_ugovaranja']) && !empty($row['datum_ugovaranja'])) {
            try {
                $contractValue = is_numeric($row['datum_ugovaranja']) ? (int)$row['datum_ugovaranja'] : strtotime($row['datum_ugovaranja']);
                if ($contractValue) {
                    $potpisivanje_ugovora = is_numeric($row['datum_ugovaranja'])
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($contractValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($row['datum_ugovaranja'])->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $potpisivanje_ugovora = null;
            }
        }
        
        // Realni početak radova (datum_pocetka_radova)
        if (isset($row['datum_pocetka_radova']) && !empty($row['datum_pocetka_radova'])) {
            try {
                $realStartValue = is_numeric($row['datum_pocetka_radova']) ? (int)$row['datum_pocetka_radova'] : strtotime($row['datum_pocetka_radova']);
                if ($realStartValue) {
                    $realni_pocetak = is_numeric($row['datum_pocetka_radova'])
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($realStartValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($row['datum_pocetka_radova'])->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $realni_pocetak = null;
            }
        }
        
        // Realni kraj radova (datum_kraja_radova)
        if (isset($row['datum_kraja_radova']) && !empty($row['datum_kraja_radova'])) {
            try {
                $realFinishValue = is_numeric($row['datum_kraja_radova']) ? (int)$row['datum_kraja_radova'] : strtotime($row['datum_kraja_radova']);
                if ($realFinishValue) {
                    $realni_kraj = is_numeric($row['datum_kraja_radova'])
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($realFinishValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($row['datum_kraja_radova'])->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $realni_kraj = null;
            }
        }

        // Normalize price input (accept localized format like "2.275.596,78")
        $price = $row['cena'] ?? null;
        if (is_string($price)) {
            $price = trim($price);
            $price = str_replace(["\xc2\xa0", ' '], '', $price);
            $price = str_replace('.', '', $price);
            $price = str_replace(',', '.', $price);
            $price = preg_replace('/[^0-9.\-]/', '', $price);
            $price = $price === '' ? null : (float)$price;
        }

        return DinamikaIzvodjenja::create([
            'project_id' => $this->extra['project_id'] ?? null,
            'tender_id' => $this->extra['tender_id'] ?? null,
            'user_id' => $this->extra['user_id'] ?? null,
            'plan_ugovaranja_id' => $this->extra['plan_ugovaranja_id'] ?? null,
            'sifra' => $row['sifra'] ?? null,
            'sifra_ugovaranja' => $sifra_ugovaranja,
            'grupa_radova_id' => $grupa_id,
            'vrsta_radova_id' => $vrsta_id,
            'pozicija_radova_id' => $pozicija_id,
            'podpozicija_radova_id' => $podpozicija_id,
            'opis_radova' => $row['opis_aktivnosti'] ?? null,
            'pocetak_ir' => $pocetak_ir,  // Planirani početak
            'kraj_ir' => $kraj_ir,  // Planirani kraj
            'potpisivanje_ugovora' => $potpisivanje_ugovora,  // Datum potpisivanja ugovora
            'realni_pocetak' => $realni_pocetak,  // Datum početka radova
            'realni_kraj' => $realni_kraj,  // Datum kraja radova
            'napomene' => $row['napomene'] ?? null,
            'planirana_vrednost_radova' => $price,
            'verzija_br' => $this->extra['verzija_br'] ?? 1,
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
