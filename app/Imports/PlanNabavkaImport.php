<?php

namespace App\Imports;

use App\Models\PlanNabavka;
use App\Models\Project;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\SkipsErrors;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

class PlanNabavkaImport implements ToModel, WithHeadingRow, SkipsOnError
{
    use SkipsErrors;

    protected int $projectId;
    protected ?int $tenderId;

    public function __construct(int $projectId)
    {
        $this->projectId = $projectId;
        $this->tenderId = Project::find($projectId)?->tender_id ?? null;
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

    protected function parseDate($val): ?string
    {
        if (! $val) return null;
        try {
            if (is_numeric($val)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject($val))->toDateString();
            }
            return Carbon::parse($val)->toDateString();
        } catch (Throwable $e) {
            Log::warning('PlanNabavkaImport parseDate failed: ' . $e->getMessage());
            return null;
        }
    }

    public function model(array $row)
    {
        // Accept common heading variants (WithHeadingRow will not always normalize user files)
        $grupa = $this->getVal($row, ['grupa_radova', 'grupa radova', 'grupa']);
        $pozicija = $this->getVal($row, ['pozicija', 'pozicija_predmera', 'pozicija predmera']);
        $jedinica = $this->getVal($row, ['jedinica_mere', 'jedinica mere', 'jedinica']);
        $kolicina = $this->getVal($row, ['kolicina', 'količina', 'proverene_kolicine']);
        $datumDospeca = $this->getVal($row, ['datum_dospeca', 'datum isporuke', 'datum isporuke']);
        $datumIzrade = $this->getVal($row, ['datum_izrade', 'datum ugovaranja', 'datum_ugovaranja']);
        $status = $this->getVal($row, ['status']);
        $napomena = $this->getVal($row, ['opis_materijala', 'napomena', 'opis']);

        // Skip completely empty rows
        if (! $grupa && ! $pozicija && ! $jedinica && ! $kolicina && ! $datumDospeca && ! $datumIzrade && ! $status && ! $napomena) {
            return null;
        }

        $status = $status ?: 'Planirano';

        $data = [
            'project_id' => $this->projectId,
            'tender_id' => $this->tenderId,
            'grupa_radova' => $grupa,
            'pozicija' => $pozicija !== null ? (int) $pozicija : null,
            'naziv_materijala' => null,
            'opis_materijala' => $napomena,
            'jedinica_mere' => $jedinica,
            'kolicina' => $kolicina !== null ? $kolicina : 0,
            'poslovni_partner_id' => null,
            'proizvodjac' => null,
            'poreklo' => null,
            'poruceno' => 0,
            'planirano' => 0,
            'status' => $status,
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
            'datum_isporuke' => $this->parseDate($datumDospeca),
            'ostalo_za_uplatu' => 0,
        ];

        // Use project + pozicija_predmera as primary matching key when available
        $key = ['project_id' => $this->projectId];
        if (! is_null($data['pozicija_predmera'])) {
            $key['pozicija_predmera'] = $data['pozicija_predmera'];
        } elseif (! empty($data['opis_materijala'])) {
            // fallback: try to match by material name + group
            $key['opis_materijala'] = $data['opis_materijala'];
            $key['grupa_radova'] = $data['grupa_radova'];
        }

        return PlanNabavka::updateOrCreate($key, $data);
    }

    public function onError(Throwable $e)
    {
        Log::error('PlanNabavkaImport error: ' . $e->getMessage());
    }
}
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

            // sensible defaults
            $status = $status ?: 'Planirano';

            $data = [
                'project_id' => $this->projectId,
                'tender_id' => $this->tenderId,
                'grupa_radova' => $grupa,
                'pozicija' => $pozicija !== null ? (int) $pozicija : null,
                'naziv_materijala' => null,
                'opis_materijala' => $napomena,
                'jedinica_mere' => $jedinica,
                'kolicine' => $kolicina !== null ? $kolicina : 0,
                'poslovni_partner_id' => null,
                'proizvodjac' => null,
                'poreklo' => null,
                'poruceno' => 0,
                'planirano' => 0,
                'status' => $status,
                'aktuelno' => 1,
                'datum_izrade' => $this->parseDate($datumUgovaranja),
                'paritet' => null,
                'prevoz_robe' => null,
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
