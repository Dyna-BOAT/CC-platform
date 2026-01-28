<?php

namespace App\Imports;

use App\Models\PlanNabavka;
use App\Models\Project;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class PlanNabavkaImport implements ToModel, WithHeadingRow, WithBatchInserts, WithChunkReading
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
        if (!$grupa && !$pozicija && !$jedinica && !$kolicina && !$status && !$napomena) {
            return null;
        }

        return new PlanNabavka([
            'project_id' => $this->projectId,
            'tender_id' => $this->tenderId,
            'grupa_radova' => $grupa,
            'pozicija' => $pozicija,
            'jedinica_mere' => $jedinica,
            'kolicina' => $kolicina ?? 0,
            'datum_isporuke' => $datumIsporuke,
            'datum_ugovaranja' => $datumUgovaranja,
            'status' => $status ?: 'Planirano',
            'napomena' => $napomena,
        ]);
    }

    public function batchSize(): int
    {
        return 500;
    }

    public function chunkSize(): int
    {
        return 500;
    }
}
