<?php

namespace App\Imports;

use App\Models\PlanNabavka;
use App\Models\Project;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Illuminate\Support\Facades\Log;

class PlanNabavkaImport implements ToModel, WithHeadingRow
{
    protected int $projectId;
    protected ?int $tenderId;
    protected array $extra;

    public function __construct(int $projectId, array $extra = [])
    {
        $this->projectId = $projectId;
        $this->tenderId = Project::find($projectId)?->tender_id;
        $this->extra = $extra;
    }

    // Označavamo koji red je header
    public function headingRow(): int
    {
        return 1;
    }

    // Dohvata vrednost iz više mogućih ključeva
    protected function getVal(array $row, array $keys)
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '') {
                return $row[$key];
            }
        }
        return null;
    }

    // Konverzija datuma i Excel serial
    protected function parseDate($value): ?string
    {
        if (!$value) return null;

        try {
            if (is_numeric($value)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject($value))->toDateString();
            }
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }

    // Konverzija broja sa zarezom u float
    protected function parseNumber($value): ?float
    {
        if ($value === null || $value === '') return null;

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $s = trim((string) $value);
        $s = str_replace(["\xc2\xa0", ' '], '', $s); // remove NBSP and spaces

        $hasComma = strpos($s, ',') !== false;
        $hasDot = strpos($s, '.') !== false;

        if ($hasComma && $hasDot) {
            // decide by last separator position
            $lastComma = strrpos($s, ',');
            $lastDot = strrpos($s, '.');

            if ($lastDot > $lastComma) {
                // dot is decimal -> remove commas (thousands)
                $s = str_replace(',', '', $s);
            } else {
                // comma is decimal -> remove dots (thousands) and replace comma with dot
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            }
        } elseif ($hasComma || $hasDot) {
            $sep = $hasComma ? ',' : '.';
            $count = substr_count($s, $sep);

            if ($count > 1) {
                // multiple occurrences -> thousands separators, remove all
                $s = str_replace($sep, '', $s);
            } else {
                // single occurrence -> inspect part after last sep
                $lastPos = strrpos($s, $sep);
                $after = substr($s, $lastPos + 1);
                $afterLen = strlen($after);

                if ($afterLen === 2) {
                    // very likely decimal (e.g. 594.70 or 594,70)
                    if ($sep === ',') $s = str_replace(',', '.', $s);
                } elseif ($afterLen === 3) {
                    // ambiguous: treat as thousands if digits before are more than 3
                    $before = substr($s, 0, $lastPos);
                    $digitsBefore = preg_replace('/\D/', '', $before);
                    if (strlen($digitsBefore) > 3) {
                        $s = str_replace($sep, '', $s);
                    } else {
                        if ($sep === ',') $s = str_replace(',', '.', $s);
                    }
                } else {
                    // other lengths: if shorter than 3 -> decimal, else thousands
                    if ($afterLen < 3) {
                        if ($sep === ',') $s = str_replace(',', '.', $s);
                    } else {
                        $s = str_replace($sep, '', $s);
                    }
                }
            }
        }

        // keep only digits, dot and minus
        $s = preg_replace('/[^0-9\.\-]/', '', $s);

        if ($s === '' || $s === '.' || $s === '-') return null;
        if (!is_numeric($s)) return null;

        return (float) $s;
    }

    public function model(array $row)
    {
        // die(dd($row));
        Log::debug('PlanNabavkaImport processing row', $row);

        // Dohvatanje vrednosti — podržava i NOVE (br_predmera, pozicija_materijal)
        // i STARE (pozicija_predmera, pozicija) nazive kolona zbog kompatibilnosti.
        $brPredmera = $this->getVal($row, ['br_predmera', 'pozicija_predmera', 'br_pred', 'broj_predmera']);
        $grupa = $this->getVal($row, ['grupa_radova', 'grupa']);
        $pozicija = $this->getVal($row, ['pozicija_materijal', 'pozicija', 'naziv_materijala', 'materijal']);
        $jedinica = $this->getVal($row, ['jedinica_mere', 'jm', 'j_m']);
        $kolicina = $this->parseNumber($this->getVal($row, ['kolicina', 'proverene_kolicine', 'kol']));
        $datumIsporuke = $this->parseDate($this->getVal($row, ['datum_isporuke']));
        $datumUgovaranja = $this->parseDate($this->getVal($row, ['datum_ugovaranja']));
        $status = $this->getVal($row, ['status']);
        $napomena = $this->getVal($row, ['napomena', 'opis', 'napomene']);

        // Preskoči potpuno prazne redove (bar jedan ključ mora biti popunjen)
        // if (!$grupa && !$pozicija && !$jedinica && !$kolicina && !$status && !$napomena) {
        //     return null;
        // }

        $verzijaBr = (int) ($this->extra['verzija_br'] ?? 1);
        $prevVer = (int) ($this->extra['previous_verzija_br'] ?? 0);

        // `pozicija` je NOT NULL u bazi; fallback redosled: pozicija → br_predmera → ''
        $pozicijaForDb = (string) ($pozicija ?? $brPredmera ?? '');

        // `pozicija_predmera` je integer u bazi — pretvori u broj ako je moguće
        $brPredmeraForDb = null;
        if ($brPredmera !== null && $brPredmera !== '') {
            $digits = preg_replace('/\D/', '', (string) $brPredmera);
            $brPredmeraForDb = $digits !== '' ? (int) $digits : null;
        }

        $data = [
            'project_id' => $this->projectId,
            'tender_id' => $this->tenderId,
            'verzija_br' => $verzijaBr,
            'status_verzije' => 'draft',
            'tip_verzije' => 'import',
            'import_file_name' => $this->extra['import_file_name'] ?? null,
            'import_file_google_id' => $this->extra['import_file_google_id'] ?? null,
            'import_date' => $this->extra['import_date'] ?? now(),
            'grupa_radova' => $grupa,
            'pozicija_predmera' => $brPredmeraForDb,
            'pozicija' => $pozicijaForDb,
            'naziv_materijala' => null,
            'opis_materijala' => $napomena,
            'napomena' => $napomena,
            'jedinica_mere' => $jedinica,
            'proverene_kolicine' => $kolicina !== null ? $kolicina : 0,
            'kolicina' => $kolicina !== null ? $kolicina : 0,
            'poslovni_partner_id' => null,
            'proizvodjac' => null,
            'poreklo' => null,
            'poruceno' => 0,
            'planirano' => 0,
            'status' => $status ?: 'Planirano',
            'aktuelno' => 1,
            'datum_izrade' => null,
            'datum_ugovaranja' => $this->parseDate($datumUgovaranja),
            'paritet' => null,
            'prevoz_robe' => null,
            'isporuka_gradiliste' => null,
            'jedinica_cena' => 0,
            'bez_pdv' => false,
            'valuta' => null,
            'uslovi_placanja' => null,
            'placeno' => 0,
            'datum_dospeca' => null,
            'datum_isporuke' => $this->parseDate($datumIsporuke),
            'ostalo_za_uplatu' => 0,
        ];

        // Copy-tracking: try to link to previous version row by key (pozicija_predmera or pozicija)
        $copiedFromId = null;
        $isChanged = true;
        if ($prevVer > 0 && $verzijaBr > 1) {
            $keyPoz = $data['pozicija_predmera'] ?? $data['pozicija'] ?? null;
            if (!empty($keyPoz)) {
                $prevQ = PlanNabavka::where('project_id', $this->projectId)
                    ->where('verzija_br', $prevVer);
                if (!empty($data['pozicija_predmera'])) {
                    $prevQ->where('pozicija_predmera', $data['pozicija_predmera']);
                } else {
                    $prevQ->where('pozicija', $data['pozicija']);
                }
                $prev = $prevQ->orderByDesc('id')->first();
                if ($prev) {
                    $copiedFromId = $prev->id;
                    $same =
                        (string)($prev->grupa_radova ?? '') === (string)($data['grupa_radova'] ?? '') &&
                        (string)($prev->jedinica_mere ?? '') === (string)($data['jedinica_mere'] ?? '') &&
                        (string)($prev->proverene_kolicine ?? '') === (string)($data['proverene_kolicine'] ?? '') &&
                        (string)($prev->datum_isporuke ?? '') === (string)($data['datum_isporuke'] ?? '') &&
                        (string)($prev->datum_ugovaranja ?? '') === (string)($data['datum_ugovaranja'] ?? '') &&
                        (string)($prev->status ?? '') === (string)($data['status'] ?? '') &&
                        (string)($prev->napomena ?? '') === (string)($data['napomena'] ?? '');
                    $isChanged = !$same;
                }
            }
        }
        $data['copied_from_id'] = $copiedFromId;
        $data['is_changed'] = (bool) $isChanged;
        // die(dd($data));
        // $data = [];
        // foreach ($possible as $col => $val) {
        //     if (Schema::hasColumn('plan_nabavkas', $col)) {
        //         $data[$col] = $val;
        //     }
        // }

        // build key
        // $key = ['project_id' => $this->projectId];
        // if (isset($data['pozicija_predmera']) && $data['pozicija_predmera'] !== null) {
        //     $key['pozicija_predmera'] = $data['pozicija_predmera'];
        // } elseif (isset($data['pozicija']) && $data['pozicija'] !== null) {
        //     $key['pozicija'] = $data['pozicija'];
        // } elseif (isset($data['opis_materijala']) && $data['opis_materijala']) {
        //     $key['opis_materijala'] = $data['opis_materijala'];
        //     if (isset($data['grupa_radova'])) $key['grupa_radova'] = $data['grupa_radova'];
        // }

        // Preskoči potpuno prazne redove (bez svih ključnih polja)
        if (
            empty($grupa) && empty($pozicija) && empty($brPredmera) &&
            empty($jedinica) && $kolicina === null && empty($napomena)
        ) {
            Log::debug('PlanNabavkaImport skipped empty row', ['row' => $row]);
            return null;
        }

        try {
            $model = PlanNabavka::create($data);
            Log::info('PlanNabavkaImport upserted', ['id' => $model->id]);
            return $model;
        } catch (\Throwable $th) {
            Log::error('PlanNabavkaImport failed to upsert', ['error' => $th->getMessage(), 'row' => $row]);
            throw $th;
        }
    }
}
