<?php

namespace App\Services\Finance;

use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GanttCashflowPsitService
{
    /**
     * Naplaćeno od investitora po mesecu (PSIT knjiženja, konto 2040%, OJ = zavodni broj projekta).
     * Zbir RSD + EUR×kurs po mesecu (za prikaz u jednoj valuti plana).
     *
     * @return array<string, float> Y-m => iznos u DIN/RSD
     */
    public function naplacenoByMonth(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $grouped = $this->naplacenoGroupedByMonth($project, $from, $to);

        return $grouped['din'];
    }

    /**
     * Naplaćeno po mesecu razdvojeno po valuti (originalni iznosi iz PSIT-a).
     *
     * @return array{eur: array<string, float>, rsd: array<string, float>, din: array<string, float>}
     */
    public function naplacenoGroupedByMonth(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $eurByMonth = [];
        $rsdByMonth = [];
        $dinByMonth = [];

        foreach ($this->fetchNaplacenoRows($project, $from, $to) as $row) {
            $monthKey = $this->monthKeyFromDate($row->datum_promene ?? null);
            if ($monthKey === null) {
                continue;
            }

            $eurAmount = $this->naplacenoEurAmount($row);
            $rsdAmount = $this->naplacenoRsdAmount($row);
            if ($eurAmount <= 0 && $rsdAmount <= 0) {
                continue;
            }

            if ($eurAmount > 0) {
                $eurByMonth[$monthKey] = ($eurByMonth[$monthKey] ?? 0) + $eurAmount;
            }
            if ($rsdAmount > 0) {
                $rsdByMonth[$monthKey] = ($rsdByMonth[$monthKey] ?? 0) + $rsdAmount;
            }

            $dinAmount = $rsdAmount;
            if ($eurAmount > 0) {
                $kurs = (float) ($row->kurs ?? 0);
                if ($kurs <= 0) {
                    $kurs = (float) env('DB_FIN_GANTT_EUR_TO_RSD_RATE', 118);
                }
                $dinAmount += $eurAmount * $kurs;
            }
            $dinByMonth[$monthKey] = ($dinByMonth[$monthKey] ?? 0) + $dinAmount;
        }

        return [
            'eur' => $eurByMonth,
            'rsd' => $rsdByMonth,
            'din' => $dinByMonth,
        ];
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
     * Ukupno naplaćeno po originalnoj valuti — zbir mesečnih iznosa iz istog PSIT upita.
     *
     * @return array{RSD: float, EUR: float}
     */
    public function naplacenoTotalsByCurrency(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $grouped = $this->naplacenoGroupedByMonth($project, $from, $to);

        return [
            'RSD' => array_sum($grouped['rsd']),
            'EUR' => array_sum($grouped['eur']),
        ];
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

    private function naplacenoEurAmount(object $row): float
    {
        $potrazuje = (float) ($row->potrazuje ?? 0);
        if ($potrazuje <= 0) {
            return 0;
        }

        $valuta = strtoupper(trim((string) ($row->valuta ?? 'RSD')));

        return in_array($valuta, ['EUR', 'EURO', 'EVRO', '€'], true) ? $potrazuje : 0.0;
    }

    private function naplacenoRsdAmount(object $row): float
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
            return 0;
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
