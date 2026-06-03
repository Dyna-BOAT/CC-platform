<?php

namespace App\Services\Finance;

use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GanttCashflowPsitService
{
    /**
     * Naplaćeno od investitora po mesecu (PSIT knjiženja, konto 2040%, OJ = zavodni broj projekta).
     *
     * @return array<string, float> Y-m => iznos u DIN/RSD
     */
    public function naplacenoByMonth(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $byMonth = [];
        foreach ($this->fetchNaplacenoRows($project, $from, $to) as $row) {
            $monthKey = $this->monthKeyFromDate($row->datum_promene ?? null);
            if ($monthKey === null) {
                continue;
            }
            $amount = $this->naplacenoAmountInDin($row);
            if ($amount <= 0) {
                continue;
            }
            $byMonth[$monthKey] = ($byMonth[$monthKey] ?? 0) + $amount;
        }

        return $byMonth;
    }

    public function naplacenoForMonth(Project $project, int $year, int $month): float
    {
        $from = Carbon::create($year, $month, 1)->startOfDay();
        $to = $from->copy()->endOfMonth()->endOfDay();
        $map = $this->naplacenoByMonth($project, $from, $to);
        $key = sprintf('%04d-%02d', $year, $month);

        return (float) ($map[$key] ?? 0);
    }

    /**
     * Ukupno naplaćeno po originalnoj valuti (bez preračuna EUR u DIN).
     *
     * @return array{RSD: float, EUR: float}
     */
    public function naplacenoTotalsByCurrency(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $totals = ['RSD' => 0.0, 'EUR' => 0.0];
        foreach ($this->fetchNaplacenoRows($project, $from, $to) as $row) {
            $this->addRowToCurrencyTotals($row, $totals);
        }

        return $totals;
    }

    /**
     * @return list<object>
     */
    private function fetchNaplacenoRows(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        if (! $this->connectionConfigured()) {
            return [];
        }

        $ugovor = $project->ugovorInvestitora()->with('poslovniPartner')->first();
        $partnerNaziv = trim((string) ($ugovor?->poslovniPartner?->naziv ?? ''));
        $ojSifra = trim((string) ($project->zavodni_broj ?? ''));

        if ($partnerNaziv === '' || $ojSifra === '') {
            return [];
        }

        $from = ($from ?? now()->copy()->startOfYear()->startOfDay());
        $to = ($to ?? now()->copy()->endOfYear()->endOfDay());

        $conn = 'sqlsrv_finance';
        $schema = $this->schemaPrefix($conn);
        $cpPreduzeceId = (int) env('DB_FIN_CP_PREDUZECE_ID', 1);
        $kontoPrefix = trim((string) env('DB_FIN_GANTT_NAPLACENO_KONTO_PREFIX', '2040'));
        if ($kontoPrefix === '') {
            $kontoPrefix = '2040';
        }

        $sql = "
            SELECT
                s.datum_promene,
                s.potrazuje,
                s.dpotrazuje,
                s.valuta,
                s.kurs
            FROM {$schema}fk_nk_stavka_naloga_za_knjizenje s
            INNER JOIN {$schema}fk_nk_nalog_za_knjizenje n
                ON n.fk_nk_nalog_za_knjizenje_id = s.fk_nk_nalog_za_knjizenje_id
            INNER JOIN {$schema}fk_kp_konto k
                ON k.fk_kp_konto_id = s.fk_kp_konto_id
            LEFT JOIN {$schema}pp_poslovni_partner pp
                ON pp.pp_poslovni_partner_id = s.pp_poslovni_partner_id
            LEFT JOIN {$schema}pp_organizaciona_jedinica oj
                ON oj.pp_organizaciona_jedinica_id = s.pp_organizaciona_jedinica_id
            WHERE n.cp_preduzece_id = ?
              AND k.broj LIKE ?
              AND s.datum_promene >= ?
              AND s.datum_promene <= ?
              AND LOWER(LTRIM(RTRIM(pp.naziv))) = LOWER(LTRIM(RTRIM(?)))
              AND oj.sifra = ?
              AND (COALESCE(s.potrazuje, 0) > 0 OR COALESCE(s.dpotrazuje, 0) > 0)
        ";

        try {
            return DB::connection($conn)->select($sql, [
                $cpPreduzeceId,
                $kontoPrefix . '%',
                $from->toDateString(),
                $to->toDateString(),
                $partnerNaziv,
                $ojSifra,
            ]);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  array{RSD: float, EUR: float}  $totals
     */
    private function addRowToCurrencyTotals(object $row, array &$totals): void
    {
        $potrazuje = (float) ($row->potrazuje ?? 0);
        $dpotrazuje = (float) ($row->dpotrazuje ?? 0);
        if ($potrazuje <= 0 && $dpotrazuje <= 0) {
            return;
        }

        $valuta = strtoupper(trim((string) ($row->valuta ?? 'RSD')));
        if (in_array($valuta, ['EUR', 'EURO', 'EVRO', '€'], true) && $potrazuje > 0) {
            $totals['EUR'] += $potrazuje;

            return;
        }

        if ($dpotrazuje > 0) {
            $totals['RSD'] += $dpotrazuje;

            return;
        }

        if ($potrazuje > 0) {
            $totals['RSD'] += $potrazuje;
        }
    }

    private function naplacenoAmountInDin(object $row): float
    {
        $dpotrazuje = (float) ($row->dpotrazuje ?? 0);
        if ($dpotrazuje > 0) {
            return $dpotrazuje;
        }

        $potrazuje = (float) ($row->potrazuje ?? 0);
        if ($potrazuje <= 0) {
            return 0;
        }

        $valuta = strtoupper(trim((string) ($row->valuta ?? 'RSD')));
        if (in_array($valuta, ['EUR', 'EURO', 'EVRO', '€'], true)) {
            $kurs = (float) ($row->kurs ?? 0);
            if ($kurs > 0) {
                return $potrazuje * $kurs;
            }

            return $potrazuje * (float) env('DB_FIN_GANTT_EUR_TO_RSD_RATE', 118);
        }

        return $potrazuje;
    }

    private function monthKeyFromDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Carbon::parse((string) $value)->format('Y-m');
        } catch (\Throwable) {
            return null;
        }
    }

    private function connectionConfigured(): bool
    {
        $host = trim((string) env('DB_FIN_HOST', ''));
        $db = trim((string) env('DB_FIN_DATABASE', ''));

        return $host !== '' && $db !== '';
    }

    private function schemaPrefix(string $conn): string
    {
        $dbName = (string) (config("database.connections.{$conn}.database") ?? '');
        $dbName = $dbName !== '' ? $dbName : 'mAS2';

        return $dbName . '.dbo.';
    }
}
