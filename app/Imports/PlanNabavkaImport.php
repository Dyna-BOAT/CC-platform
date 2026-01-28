<?php

namespace App\Imports;

use App\Models\PlanNabavka;
use App\Models\Project;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\SkipsErrors;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

class PlanNabavkaImport implements ToModel, WithHeadingRow, \Maatwebsite\Excel\Concerns\SkipsOnError
{
    use SkipsErrors;

    protected int $projectId;
    protected ?int $tenderId;

    public function __construct(int $projectId)
    {
        $this->projectId = $projectId;
        $this->tenderId = Project::find($projectId)?->tender_id;
    }

    protected function getVal(array $row, array $keys)
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && $row[$key] !== null && $row[$key] !== '') {
                return $row[$key];
            }
        }
        return null;
    }

    protected function parseDate($value): ?string
    {
        if (! $value) {
            return null;
        }
        try {
            if (is_numeric($value)) {
                return Carbon::instance(
                    ExcelDate::excelToDateTimeObject($value)
                )->toDateString();
            }
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable $e) {
            Log::error('PlanNabavkaImport parseDate error: ' . $e->getMessage());
            return null;
        }
    }

    public function model(array $row)
    {
        // dd($row);
        $grupa = $this->getVal($row, ['grupa_radova']);
        $pozicija = $this->getVal($row, ['pozicija']);
        $jedinica = $this->getVal($row, ['jedinica_mere']);
            $pozicija = $this->getVal($row, ['pozicija', 'pozicija_predmera', 'pozicija predmera']);
            $jedinica = $this->getVal($row, ['jedinica_mere', 'jedinica mere', 'jedinica']);
            $kolicina = $this->getVal($row, ['kolicina', 'količina', 'proverene_kolicine']);
            $datumIsporuke = $this->getVal($row, ['datum_dospeca', 'datum isporuke', 'datum_dospeca']);
            $datumUgovaranja = $this->getVal($row, ['datum_izrade', 'datum ugovaranja', 'datum_izrade']);
            $status = $this->getVal($row, ['status']);
            $napomena = $this->getVal($row, ['opis_materijala', 'napomena', 'opis']);
        if (
            !$grupa &&
            !$pozicija &&
            !$jedinica &&
            !$kolicina &&
            !$datumIsporuke &&
            !$datumUgovaranja &&
            !$status &&
            !$napomena
        ) {
            return null;
        }

            // sensible defaults
            $status = $status ?: 'Planirano';

            $data = [
                'project_id' => $this->projectId,
                'tender_id' => $this->tenderId,
                'grupa_radova' => $grupa,
                'pozicija' => $pozicija !== null ? (int) $pozicija : null,
                    'pozicija_predmera' => $pozicija !== null ? (int) $pozicija : null,
                'opis_materijala' => $napomena,
                'jedinica_mere' => $jedinica,
                'kolicine' => $kolicina !== null ? $kolicina : 0,
                    'proverene_kolicine' => $kolicina !== null ? $kolicina : 0,
                'proizvodjac' => null,
                'poreklo' => null,
                'poruceno' => 0,
                'planirano' => 0,
                'status' => $status,
                'aktuelno' => 1,
                'datum_izrade' => $this->parseDate($datumUgovaranja),
                    'datum_izrade' => $this->parseDate($datumUgovaranja),
                    'datum_dospeca' => $this->parseDate($datumIsporuke),
                'isporuka_gradiliste' => null,
                'jedinica_cena' => 0,
                'bez_pdv' => false,
                'valuta' => null,
                'uslovi_placanja' => null,
                'placeno' => 0,
                'datum_isporuke' => $this->parseDate($datumIsporuke),
                'ostalo_za_uplatu' => 0,
            ];

            // choose unique key: prefer project_id + pozicija_predmera, fallback to project + naziv_materijala + grupa
            $key = ['project_id' => $this->projectId];
            if (!is_null($data['pozicija'])) {
                $key['pozicija_predmera'] = $data['pozicija'];
            } elseif ($data['naziv_materijala']) {
                $key['naziv_materijala'] = $data['naziv_materijala'];
                $key['grupa_radova'] = $data['grupa_radova'];
            }

        $model = PlanNabavka::updateOrCreate($key, $data);
        return $model;
    }
    public function onError(Throwable $e)
    {
        Log::error('Import error: ' . $e->getMessage());
        dd('Import error: ' . $e->getMessage());
    }

    // public function batchSize(): int
    // {
    //     return 500;
    // }

    // public function chunkSize(): int
    // {
    //     return 500;
    // }
}
