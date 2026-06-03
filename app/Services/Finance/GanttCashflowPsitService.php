<?php

namespace App\Services\Finance;

use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class GanttCashflowPsitService
{
    /**
     * Naplaćeno od investitora po mesecu (PSIT knjiženja, konto 2040%, OJ = zavodni broj projekta).
     * Zbir potražuje po valuti; EUR×kurs u DIN koloni za mesec.
     *
     * @return array<string, float> Y-m => iznos u DIN/RSD
     */
    public function naplacenoByMonth(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $grouped = $this->naplacenoGroupedByMonth($project, $from, $to);

        return $grouped['din'];
    }

    /**
     * Naplaćeno po mesecu — zbir potražuje iz PSIT-a, po valuti.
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

            $potrazuje = (float) ($row->potrazuje ?? 0);
            if ($potrazuje <= 0) {
                continue;
            }

            if ($this->isEurValuta($row->valuta ?? null)) {
                $eurByMonth[$monthKey] = ($eurByMonth[$monthKey] ?? 0) + $potrazuje;
                $kurs = (float) ($row->kurs ?? 0);
                if ($kurs <= 0) {
                    $kurs = (float) env('DB_FIN_GANTT_EUR_TO_RSD_RATE', 118);
                }
                $dinByMonth[$monthKey] = ($dinByMonth[$monthKey] ?? 0) + ($potrazuje * $kurs);
            } else {
                $rsdByMonth[$monthKey] = ($rsdByMonth[$monthKey] ?? 0) + $potrazuje;
                $dinByMonth[$monthKey] = ($dinByMonth[$monthKey] ?? 0) + $potrazuje;
            }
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
        $grouped = $this->naplacenoGroupedByMonth($project, $from, $to);
        $key = sprintf('%04d-%02d', $year, $month);

        $ugovor = $project->ugovorInvestitora()->first();
        $valuta = strtoupper(trim((string) ($ugovor?->valuta ?? 'RSD')));
        if ($valuta === 'EUR') {
            return (float) ($grouped['eur'][$key] ?? 0);
        }

        return (float) ($grouped['rsd'][$key] ?? $grouped['din'][$key] ?? 0);
    }

    /**
     * Ukupno naplaćeno po originalnoj valuti — zbir potražuje po mesecima.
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
     * Isti PSIT upit kao u finansijama: konto 2040, investitor (pp.naziv), OJ šifra, zbir potražuje.
     *
     * @return list<object>
     */
    private function fetchNaplacenoRows(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        if (! $this->connectionConfigured()) {
            return [];
        }

        $ugovor = $project->ugovorInvestitora()->with('poslovniPartner')->first();
        $partnerNaziv = trim((string) ($ugovor?->poslovniPartner?->naziv ?? ''));
        $ojSifra = trim((string) env('DB_FIN_GANTT_OJ_SIFRA', ''));
        if ($ojSifra === '') {
            $ojSifra = trim((string) ($project->zavodni_broj ?? ''));
        }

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
                s.valuta,
                s.kurs
            FROM {$schema}fk_kp_kontni_plan kp
            INNER JOIN {$schema}fk_nk_nalog_za_knjizenje n
                ON kp.fk_kp_kontni_plan_id = n.fk_kp_kontni_plan_id
            INNER JOIN {$schema}fk_nk_stavka_naloga_za_knjizenje s
                ON n.fk_nk_nalog_za_knjizenje_id = s.fk_nk_nalog_za_knjizenje_id
            INNER JOIN {$schema}fk_kp_konto k
                ON s.fk_kp_konto_id = k.fk_kp_konto_id
            INNER JOIN {$schema}fk_nk_tip_naloga_za_knjizenje t
                ON t.fk_nk_tip_naloga_za_knjizenje_id = n.tip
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
              AND COALESCE(s.potrazuje, 0) > 0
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

    private function isEurValuta(mixed $valuta): bool
    {
        $valuta = strtoupper(trim((string) ($valuta ?? 'RSD')));

        return in_array($valuta, ['EUR', 'EURO', 'EVRO', '€'], true);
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
