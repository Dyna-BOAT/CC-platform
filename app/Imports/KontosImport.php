<?php

namespace App\Imports;

use App\Models\Konto;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\SkipsOnError;
use Maatwebsite\Excel\Concerns\SkipsErrors;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

class KontosImport implements ToModel, WithHeadingRow, SkipsOnError
{
    use SkipsErrors;

    /**
     * Obradi svaki red iz fajla
     */
    public function model(array $row)
    {
        // Debug: vidi sve podatke koji dolaze iz fajla
        Log::info('Import row: ', $row);
        // dd($row); // Ovo će zaustaviti proces i prikazati prvi red

        // Ako su datumi u Excel formatu, pokušaj konverziju
        $datum_naloga = !empty($row['datum_naloga']) ? $this->excelDateToCarbon($row['datum_naloga']) : null;
        $datum_promene = !empty($row['datum_promene']) ? $this->excelDateToCarbon($row['datum_promene']) : null;
        $rok_placanja = !empty($row['rok_placanja']) ? $this->excelDateToCarbon($row['rok_placanja']) : null;
        $datum_nastanka_dpo = !empty($row['datum_nastanka_dpo']) ? $this->excelDateToCarbon($row['datum_nastanka_dpo']) : null;
        $duguje = !empty($row['duguje']) ? $this->excelToDecimal($row['duguje']) : 0;
        $potrazuje = !empty($row['potrazuje']) ? $this->excelToDecimal($row['potrazuje']) : 0;
        $saldo = !empty($row['saldo']) ? $this->excelToDecimal($row['saldo']) : 0;

        // Kreiraj model
        return new Konto([
            'broj_konta' => $row['broj_konta'] ?? null,
            'naziv_konta' => $row['naziv_konta'] ?? null,
            'nalog' => $row['nalog'] ?? null,
            'skraceni_naziv' => $row['skraceni_naziv'] ?? null,
            'dokument' => $row['dokument'] ?? null,
            'datum_naloga' => $datum_naloga,
            'datum_promene' => $datum_promene,
            'rok_placanja' => $rok_placanja,
            'datum_nastanka_dpo' => $datum_nastanka_dpo,
            'opis' => $row['opis'] ?? null,
            'poslovni_partner' => $row['poslovni_partner'] ?? null,
            'org_jedinice' => $row['org_jedinice'] ?? null,
            'projekat' => $row['projekat'] ?? null,
            'duguje' => $duguje,
            'potrazuje' => $potrazuje,
            'saldo' => $saldo,
        ]);
    }

    /**
     * Omogući preskakanje grešaka i logovanje
     */
    public function onError(Throwable $e)
    {
        Log::error('Import error: ' . $e->getMessage());
        dd('Import error: ' . $e->getMessage());
    }

    /**
     * Pretvori Excel datum u Carbon
     */
    private function excelDateToCarbon($value)
    {
        if (!$value) return null;

        try {
            // Ako je broj (Excel serial)
            if (is_numeric($value)) {
                return Excel::excelToDateTimeObject($value)->format('Y-m-d');
            }

            // Ako je string, ukloni višak tačaka i razmake
            $value = trim($value, ". \t\n\r\0\x0B");

            // Probaj format d.m.Y
            return \Carbon\Carbon::createFromFormat('d.m.Y', $value)->format('Y-m-d');
        } catch (\Exception $e) {
            \Log::warning("❌ Neuspešna konverzija datuma: " . $value . " | Greška: " . $e->getMessage());
            return null;
        }
    }

    private function excelToDecimal($value)
    {
        if (!$value) return 0;

        $value = str_replace(',', '', $value);

        return (float) $value;
    }
}
