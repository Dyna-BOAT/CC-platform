<?php
namespace App\Imports;

use App\Models\PlanNabavka;
use App\Models\Project;
use Illuminate\Support\Arr;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Carbon\Carbon;

class PlanNabavkaImport implements ToModel, WithHeadingRow, WithBatchInserts, WithChunkReading
{
    protected $projectId;
    protected $tenderId;

    public function __construct($projectId)
    {
        $this->projectId = $projectId;
        $project = Project::find($projectId);
        $this->tenderId = $project ? $project->tender_id : null;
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
                return Carbon::instance(\PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($val))->toDateString();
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
        $datumIsporuke = $this->getVal($row, ['datum_isporuke', 'datum isporuke', 'Datum isporuke']);
        $datumUgovaranja = $this->getVal($row, ['datum_ugovaranja', 'datum ugovaranja', 'Datum ugovaranja']);
        $status = $this->getVal($row, ['status', 'Status']);
        $napomena = $this->getVal($row, ['napomena', 'opis', 'Napomena']);
        // If the row is empty (no template columns filled), skip it
        $hasData = false;
        foreach ([$grupa, $pozicija, $jedinica, $kolicina, $datumIsporuke, $datumUgovaranja, $status, $napomena] as $v) {
            if ($v !== null && $v !== '') { $hasData = true; break; }
        }

        if (! $hasData) {
            return null; // skip empty rows
        }

        // sensible defaults
        $status = $status ?: 'Planirano';

        return new PlanNabavka([
            'project_id' => $this->projectId,
            'tender_id' => $this->tenderId,
            'grupa_radova' => $grupa,
            'pozicija_predmera' => $pozicija !== null ? (int) $pozicija : null,
            'jedinica_mere' => $jedinica,
            'proverene_kolicine' => $kolicina !== null ? $kolicina : 0,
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
