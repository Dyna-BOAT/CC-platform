<?php

namespace App\Imports;

use App\Models\PlanNabavka;
use App\Models\Project;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\SkipsErrors;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class PlanNabavkaImport implements ToModel, WithHeadingRow, SkipsOnError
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
            die(dd($e->getMessage()));
            return null;
        }
    }

    public function model(array $row)
    {
        // dd($row);
        $grupa = $this->getVal($row, ['grupa_radova']);
        $pozicija = $this->getVal($row, ['pozicija']);
        $jedinica = $this->getVal($row, ['jedinica_mere']);
        $kolicina = $this->getVal($row, ['kolicina']);
        $datumIsporuke = $this->getVal($row, ['datum_isporuke']);
        $datumUgovaranja = $this->getVal($row, ['datum_ugovaranja']);
        $status = $this->getVal($row, ['status']);
        $napomena = $this->getVal($row, ['napomena']);

        // Preskoči potpuno prazne redove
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

                $plan = PlanNabavka::updateOrCreate(
            [
                'project_id' => $this->projectId,
                'pozicija' => $pozicija,
            ],
            [
                'tender_id' => $this->tenderId ?? null,
                'grupa_radova' => $grupa,
                'jedinica_mere' => $jedinica,
                'kolicina' => $kolicina,
                'datum_isporuke' => $this->parseDate($datumIsporuke),
                'datum_ugovaranja' => $this->parseDate($datumUgovaranja),
                'status' => $status ?: 'Planirano',
                'napomena' => $napomena,
            ]
        );

        return $plan;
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
