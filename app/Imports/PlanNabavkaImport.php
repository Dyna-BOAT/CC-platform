<?php
namespace App\Imports;

use App\Models\PlanNabavka;
use Illuminate\Support\Arr;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Carbon\Carbon;

class PlanNabavkaImport implements ToModel, WithHeadingRow, WithBatchInserts, WithChunkReading
{
    protected $projectId;

    public function __construct($projectId)
    {
        $this->projectId = $projectId;
    }

    protected function getVal(array $row, array $keys)
    {
        foreach ($keys as $k) {
            if (isset($row[$k]) && $row[$k] !== null && $row[$k] !== '') {
                return $row[$k];
            }
        }
        return null;
    }

    protected function parseDate($val)
    {
        if (!$val) return null;
        try {
            if (is_numeric($val)) {
                // Excel serialized date
                return Carbon::instance(\\PhpOffice\\PhpSpreadsheet\\Shared\\Date::excelToDateTimeObject($val))->toDateString();
            }
            return Carbon::parse($val)->toDateString();
        } catch (\Exception $e) {
            return null;
        }
    }

    public function model(array $row)
    {
        // possible header keys (heading row formatter converts to snake_case)
        $grupa = $this->getVal($row, ['grupa_radova', 'grupa radova', 'grupa']);
        $pozicija = $this->getVal($row, ['pozicija', 'pozicija_predmera', 'pozicija predmera']);
        $jedinica = $this->getVal($row, ['jedinica_mere', 'jedinica mere', 'jedinica']);
        $kolicina = $this->getVal($row, ['kolicina', 'količina', 'proverene_kolicine']);
        $datumIsporuke = $this->getVal($row, ['datum_isporuke', 'datum isporuke']);
        $datumUgovaranja = $this->getVal($row, ['datum_ugovaranja', 'datum ugovaranja']);
        $status = $this->getVal($row, ['status']);
        $napomena = $this->getVal($row, ['napomena', 'opis']);

        return new PlanNabavka([
            'projekat_id' => $this->projectId,
            'grupa_radova' => $grupa,
            'pozicija_predmera' => $pozicija,
            'jedinica_mere' => $jedinica,
            'proverene_kolicine' => $kolicina ?? 0,
            'datum_dospeca' => $this->parseDate($datumIsporuke),
            'datum_izrade' => $this->parseDate($datumUgovaranja),
            'status' => $status,
            'opis_materijala' => $napomena,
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
