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

    public function __construct(int $projectId)
    {
        $this->projectId = $projectId;
        $this->tenderId = Project::find($projectId)?->tender_id;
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
        if (!$value) return null;

        // uklanja sve razmake, zamena zareza i tačke
        $clean = str_replace(['.', ','], ['', '.'], $value);

        return (float) $clean;
    }

    public function model(array $row)
    {
        // die(dd($row));
        Log::debug('PlanNabavkaImport processing row', $row);
        // Dohvatanje vrednosti iz redova Excel-a
        $grupa = $this->getVal($row, ['grupa_radova']);
        $pozicija = $this->getVal($row, ['pozicija']);
        $jedinica = $this->getVal($row, ['jedinica_mere']);
        $kolicina = $this->parseNumber($this->getVal($row, ['kolicina', 'proverene_kolicine']));
        $datumIsporuke = $this->parseDate($this->getVal($row, ['datum_isporuke']));
        $datumUgovaranja = $this->parseDate($this->getVal($row, ['datum_ugovaranja']));
        $status = $this->getVal($row, ['status']);
        $napomena = $this->getVal($row, ['napomena', 'opis']);

        // Preskoči potpuno prazne redove (bar jedan ključ mora biti popunjen)
        // if (!$grupa && !$pozicija && !$jedinica && !$kolicina && !$status && !$napomena) {
        //     return null;
        // }

        $data = [
            'project_id' => 9,
            'tender_id' => $this->tenderId,
            'grupa_radova' => $grupa,
            'pozicija_predmera' => $pozicija !== null ? (int) $pozicija : null,
            'pozicija' => $pozicija !== null ? (int) $pozicija : null,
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

        if (empty($data)) {
            Log::debug('PlanNabavkaImport skipped empty data after schema filter', ['key' => $key, 'row' => $row]);
            return null;
        }

        try {
            //code...
            $model = PlanNabavka::create($data);
            Log::info('PlanNabavkaImport upserted', ['id' => $model->id, 'key' => $key]);
            return $model;
        } catch (\Throwable $th) {
            dd($th->getMessage());
            Log::error('PlanNabavkaImport failed to upsert', ['error' => $th->getMessage(), 'key' => $key, 'row' => $row]);
        }
    }

}
