<?php

namespace App\Imports;

use App\Models\DinamikaIzvodjenja;
use App\Models\DinamikaPlanLink;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Support\DinamikaImportRow;
use App\Support\LocalizedNumber;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithCustomCsvSettings;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DinamikaIzvodjenjaImport implements ToModel, WithHeadingRow, WithCustomCsvSettings, WithCalculatedFormulas
{
    protected $extra;
    private int $rows = 0;
    private int $imported = 0;
    private int $skipped = 0;
    private array $skipReasons = [];
    private ?array $firstRowKeys = null;
    private ?array $firstRowSample = null;
    private int $mspSeq = 0;
    private array $usedMspIds = [];

    public function __construct(array $extra = [])
    {
        $this->extra = $extra;
    }

    public function getCsvSettings(): array
    {
        return [
            'delimiter' => $this->extra['csv_delimiter'] ?? ',',
            'enclosure' => '"',
        ];
    }

    public function stats(): array
    {
        return [
            'rows' => $this->rows,
            'imported' => $this->imported,
            'skipped' => $this->skipped,
            'skip_reasons' => $this->skipReasons,
            'first_row_keys' => $this->firstRowKeys,
            'first_row_sample' => $this->firstRowSample,
        ];
    }

    public function model(array $row)
    {
        $this->rows++;
        $row = DinamikaImportRow::normalize($row);
        if ($this->firstRowKeys === null) {
            $this->firstRowKeys = array_slice(array_keys($row), 0, 30);
        }
        $getCell = function (array $row, array $keys) {
            return DinamikaImportRow::get($row, $keys);
        };

        if (DinamikaImportRow::isBlank($row)) {
            $this->skipped++;
            $this->skipReasons['empty_row'] = ($this->skipReasons['empty_row'] ?? 0) + 1;
            return null;
        }
        $sifraVariants = function ($code) {
            if ($code === null) return [];
            $c = is_string($code) ? $code : (string) $code;
            $c = str_replace(["\xc2\xa0", "\u{00A0}"], ' ', $c);
            $c = trim(preg_replace('/\s+/', ' ', $c));
            $c = rtrim($c, " \t\n\r");
            if ($c === '') return [];
            $out = [$c];
            // include both with and without trailing dot (DB often stores trailing dot)
            $noDot = rtrim($c, ".");
            $withDot = rtrim($c, ".") . ".";
            $out[] = $noDot;
            $out[] = $withDot;
            if (str_contains($c, '.')) {
                $parts = array_values(array_filter(explode('.', $c), fn ($p) => $p !== ''));
                if (!empty($parts)) {
                    $norm = [];
                    foreach ($parts as $p) {
                        $p = trim($p);
                        if ($p === '') continue;
                        // remove leading zeros but keep "0"
                        $p2 = ltrim($p, '0');
                        $norm[] = ($p2 === '') ? '0' : $p2;
                        // also keep a 2-digit padded form (common in Excel exports)
                        if (ctype_digit($p2) && strlen($p2) === 1) {
                            $norm[] = str_pad($p2, 2, '0', STR_PAD_LEFT);
                        }
                    }
                    if (!empty($norm)) {
                        $alt = implode('.', $norm);
                        $out[] = $alt;
                        $out[] = rtrim($alt, ".") . ".";
                    }
                }
            }
            // unique, preserve order
            $uniq = [];
            foreach ($out as $v) {
                if (!in_array($v, $uniq, true)) $uniq[] = $v;
            }
            return $uniq;
        };

        $splitSifraParts = function ($code) {
            $c = is_string($code) ? $code : (string) $code;
            $c = str_replace(["\xc2\xa0", "\u{00A0}"], ' ', $c);
            $c = trim(preg_replace('/\s+/', ' ', $c));
            $c = rtrim($c, ". \t\n\r");
            if ($c === '') return [];
            if (!str_contains($c, '.')) return [$c];
            return array_values(array_filter(explode('.', $c), fn ($p) => trim($p) !== ''));
        };
        // First column: sifra_ugovaranja (used to create PlanUgovaranja)
        // Second column: sifra (used to find kategorije for dinamika)

        $rawSifraU = $getCell($row, ['sifra_ugovaranja', 'šifra_ugovaranja', 'sifra ugovaranja', 'šifra ugovaranja']);
        $rawSifra = $getCell($row, ['sifra', 'šifra', 'sifra ', 'šifra ']);
        $wbsKod = $getCell($row, ['wbs_kod', 'wbs kod', 'wbs', 'wbs code']);
        if (is_string($wbsKod)) {
            $wbsKod = trim($wbsKod);
            if ($wbsKod === '') {
                $wbsKod = null;
            }
        } elseif ($wbsKod !== null) {
            $wbsKod = trim((string) $wbsKod);
            if ($wbsKod === '') {
                $wbsKod = null;
            }
        }

        // MS Project files often fill WBS but leave Collision "sifra" empty.
        if (($rawSifra === null || trim((string) $rawSifra) === '') && $wbsKod !== null) {
            $rawSifra = $wbsKod;
        }

        $sifra_ugovaranja_present = $rawSifraU !== null && trim((string)$rawSifraU) !== '';
        $sifra_present = $rawSifra !== null && trim((string)$rawSifra) !== '';

        if ($this->firstRowSample === null) {
            $opisSample = $getCell($row, ['opis_aktivnosti', 'opis aktivnosti', 'task name', 'task_name', 'naziv']);
            $this->firstRowSample = [
                'sifra' => $rawSifra,
                'sifra_ugovaranja' => $rawSifraU,
                'wbs_kod' => $wbsKod,
                'opis_aktivnosti' => is_string($opisSample) ? mb_substr($opisSample, 0, 80) : $opisSample,
            ];
        }

        // Normalize "sifra" consistently (Excel often contains trailing dots/spaces)
        $sifraNormalized = $rawSifra ?? null;
        if (is_string($sifraNormalized)) {
            $sifraNormalized = trim($sifraNormalized);
            $sifraNormalized = rtrim($sifraNormalized, ". \t\n\r");
            $sifraNormalized = preg_replace('/\s+/', ' ', $sifraNormalized);
            if ($sifraNormalized === '') $sifraNormalized = null;
        }

        // Normalize napomene (used as part of uniqueness alongside sifra)
        $napomeneNormalized = $row['napomene'] ?? null;
        if (is_string($napomeneNormalized)) {
            $napomeneNormalized = trim(preg_replace('/\s+/', ' ', $napomeneNormalized));
        }
        $napomeneNormalized = $napomeneNormalized !== null ? (string) $napomeneNormalized : '';

        // If neither identifier present, nothing to import
        if (!$sifra_present && !$sifra_ugovaranja_present) {
            $this->skipped++;
            $this->skipReasons['missing_sifra_and_sifra_ugovaranja'] = ($this->skipReasons['missing_sifra_and_sifra_ugovaranja'] ?? 0) + 1;
            return null;
        }

        // Get sifra_ugovaranja from first column (if exists) and normalize it
        $sifra_ugovaranja = $rawSifraU ?? null;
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
        $sifraToLookup = $sifraNormalized ?? $rawSifra ?? ($row['sifra'] ?? null);
        $lookupCodes = $sifraVariants($sifraToLookup);

        // 1. Try Podpozicija first
        $podpozicija = PodpozicijaRadova::with('pozicija.vrsta.grupa')
            ->whereIn('sifra', !empty($lookupCodes) ? $lookupCodes : [(string) $sifraToLookup])
            ->first();

        if ($podpozicija) {
            $podpozicija_id = $podpozicija->id;
            $pozicija_id = $podpozicija->pozicija->id ?? null;
            $vrsta_id = $podpozicija->pozicija->vrsta->id ?? null;
            $grupa_id = $podpozicija->pozicija->vrsta->grupa->id ?? null;
        } else {
            // 2. Try Pozicija
            $pozicija = PozicijaRadova::with('vrsta.grupa')
                ->whereIn('sifra', !empty($lookupCodes) ? $lookupCodes : [(string) $sifraToLookup])
                ->first();

            if ($pozicija) {
                $pozicija_id = $pozicija->id;
                $vrsta_id = $pozicija->vrsta->id ?? null;
                $grupa_id = $pozicija->vrsta->grupa->id ?? null;
            } else {
                // 3. Try Vrsta
                $vrsta = VrstaRadova::with('grupa')
                    ->whereIn('sifra', !empty($lookupCodes) ? $lookupCodes : [(string) $sifraToLookup])
                    ->first();

                if ($vrsta) {
                    $vrsta_id = $vrsta->id;
                    $grupa_id = $vrsta->grupa->id ?? null;
                } else {
                    // 4. Try Grupa
                    $grupa = GrupaRadova::whereIn('sifra', !empty($lookupCodes) ? $lookupCodes : [(string) $sifraToLookup])->first();
                    if ($grupa) {
                        $grupa_id = $grupa->id;
                    }
                }
            }
        }

        // Fallback: derive hierarchy from sifra digits/parts:
        // In our katalog:
        // - Grupa = X.0.0.
        // - Vrsta = X.Y.0.
        // - Pozicija = X.Y.Z.
        // - Podpozicija = X.Y.Z.W.
        if (!$grupa_id || (!$vrsta_id && !$pozicija_id && !$podpozicija_id)) {
            $parts = $splitSifraParts($sifraToLookup);
            if (!empty($parts)) {
                $codes = [];
                $a = $parts[0] ?? null;
                $b = $parts[1] ?? null;
                $c = $parts[2] ?? null;
                $d = $parts[3] ?? null;

                if ($a !== null && $a !== '') {
                    $codes['grupa'] = $a . '.0.0';
                }
                if ($a !== null && $a !== '' && $b !== null && $b !== '') {
                    $codes['vrsta'] = $a . '.' . $b . '.0';
                }
                if ($a !== null && $a !== '' && $b !== null && $b !== '' && $c !== null && $c !== '') {
                    $codes['pozicija'] = $a . '.' . $b . '.' . $c;
                }
                if ($a !== null && $a !== '' && $b !== null && $b !== '' && $c !== null && $c !== '' && $d !== null && $d !== '') {
                    $codes['podpozicija'] = $a . '.' . $b . '.' . $c . '.' . $d;
                }

                if (!$grupa_id && !empty($codes['grupa'])) {
                    $g = GrupaRadova::whereIn('sifra', $sifraVariants($codes['grupa']))->first();
                    if ($g) $grupa_id = $g->id;
                }
                if (!$vrsta_id && !empty($codes['vrsta'])) {
                    $v = VrstaRadova::with('grupa')->whereIn('sifra', $sifraVariants($codes['vrsta']))->first();
                    if ($v) {
                        $vrsta_id = $v->id;
                        $grupa_id = $grupa_id ?: ($v->grupa->id ?? null);
                    }
                }
                if (!$pozicija_id && !empty($codes['pozicija'])) {
                    $p = PozicijaRadova::with('vrsta.grupa')->whereIn('sifra', $sifraVariants($codes['pozicija']))->first();
                    if ($p) {
                        $pozicija_id = $p->id;
                        $vrsta_id = $vrsta_id ?: ($p->vrsta->id ?? null);
                        $grupa_id = $grupa_id ?: ($p->vrsta->grupa->id ?? null);
                    }
                }
                if (!$podpozicija_id && !empty($codes['podpozicija'])) {
                    $pp = PodpozicijaRadova::with('pozicija.vrsta.grupa')->whereIn('sifra', $sifraVariants($codes['podpozicija']))->first();
                    if ($pp) {
                        $podpozicija_id = $pp->id;
                        $pozicija_id = $pozicija_id ?: ($pp->pozicija->id ?? null);
                        $vrsta_id = $vrsta_id ?: ($pp->pozicija->vrsta->id ?? null);
                        $grupa_id = $grupa_id ?: ($pp->pozicija->vrsta->grupa->id ?? null);
                    }
                }
            }
        }

        if (!$podpozicija_id && !$pozicija_id && !$vrsta_id && !$grupa_id) {
            // If there's no kategori mapping but we created a Plan above, still create dinamika only when 'sifra' exists
            if (!$sifra_present) {
                $this->skipped++;
                $this->skipReasons['missing_kategorije_and_sifra'] = ($this->skipReasons['missing_kategorije_and_sifra'] ?? 0) + 1;
                return null;
            }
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

        $rawPlaniraniPocetak = $getCell($row, ['planirani_pocetak', 'planirani početak', 'pocetak', 'pocetak_ir', 'planirani_start', 'start']);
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
        $rawPlaniraniKraj = $getCell($row, ['planirani_kraj', 'planirani kraj', 'kraj', 'kraj_ir', 'planirani_end', 'finish']);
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

        // Realni početak radova (realni_pocetak / datum_pocetka_radova)
        $rawRealPoc = $getCell($row, ['realni_pocetak', 'realni početak', 'datum_pocetka_radova', 'datum početka radova']);
        if ($rawRealPoc) {
            try {
                $realStartValue = is_numeric($rawRealPoc) ? (int)$rawRealPoc : strtotime($rawRealPoc);
                if ($realStartValue) {
                    $realni_pocetak = is_numeric($rawRealPoc)
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($realStartValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($rawRealPoc)->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $realni_pocetak = null;
            }
        }

        // Realni kraj radova (realni_kraj / datum_kraja_radova)
        $rawRealKraj = $getCell($row, ['realni_kraj', 'realni kraj', 'datum_kraja_radova', 'datum kraja radova']);
        if ($rawRealKraj) {
            try {
                $realFinishValue = is_numeric($rawRealKraj) ? (int)$rawRealKraj : strtotime($rawRealKraj);
                if ($realFinishValue) {
                    $realni_kraj = is_numeric($rawRealKraj)
                        ? Carbon::createFromTimestamp(strtotime('1900-01-01') + ($realFinishValue - 2) * 86400)->format('Y-m-d')
                        : Carbon::parse($rawRealKraj)->format('Y-m-d');
                }
            } catch (\Exception $e) {
                $realni_kraj = null;
            }
        }

        // Normalize price input (US 8,680.00 / EU 8.680,00 → float)
        $price = $row['cena'] ?? null;
        if (is_string($price)) {
            $price = LocalizedNumber::parse($price);
        }

        // Try to read an "izlazna ponuda" price from common header names
        $rawIzlazna = $getCell($row, ['vrednost_izlazna_ponuda', 'izlazna_ponuda', 'vrednost_ponude', 'ponuda', 'izlazna', 'vrednost_izlazne_ponude']);
        $izlaznaPrice = is_string($rawIzlazna) ? LocalizedNumber::parse($rawIzlazna) : $rawIzlazna;

        // NOVO PRAVILO: import dinamike NE kreira niti uparuje PlanUgovaranja automatski.
        // Veza sa već dodeljenim planom se prenosi sa prethodne verzije (copied_from),
        // osim ako je u requestu eksplicitno dat plan_ugovaranja_id.
        $planUgovaranjaId = $this->extra['plan_ugovaranja_id'] ?? null;

        // Only create Dinamika if row has 'sifra' (user requirement)
        if (!$sifra_present) {
            if (!$pocetak_ir && !$kraj_ir) {
                Log::info('Dinamika import: missing planirani dates for row', [
                    'sifra' => $row['sifra'] ?? null,
                    'sifra_ugovaranja' => $row['sifra_ugovaranja'] ?? null,
                    'row_sample' => array_slice($row, 0, 10)
                ]);
            }
            
            $this->skipped++;
            $this->skipReasons['missing_sifra'] = ($this->skipReasons['missing_sifra'] ?? 0) + 1;
            return null;
        }

        $rawPozicijaPredmera = $getCell($row, [
            'pozicija_predmera', 'pozicija predmera', 'br_predmera', 'br predmera', 'poz', 'poz.',
        ]);
        $pozicijaPredmera = null;
        if ($rawPozicijaPredmera !== null && trim((string) $rawPozicijaPredmera) !== '') {
            $pozicijaPredmera = \App\Support\PredmerSifra::normalize(trim((string) $rawPozicijaPredmera));
        }

        $rawKolicina = $getCell($row, ['kolicina', 'količina', 'kol', 'quantity']);
        $kolicina = is_string($rawKolicina)
            ? LocalizedNumber::parse($rawKolicina)
            : ($rawKolicina !== null ? LocalizedNumber::parse($rawKolicina) ?? $rawKolicina : null);

        $jedinica_mere = $getCell($row, ['jedinica_mere', 'jedinica mere', 'jm', 'unit', 'j. mere']);
        $jedinica_mere = $jedinica_mere !== null ? trim((string)$jedinica_mere) : null;

        $lokacijaOpis = $getCell($row, ['lokacija_na_objektu_opis', 'lokacija opis', 'lokacija_opis']);
        $lokacijaSlika = $getCell($row, ['lokacija_na_objektu_slika', 'lokacija slika', 'lokacija_plan_slika', 'lokacija_slike']);
        $lokacijaPinX = $getCell($row, ['lokacija_pin_x', 'pin_x', 'x', 'koordinata_x']);
        $lokacijaPinY = $getCell($row, ['lokacija_pin_y', 'pin_y', 'y', 'koordinata_y']);

        $lokacijaPinX = is_string($lokacijaPinX) ? str_replace(',', '.', trim($lokacijaPinX)) : $lokacijaPinX;
        $lokacijaPinY = is_string($lokacijaPinY) ? str_replace(',', '.', trim($lokacijaPinY)) : $lokacijaPinY;
        $lokacijaPinX = ($lokacijaPinX === '' || $lokacijaPinX === null) ? null : (float) $lokacijaPinX;
        $lokacijaPinY = ($lokacijaPinY === '' || $lokacijaPinY === null) ? null : (float) $lokacijaPinY;

        $opisAktivnosti = $getCell($row, ['opis_aktivnosti', 'opis aktivnosti', 'task name', 'task_name', 'naziv'])
            ?? ($row['opis_aktivnosti'] ?? null);

        // MS Project-style dependency / duration strings — store raw (no graph parsing)
        $normalizeTextCell = static function ($value): ?string {
            if ($value === null) {
                return null;
            }
            $s = trim((string) $value);
            return $s === '' ? null : $s;
        };
        $trajanje = $normalizeTextCell($getCell($row, [
            'trajanje', 'duration', 'trajanje_radova', 'trajanje radova',
        ]));
        $prethodnici = $normalizeTextCell($getCell($row, [
            'prethodnici', 'prethodnik', 'predecessors', 'predecessor',
        ]));
        $naslednici = $normalizeTextCell($getCell($row, [
            'naslednici', 'naslednik', 'successors', 'successor',
        ]));

        $mspId = null;
        $mspFromFile = false;
        if (Schema::hasColumn('dinamika_izvodjenjas', 'msp_id')) {
            $rawMsp = $getCell($row, ['id', 'msp_id', 'task_id', 'task id', 'ms_id', 'redni_broj', 'redni broj']);
            if ($rawMsp !== null && is_numeric(trim((string) $rawMsp))) {
                $candidate = (int) trim((string) $rawMsp);
                if ($candidate > 0 && ! isset($this->usedMspIds[$candidate])) {
                    $mspId = $candidate;
                    $mspFromFile = true;
                }
            }
            if ($mspId === null) {
                $napomeneForMsp = trim((string) ($napomeneNormalized ?? ''));
                if (preg_match('/msp_id\s*:\s*(\d+)/i', $napomeneForMsp, $mm)) {
                    $candidate = (int) $mm[1];
                    if ($candidate > 0 && ! isset($this->usedMspIds[$candidate])) {
                        $mspId = $candidate;
                        $mspFromFile = true;
                    }
                }
            }
            if ($mspId === null) {
                $this->mspSeq++;
                while (isset($this->usedMspIds[$this->mspSeq])) {
                    $this->mspSeq++;
                }
                $mspId = $this->mspSeq;
            }
            $this->usedMspIds[$mspId] = true;
            if ($mspId > $this->mspSeq) {
                $this->mspSeq = $mspId;
            }
        }

        // Copy-tracking (link to previous version item if possible)
        $copiedFromId = null;
        $isChanged = true;
        $prev = null;
        $odobrenaListaPonudaId = null;
        try {
            $prevVer = (int) ($this->extra['previous_verzija_br'] ?? 0);
            $curVer = (int) ($this->extra['verzija_br'] ?? 1);
            $projectId = (int) ($this->extra['project_id'] ?? 0);
            $sifraKey = trim((string) ($sifraNormalized ?? ($row['sifra'] ?? '')));

            if ($projectId > 0 && $curVer > 1 && $prevVer > 0 && Schema::hasColumn('dinamika_izvodjenjas', 'copied_from_id')) {
                if ($mspFromFile && Schema::hasColumn('dinamika_izvodjenjas', 'msp_id') && $mspId) {
                    $prev = DinamikaIzvodjenja::where('project_id', $projectId)
                        ->where('verzija_br', $prevVer)
                        ->where('msp_id', $mspId)
                        ->orderByDesc('id')
                        ->first();
                }
                if (! $prev && $sifraKey !== '') {
                    $prev = DinamikaIzvodjenja::where('project_id', $projectId)
                        ->where('verzija_br', $prevVer)
                        ->where('sifra', $sifraKey)
                        ->whereRaw("TRIM(IFNULL(napomene, '')) = ?", [trim($napomeneNormalized)])
                        ->orderByDesc('id')
                        ->first();
                }
                if (! $prev && $sifraKey !== '') {
                    $q = DinamikaIzvodjenja::where('project_id', $projectId)
                        ->where('verzija_br', $prevVer)
                        ->where('sifra', $sifraKey);
                    if ((clone $q)->count() === 1) {
                        $prev = $q->first();
                    }
                }
                if (! $prev && ! empty($wbsKod) && Schema::hasColumn('dinamika_izvodjenjas', 'wbs_kod')) {
                    $q = DinamikaIzvodjenja::where('project_id', $projectId)
                        ->where('verzija_br', $prevVer)
                        ->where('wbs_kod', $wbsKod);
                    if ((clone $q)->count() === 1) {
                        $prev = $q->first();
                    }
                }

                if ($prev) {
                    $copiedFromId = $prev->id;
                    if (empty($planUgovaranjaId) && ! empty($prev->plan_ugovaranja_id)) {
                        $planUgovaranjaId = $prev->plan_ugovaranja_id;
                    }
                    if (Schema::hasColumn('dinamika_izvodjenjas', 'odobrena_lista_ponuda_id')) {
                        $odobrenaListaPonudaId = $prev->odobrena_lista_ponuda_id;
                    }

                    // Compare key fields to decide "is_changed"
                    $same =
                        (string)($prev->sifra_ugovaranja ?? '') === (string)($sifra_ugovaranja ?? '') &&
                        (string)($prev->wbs_kod ?? '') === (string)($wbsKod ?? '') &&
                        (string)($prev->grupa_radova_id ?? '') === (string)($grupa_id ?? '') &&
                        (string)($prev->vrsta_radova_id ?? '') === (string)($vrsta_id ?? '') &&
                        (string)($prev->pozicija_radova_id ?? '') === (string)($pozicija_id ?? '') &&
                        (string)($prev->podpozicija_radova_id ?? '') === (string)($podpozicija_id ?? '') &&
                        (string)($prev->opis_radova ?? '') === (string)($opisAktivnosti ?? '') &&
                        (string)trim((string)($prev->napomene ?? '')) === (string)trim($napomeneNormalized) &&
                        (string)($prev->pocetak_ir ?? '') === (string)($pocetak_ir ?? '') &&
                        (string)($prev->kraj_ir ?? '') === (string)($kraj_ir ?? '') &&
                        (string)($prev->trajanje ?? '') === (string)($trajanje ?? '') &&
                        (string)($prev->prethodnici ?? '') === (string)($prethodnici ?? '') &&
                        (string)($prev->naslednici ?? '') === (string)($naslednici ?? '') &&
                        (string)($prev->msp_id ?? '') === (string)($mspId ?? '') &&
                        (string)($prev->realni_pocetak ?? '') === (string)($realni_pocetak ?? '') &&
                        (string)($prev->realni_kraj ?? '') === (string)($realni_kraj ?? '') &&
                        (string)($prev->status_aktivnosti ?? '') === (string)($row['status_aktivnosti'] ?? '') &&
                        (string)($prev->jedinica_mere ?? '') === (string)($jedinica_mere ?? '') &&
                        (string)($prev->kolicina ?? '') === (string)($kolicina ?? '') &&
                        (string)($prev->planirana_vrednost_radova ?? '') === (string)($price ?? '');

                    $isChanged = !$same;
                }
            }
        } catch (\Throwable $e) {
            // If anything fails, keep defaults (treat as "new/changed")
        }

        Log::info('Dinamika import: creating Dinamika row', [
            'project_id' => $this->extra['project_id'] ?? null,
            'sifra' => $row['sifra'] ?? null,
            'sifra_ugovaranja' => $sifra_ugovaranja,
            'plan_ugovaranja_id' => $planUgovaranjaId,
            'verzija_br' => $this->extra['verzija_br'] ?? 1,
        ]);

        $napomeneForCreate = $napomeneNormalized !== '' ? $napomeneNormalized : null;
        $dateShiftAttrs = [];
        if ($isChanged && isset($prev) && $prev instanceof DinamikaIzvodjenja) {
            $dateShiftAttrs = app(\App\Services\Dinamika\DinamikaStavkaChangeLogger::class)
                ->applyDateShiftFromPrevious($prev, [
                    'pocetak_ir' => $pocetak_ir,
                    'kraj_ir' => $kraj_ir,
                    'realni_pocetak' => $realni_pocetak,
                    'realni_kraj' => $realni_kraj,
                ], $napomeneForCreate);
            if (array_key_exists('napomene', $dateShiftAttrs)) {
                $napomeneForCreate = $dateShiftAttrs['napomene'];
            }
        }

        $m = DinamikaIzvodjenja::create(array_merge([
            'project_id' => $this->extra['project_id'] ?? null,
            'tender_id' => $this->extra['tender_id'] ?? null,
            'user_id' => $this->extra['user_id'] ?? null,
            'updated_by' => $this->extra['user_id'] ?? null,
            'plan_ugovaranja_id' => $planUgovaranjaId,
            ...(Schema::hasColumn('dinamika_izvodjenjas', 'odobrena_lista_ponuda_id')
                ? ['odobrena_lista_ponuda_id' => $odobrenaListaPonudaId]
                : []),
            'sifra' => $sifraNormalized ?? ($row['sifra'] ?? null),
            ...(Schema::hasColumn('dinamika_izvodjenjas', 'msp_id') ? ['msp_id' => $mspId] : []),
            'sifra_ugovaranja' => $sifra_ugovaranja,
            ...(Schema::hasColumn('dinamika_izvodjenjas', 'wbs_kod') ? ['wbs_kod' => $wbsKod] : []),
            ...(Schema::hasColumn('dinamika_izvodjenjas', 'pozicija_predmera')
                ? ['pozicija_predmera' => $pozicijaPredmera]
                : []),
            'grupa_radova_id' => $grupa_id,
            'vrsta_radova_id' => $vrsta_id,
            'pozicija_radova_id' => $pozicija_id,
            'podpozicija_radova_id' => $podpozicija_id,
            'opis_radova' => $opisAktivnosti,
            'kolicina' => $kolicina,
            'jedinica_mere' => $jedinica_mere,
            'pocetak_ir' => $pocetak_ir,  // Planirani početak
            'kraj_ir' => $kraj_ir,  // Planirani kraj
            ...(Schema::hasColumn('dinamika_izvodjenjas', 'trajanje') ? ['trajanje' => $trajanje] : []),
            ...(Schema::hasColumn('dinamika_izvodjenjas', 'prethodnici') ? ['prethodnici' => $prethodnici] : []),
            ...(Schema::hasColumn('dinamika_izvodjenjas', 'naslednici') ? ['naslednici' => $naslednici] : []),
            'potpisivanje_ugovora' => $potpisivanje_ugovora,  // Datum potpisivanja ugovora
            'realni_pocetak' => $realni_pocetak,  // Datum početka radova
            'realni_kraj' => $realni_kraj,  // Datum kraja radova
            'napomene' => $napomeneForCreate,
            'lokacija_na_objektu_opis' => $lokacijaOpis ? trim((string) $lokacijaOpis) : null,
            'lokacija_na_objektu_slika' => $lokacijaSlika ? trim((string) $lokacijaSlika) : null,
            'lokacija_pin_x' => $lokacijaPinX,
            'lokacija_pin_y' => $lokacijaPinY,
            'planirana_vrednost_radova' => $price,
            'vrednost_radova_izlazna_ponuda' => $izlaznaPrice ?? null,
            'verzija_br' => $this->extra['verzija_br'] ?? 1,
            'tip_verzije' => 'import',
            'copied_from_id' => Schema::hasColumn('dinamika_izvodjenjas', 'copied_from_id') ? $copiedFromId : null,
            'is_changed' => Schema::hasColumn('dinamika_izvodjenjas', 'is_changed') ? (bool) $isChanged : null,
            'import_file_name' => $this->extra['import_file_name'] ?? null,
            'import_file_google_id' => $this->extra['import_file_google_id'] ?? null,
            'import_date' => $this->extra['import_date'] ?? null,
        ], (
            Schema::hasColumn('dinamika_izvodjenjas', 'pomereno_pocetak_ir')
                ? array_intersect_key($dateShiftAttrs, array_flip([
                    'pomereno_pocetak_ir',
                    'pomereno_kraj_ir',
                    'pomereno_realni_pocetak',
                    'pomereno_realni_kraj',
                ]))
                : []
        )));
        $this->imported++;

        if ($m instanceof \App\Models\DinamikaIzvodjenja) {
            $this->copyPlanLinksFromPrevious($prev, $m);
            app(\App\Services\Dinamika\DinamikaStavkaChangeLogger::class)->logCreated(
                $m,
                'imported',
                $this->extra['user_id'] ?? null
            );
        }

        return $m;
    }

    private function copyPlanLinksFromPrevious(?DinamikaIzvodjenja $previous, DinamikaIzvodjenja $created): void
    {
        if (! $previous || ! Schema::hasTable('dinamika_plan_links')) {
            return;
        }

        $links = DinamikaPlanLink::query()
            ->where('dinamika_id', $previous->id)
            ->get();
        if ($links->isEmpty()) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($links as $link) {
            $rows[] = [
                'project_id' => $link->project_id,
                'dinamika_id' => $created->id,
                'plan_id' => $link->plan_id,
                'tip_angazovanja' => $link->tip_angazovanja,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DinamikaPlanLink::insert($rows);
    }
}
