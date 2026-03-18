<?php

namespace App\Imports;

use App\Models\DinamikaIzvodjenja;
use App\Models\PlanUgovaranja;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DinamikaIzvodjenjaImport implements ToModel, WithHeadingRow
{
    protected $extra;

    public function __construct(array $extra = [])
    {
        $this->extra = $extra;
    }

    public function model(array $row)
    {
        $getCell = function (array $row, array $keys) {
            foreach ($keys as $k) {
                if (isset($row[$k]) && trim((string)$row[$k]) !== '') return $row[$k];
                // also try lowercase/trimmed keys if headers slightly differ
                $lk = strtolower(trim($k));
                foreach ($row as $rk => $rv) {
                    if (strtolower(trim($rk)) === $lk && trim((string)$rv) !== '') return $rv;
                }
            }
            return null;
        };
        // First column: sifra_ugovaranja (used to create PlanUgovaranja)
        // Second column: sifra (used to find kategorije for dinamika)

        $sifra_ugovaranja_present = isset($row['sifra_ugovaranja']) && trim((string)$row['sifra_ugovaranja']) !== '';
        $sifra_present = isset($row['sifra']) && trim((string)$row['sifra']) !== '';

        // If neither identifier present, nothing to import
        if (!$sifra_present && !$sifra_ugovaranja_present) return null;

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

        // We'll create/update PlanUgovaranja later after we compute categories/dates/price
        $createdPlan = null;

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
            // If there's no kategori mapping but we created a Plan above, still create dinamika only when 'sifra' exists
            if (!$sifra_present) return null;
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

        $rawPlaniraniPocetak = $getCell($row, ['planirani_pocetak', 'planirani početak', 'pocetak', 'pocetak_ir', 'planirani_start']);
        if ($rawPlaniraniPocetak) {
            try {
                $startValue = is_numeric($rawPlaniraniPocetak) ? (int)$rawPlaniraniPocetak : strtotime($rawPlaniraniPocetak);
                if ($startValue) {
                    $pocetak_ir = is_numeric($rawPlaniraniPocetak)
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($startValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($rawPlaniraniPocetak)->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $pocetak_ir = null;
                \Illuminate\Support\Facades\Log::warning('Dinamika import: failed parsing planirani_pocetak', ['row' => $row, 'error' => $e->getMessage()]);
            }
        }

        // Parse planirani_kraj (Planirani kraj) using the same flexible header matching
        $rawPlaniraniKraj = $getCell($row, ['planirani_kraj', 'planirani kraj', 'kraj', 'kraj_ir', 'planirani_end']);
        if ($rawPlaniraniKraj) {
            try {
                $endValue = is_numeric($rawPlaniraniKraj) ? (int)$rawPlaniraniKraj : strtotime($rawPlaniraniKraj);
                if ($endValue) {
                    $kraj_ir = is_numeric($rawPlaniraniKraj)
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($endValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($rawPlaniraniKraj)->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $kraj_ir = null;
                \Illuminate\Support\Facades\Log::warning('Dinamika import: failed parsing planirani_kraj', ['row' => $row, 'error' => $e->getMessage()]);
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

        // Try to read an "izlazna ponuda" price from common header names
        $rawIzlazna = $getCell($row, ['vrednost_izlazna_ponuda', 'izlazna_ponuda', 'vrednost_ponude', 'ponuda', 'izlazna', 'vrednost_izlazne_ponude']);
        $izlaznaPrice = $rawIzlazna ?? null;
        if (is_string($izlaznaPrice)) {
            $izlaznaPrice = trim($izlaznaPrice);
            $izlaznaPrice = str_replace(["\xc2\xa0", ' '], '', $izlaznaPrice);
            $izlaznaPrice = str_replace('.', '', $izlaznaPrice);
            $izlaznaPrice = str_replace(',', '.', $izlaznaPrice);
            $izlaznaPrice = preg_replace('/[^0-9.\-]/', '', $izlaznaPrice);
            $izlaznaPrice = $izlaznaPrice === '' ? null : (float)$izlaznaPrice;
        }

        // If row contains sifra_ugovaranja, create or update PlanUgovaranja entry
        if ($sifra_ugovaranja_present) {
            // normalize napomene (used to distinguish multiple plans with same sifra_ugovaranja)
            $rawNapomene = $row['napomene'] ?? $row['opis_aktivnosti'] ?? null;
            $napomene = is_string($rawNapomene) ? trim(preg_replace('/\s+/', ' ', $rawNapomene)) : null;

            $planData = [
                'project_id' => $this->extra['project_id'] ?? null,
                'user_id' => $this->extra['user_id'] ?? null,
                'grupa_radova_id' => $grupa_id,
                'vrsta_radova_id' => $vrsta_id,
                'pozicija_radova_id' => $pozicija_id,
                'opis' => $row['opis_aktivnosti'] ?? null,
                'status' => 'nije_ugovoreno',
                'potpisivanje_ugovora' => $potpisivanje_ugovora,
                'pocetak_ir' => $pocetak_ir,
                'kraj_ir' => $kraj_ir,
                'vrednost_radova' => $price,
                'sifra' => $row['sifra'] ?? null,
                'sifra_ugovaranja' => $sifra_ugovaranja,
                'verzija_dinamike_br' => $this->extra['verzija_br'] ?? 1,
            ];
            if (Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id')) {
                $planData['podpozicija_radova_id'] = $podpozicija_id;
            }

            // Find existing plan by project + sifra_ugovaranja + napomene (one row -> one plan)
            $normalizedNap = $napomene ? trim((string)$napomene) : '';
            $found = PlanUgovaranja::where('project_id', $this->extra['project_id'] ?? null)
                ->where('sifra_ugovaranja', $sifra_ugovaranja)
                ->whereRaw("TRIM(IFNULL(napomene, '')) = ?", [$normalizedNap])
                ->first();

            if ($found) {
                $verzija = $this->extra['verzija_br'] ?? 1;

                // Normalize existing napomene for comparison
                $existingNapomene = trim((string)($found->napomene ?? ''));

                // If caller prefers imported plan data, apply planData unconditionally (limited to plan fields)
                if (!empty($this->extra['prefer_imported_plan_data'])) {
                    $planData['napomene'] = $napomene ?: $existingNapomene;
                    $found->update($planData);
                    $createdPlan = $found;
                } elseif ($verzija == 1) {
                    // For importing version 1: allow updating plan fields as before (prefer imported napomene)
                    $planData['napomene'] = $napomene ?: $existingNapomene;
                    $found->update($planData);
                    $createdPlan = $found;
                } else {
                    // For subsequent versions: only update plan dates when identifiers match exactly
                    // Only update plan dates when this import row itself contains the matching sifra_ugovaranja
                    $rowHasSifraUgov = $sifra_ugovaranja !== null && trim((string)$sifra_ugovaranja) !== '';
                    $rowMatchesPlanSifraUgov = $rowHasSifraUgov && (trim((string)$sifra_ugovaranja) === trim((string)($found->sifra_ugovaranja ?? '')));
                    $identicalNapomene = ($napomene ? $napomene : '') === $existingNapomene;

                    if ($rowMatchesPlanSifraUgov && $identicalNapomene) {
                        // For subsequent imports we do NOT overwrite plan's planned dates.
                        // Only record the dinamika version on the plan to keep it in sync.
                        $found->update(['verzija_dinamike_br' => $verzija]);
                        Log::info('Dinamika import: recorded PlanUgovaranja verzija for matching identifiers', [
                            'project_id' => $this->extra['project_id'] ?? null,
                            'plan_id' => $found->id,
                            'sifra' => $found->sifra,
                            'sifra_ugovaranja' => $found->sifra_ugovaranja,
                            'verzija' => $verzija,
                        ]);
                        $createdPlan = $found;
                    } else {
                        Log::info('Dinamika import skipped PlanUgovaranja update - identifiers differ', [
                            'project_id' => $this->extra['project_id'] ?? null,
                            'sifra' => $row['sifra'] ?? null,
                            'sifra_ugovaranja' => $sifra_ugovaranja,
                            'import_napomene' => $napomene,
                            'existing_napomene' => $existingNapomene,
                            'verzija' => $verzija,
                        ]);
                    }
                }
            } else {
                $planData['napomene'] = $napomene;
                $createdPlan = PlanUgovaranja::createIfHasSifra($planData);
            }
        }

        // Determine plan_ugovaranja_id: prefer extra, else plan created above (by sifra_ugovaranja), else try to find by sifra_ugovaranja
        $planUgovaranjaId = $this->extra['plan_ugovaranja_id'] ?? null;
        if (!$planUgovaranjaId && isset($createdPlan) && $createdPlan instanceof PlanUgovaranja) {
            $planUgovaranjaId = $createdPlan->id;
        }
        if (!$planUgovaranjaId && $sifra_ugovaranja) {
            $rawNapomene = $row['napomene'] ?? $row['opis_aktivnosti'] ?? null;
            $normalizedNap = is_string($rawNapomene) ? trim(preg_replace('/\s+/', ' ', $rawNapomene)) : '';
            $foundPlan = PlanUgovaranja::where('project_id', $this->extra['project_id'] ?? null)
                ->where('sifra_ugovaranja', $sifra_ugovaranja)
                ->whereRaw("TRIM(IFNULL(napomene, '')) = ?", [$normalizedNap])
                ->first();
            if ($foundPlan) $planUgovaranjaId = $foundPlan->id;
        }

        // NEW RULE: svaka stavka iz Dinamike mora imati Plan stavku (i bez sifra_ugovaranja).
        // Ako nemamo plan iz sifra_ugovaranja, pokušaj da nađeš/kreiraš 1:1 plan po sifri stavke.
        if (!$planUgovaranjaId && $sifra_present) {
            $verzija = (int) ($this->extra['verzija_br'] ?? 1);
            $opisAkt = $row['opis_aktivnosti'] ?? null;
            $opisNorm = is_string($opisAkt) ? trim(preg_replace('/\s+/', ' ', $opisAkt)) : null;

            $existing = PlanUgovaranja::where('project_id', $this->extra['project_id'] ?? null)
                ->where('verzija_dinamike_br', $verzija)
                ->where('sifra', $row['sifra'] ?? null)
                ->when($opisNorm !== null, fn($q) => $q->whereRaw("TRIM(IFNULL(opis, '')) = ?", [$opisNorm]))
                ->first();

            $planData = [
                'project_id' => $this->extra['project_id'] ?? null,
                'user_id' => $this->extra['user_id'] ?? null,
                'grupa_radova_id' => $grupa_id,
                'vrsta_radova_id' => $vrsta_id,
                'pozicija_radova_id' => $pozicija_id,
                'opis' => $opisNorm,
                'status' => 'planirano',
                'potpisivanje_ugovora' => $potpisivanje_ugovora,
                'pocetak_ir' => $pocetak_ir,
                'kraj_ir' => $kraj_ir,
                'vrednost_radova' => $price,
                'sifra' => $row['sifra'] ?? null,
                'sifra_ugovaranja' => $sifra_ugovaranja,
                'verzija_dinamike_br' => $verzija,
                'napomene' => is_string(($row['napomene'] ?? null)) ? trim(preg_replace('/\s+/', ' ', (string)$row['napomene'])) : null,
            ];
            if (Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id')) {
                $planData['podpozicija_radova_id'] = $podpozicija_id;
            }

            $planModel = $existing ? tap($existing)->update($planData) : PlanUgovaranja::create($planData);
            $planUgovaranjaId = $planModel->id;
        }

        // Only create Dinamika if row has 'sifra' (user requirement)
        if (!$sifra_present) {
            if (!$pocetak_ir && !$kraj_ir) {
                Log::info('Dinamika import: missing planirani dates for row', [
                    'sifra' => $row['sifra'] ?? null,
                    'sifra_ugovaranja' => $row['sifra_ugovaranja'] ?? null,
                    'row_sample' => array_slice($row, 0, 10)
                ]);
            }
            
            return null;
        }

        $rawKolicina = $getCell($row, ['kolicina', 'količina', 'kol', 'quantity']);
        $kolicina = $rawKolicina !== null ? $rawKolicina : null;

        $jedinica_mere = $getCell($row, ['jedinica_mere', 'jedinica mere', 'jm', 'unit', 'j. mere']);
        $jedinica_mere = $jedinica_mere !== null ? trim((string)$jedinica_mere) : null;

        Log::info('Dinamika import: creating Dinamika row', [
            'project_id' => $this->extra['project_id'] ?? null,
            'sifra' => $row['sifra'] ?? null,
            'sifra_ugovaranja' => $sifra_ugovaranja,
            'plan_ugovaranja_id' => $planUgovaranjaId,
            'verzija_br' => $this->extra['verzija_br'] ?? 1,
        ]);

        return DinamikaIzvodjenja::create([
            'project_id' => $this->extra['project_id'] ?? null,
            'tender_id' => $this->extra['tender_id'] ?? null,
            'user_id' => $this->extra['user_id'] ?? null,
            'plan_ugovaranja_id' => $planUgovaranjaId,
            'sifra' => $row['sifra'] ?? null,
            'sifra_ugovaranja' => $sifra_ugovaranja,
            'grupa_radova_id' => $grupa_id,
            'vrsta_radova_id' => $vrsta_id,
            'pozicija_radova_id' => $pozicija_id,
            'podpozicija_radova_id' => $podpozicija_id,
            'opis_radova' => $row['opis_aktivnosti'] ?? null,
            'kolicina' => $kolicina,
            'jedinica_mere' => $jedinica_mere,
            'pocetak_ir' => $pocetak_ir,  // Planirani početak
            'kraj_ir' => $kraj_ir,  // Planirani kraj
            'potpisivanje_ugovora' => $potpisivanje_ugovora,  // Datum potpisivanja ugovora
            'realni_pocetak' => $realni_pocetak,  // Datum početka radova
            'realni_kraj' => $realni_kraj,  // Datum kraja radova
            'napomene' => $row['napomene'] ?? null,
            'planirana_vrednost_radova' => $price,
            'vrednost_radova_izlazna_ponuda' => $izlaznaPrice ?? null,
            'verzija_br' => $this->extra['verzija_br'] ?? 1,
            'tip_verzije' => 'import',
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
