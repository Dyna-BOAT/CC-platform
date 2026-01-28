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

    /**
     * Sigurno uzimanje vrednosti iz reda (snake_case headers)
     */
    protected function getVal(array $row, array $keys)
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '') {
                return $row[$key];
            }
        }
        return null;
    }

    /**
     * Parsiranje Excel / string datuma
     */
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
            return null;
        }
    }

    /**
     * Glavni import
     */
    public function model(array $row)
    {
        // Log za debug (možeš obrisati kasnije)
        // \Log::info('PLAN NABAVKA IMPORT ROW', $row);

        $grupa = $this->getVal($row, ['grupa_radova']);
        $pozicija = $this->getVal($row, ['pozicija', 'pozicija_predmera']);
        $jedinica = $this->getVal($row, ['jedinica_mere']);
        $kolicina = $this->getVal($row, ['kolicina', 'proverene_kolicine']);
        $datumIsporuke = $this->getVal($row, ['datum_isporuke']);
        $datumUgovaranja = $this->getVal($row, ['datum_ugovaranja']);
        $status = $this->getVal($row, ['status']);
        $napomena = $this->getVal($row, ['napomena', 'opis']);

        // Preskoči potpuno prazne redove
        if (
            ! $grupa &&
            ! $pozicija &&
            ! $jedinica &&
            ! $kolicina &&
            ! $datumIsporuke &&
            ! $datumUgovaranja &&
            ! $status &&
            ! $napomena
        ) {
            return null;
        }

        return new PlanNabavka([
            'project_id' => $this->projectId,
            'tender_id' => $this->tenderId,

            'grupa_radova' => $grupa,
            'pozicija' => $pozicija !== null ? (int) $pozicija : null,
            'jedinica_mere' => $jedinica,
            'kolicina' => $kolicina !== null ? (float) $kolicina : 0,

            'datum_isporuke' => $this->parseDate($datumIsporuke),
            'datum_ugovaranja' => $this->parseDate($datumUgovaranja),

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
