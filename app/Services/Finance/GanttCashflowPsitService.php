<?php

namespace App\Services\Finance;

use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GanttCashflowPsitService
{
    /**
     * Ispl po mesecu iz FIN-a: uslužna konta (53*) po analitici projekta.
     *
     * @return array<string, float> Y-m => iznos u DIN/RSD
     */
    public function isplByMonth(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $out = [];
        foreach ($this->fetchServiceCostRows($project, $from, $to) as $row) {
            $monthKey = $this->monthKeyFromDate($row->datum_promene ?? null);
            if ($monthKey === null) {
                continue;
            }

            $amount = (float) ($row->duguje ?? 0);
            if ($amount <= 0) {
                $amount = (float) ($row->dduguje ?? 0);
            }
            if ($amount <= 0) {
                continue;
            }

            if ($this->isEurValuta($row->valuta ?? null)) {
                $kurs = (float) ($row->kurs ?? 0);
                if ($kurs <= 0) {
                    $kurs = (float) env('DB_FIN_GANTT_EUR_TO_RSD_RATE', 118);
                }
                $amount *= $kurs;
            }

            $out[$monthKey] = ($out[$monthKey] ?? 0) + $amount;
        }

        return $out;
    }

    /**
     * @return list<object>
     */
    public function troskoviByPartnerKonto(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        if (! $this->connectionConfigured()) {
            return [];
        }

        $analitikaTerms = $this->resolveProjectAnalitikaTerms($project);
        if ($analitikaTerms === []) {
            return [];
        }

        $from = ($from ?? now()->copy()->startOfYear()->startOfDay());
        $to = ($to ?? now()->copy()->endOfYear()->endOfDay());

        return $this->runProjectTroskoviQuery($analitikaTerms, $from, $to);
    }

    /**
     * Kontekst za dijagnostiku kada Gantt prikaže prazno Napl.
     *
     * @return array{connected: bool, partner: ?string, oj_sifre: list<string>, row_count: int, strategy: string, analitika_terms: list<string>}
     */
    public function naplacenoFetchContext(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $ugovor = $project->ugovorInvestitora()->with('poslovniPartner')->first();
        $partnerNaziv = trim((string) ($ugovor?->poslovniPartner?->naziv ?? ''));
        $ojSifre = $this->resolveOjSifre();
        $analitikaTerms = $this->resolveProjectAnalitikaTerms($project);
        $strategy = $analitikaTerms !== [] ? 'projekat_analitika_then_partner_oj' : 'partner_oj_only';

        return [
            'connected' => $this->connectionConfigured(),
            'partner' => $partnerNaziv !== '' ? $partnerNaziv : null,
            'oj_sifre' => $ojSifre,
            'strategy' => $strategy,
            'analitika_terms' => $analitikaTerms,
            'row_count' => count($this->fetchNaplacenoRows($project, $from, $to)),
        ];
    }

    /**
     * @return array<string, float> Y-m => iznos u DIN/RSD
     */
    public function naplacenoByMonth(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        return $this->naplacenoGroupedByMonth($project, $from, $to)['din'];
    }

    /**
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

            $amount = $this->rowNaplacenoAmount($row);
            if ($amount <= 0) {
                continue;
            }

            if ($this->isEurValuta($row->valuta ?? null)) {
                $eurByMonth[$monthKey] = ($eurByMonth[$monthKey] ?? 0) + $amount;
                $kurs = (float) ($row->kurs ?? 0);
                if ($kurs <= 0) {
                    $kurs = (float) env('DB_FIN_GANTT_EUR_TO_RSD_RATE', 118);
                }
                $dinByMonth[$monthKey] = ($dinByMonth[$monthKey] ?? 0) + ($amount * $kurs);
            } else {
                $rsdByMonth[$monthKey] = ($rsdByMonth[$monthKey] ?? 0) + $amount;
                $dinByMonth[$monthKey] = ($dinByMonth[$monthKey] ?? 0) + $amount;
            }
        }

        return [
            'eur' => $eurByMonth,
            'rsd' => $rsdByMonth,
            'din' => $dinByMonth,
        ];
    }

    /**
     * @return array<string, array{amount: float, valuta: string, label: string}>
     */
    public function naplacenoDisplayByMonth(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $grouped = $this->naplacenoGroupedByMonth($project, $from, $to);
        $keys = array_unique(array_merge(
            array_keys($grouped['eur']),
            array_keys($grouped['rsd'])
        ));
        sort($keys);

        $out = [];
        foreach ($keys as $monthKey) {
            $eur = (float) ($grouped['eur'][$monthKey] ?? 0);
            $rsd = (float) ($grouped['rsd'][$monthKey] ?? 0);
            $parts = [];
            if ($eur > 0) {
                $parts[] = number_format($eur, 0, ',', '.') . ' EUR';
            }
            if ($rsd > 0) {
                $parts[] = number_format($rsd, 0, ',', '.') . ' RSD';
            }
            if ($parts === []) {
                continue;
            }

            if ($eur > 0 && $rsd <= 0) {
                $out[$monthKey] = ['amount' => $eur, 'valuta' => 'EUR', 'label' => $parts[0]];
            } elseif ($rsd > 0 && $eur <= 0) {
                $out[$monthKey] = ['amount' => $rsd, 'valuta' => 'RSD', 'label' => $parts[0]];
            } else {
                $out[$monthKey] = [
                    'amount' => $rsd,
                    'valuta' => 'RSD+EUR',
                    'label' => implode(' + ', $parts),
                ];
            }
        }

        return $out;
    }

    public function naplacenoForMonth(Project $project, int $year, int $month): float
    {
        $from = Carbon::create($year, $month, 1)->startOfDay();
        $to = $from->copy()->endOfMonth()->endOfDay();
        $grouped = $this->naplacenoGroupedByMonth($project, $from, $to);
        $key = sprintf('%04d-%02d', $year, $month);

        return (float) ($grouped['rsd'][$key] ?? $grouped['eur'][$key] ?? $grouped['din'][$key] ?? 0);
    }

    /**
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
        $ojSifre = $this->resolveOjSifre();
        $analitikaTerms = $this->resolveProjectAnalitikaTerms($project);

        if ($analitikaTerms === [] && ($partnerNaziv === '' || $ojSifre === [])) {
            return [];
        }

        $from = ($from ?? now()->copy()->startOfYear()->startOfDay());
        $to = ($to ?? now()->copy()->endOfYear()->endOfDay());

        if ($analitikaTerms !== []) {
            $rows = $this->runNaplacenoAnalitikaQuery($partnerNaziv, $analitikaTerms, $from, $to);
            if ($rows !== []) {
                return $rows;
            }
        }

        foreach ([true, false] as $fullJoins) {
            $rows = $this->runNaplacenoQuery($partnerNaziv, $ojSifre, $from, $to, $fullJoins);
            if ($rows !== []) {
                return $rows;
            }
        }

        return [];
    }

    /**
     * Detaljne FIN stavke za Ispl (konta 53*, analitika projekta).
     *
     * @return list<array<string, mixed>>
     */
    public function isplDetailRows(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $rows = [];
        foreach ($this->fetchIsplDetailRows($project, $from, $to) as $row) {
            $amount = (float) ($row->duguje ?? 0);
            if ($amount <= 0) {
                $amount = (float) ($row->dduguje ?? 0);
            }
            if ($amount <= 0) {
                continue;
            }

            $valuta = strtoupper(trim((string) ($row->valuta ?? 'RSD')));
            if ($valuta === '') {
                $valuta = 'RSD';
            }

            $iznosRsd = $amount;
            if ($this->isEurValuta($valuta)) {
                $kurs = (float) ($row->kurs ?? 0);
                if ($kurs <= 0) {
                    $kurs = (float) env('DB_FIN_GANTT_EUR_TO_RSD_RATE', 118);
                }
                $iznosRsd = $amount * $kurs;
            }

            $datum = null;
            try {
                $datum = $row->datum_promene ? Carbon::parse((string) $row->datum_promene)->format('Y-m-d') : null;
            } catch (\Throwable) {
                $datum = null;
            }

            $kontoBroj = trim((string) ($row->konto_broj ?? '')) ?: '—';

            $rows[] = [
                'datum' => $datum,
                'month_key' => $this->monthKeyFromDate($row->datum_promene ?? null),
                'broj_naloga' => trim((string) ($row->broj_naloga ?? '')) ?: '—',
                'partner' => trim((string) ($row->partner_naziv ?? '')) ?: '—',
                'konto_broj' => $kontoBroj,
                'konto_familija' => $this->kontoFamilija($kontoBroj),
                'konto_naziv' => trim((string) ($row->konto_naziv ?? '')) ?: '—',
                'valuta' => $valuta,
                'duguje' => (float) ($row->duguje ?? 0),
                'dduguje' => (float) ($row->dduguje ?? 0),
                'kurs' => (float) ($row->kurs ?? 0),
                'iznos' => round($amount, 2),
                'iznos_rsd' => round($iznosRsd, 2),
                'analitika' => trim((string) ($row->analitika_vrednost ?? '')) ?: trim((string) ($row->analitika_opis ?? '')) ?: '—',
                'opis' => trim((string) ($row->opis ?? '')) ?: '—',
            ];
        }

        usort($rows, fn (array $a, array $b) => $this->compareByKontoFamilija($a, $b));

        return $rows;
    }

    /**
     * @return list<object>
     */
    private function fetchIsplDetailRows(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        if (! $this->connectionConfigured()) {
            return [];
        }

        $analitikaTerms = $this->resolveProjectAnalitikaTerms($project);
        if ($analitikaTerms === []) {
            return [];
        }

        $from = ($from ?? now()->copy()->startOfYear()->startOfDay());
        $to = ($to ?? now()->copy()->endOfYear()->endOfDay());

        return $this->runIsplDetailQuery($analitikaTerms, $from, $to);
    }

    /**
     * @param  list<string>  $analitikaTerms
     * @return list<object>
     */
    private function runIsplDetailQuery(array $analitikaTerms, Carbon $from, Carbon $to): array
    {
        $conn = 'sqlsrv_finance';
        $schema = $this->schemaPrefix($conn);
        $cpPreduzeceId = (int) env('DB_FIN_CP_PREDUZECE_ID', 1);

        $termSql = implode(' OR ', array_fill(0, count($analitikaTerms), '(pv.vrednost LIKE ? OR pv.opis LIKE ?)'));
        $bindings = [
            $cpPreduzeceId,
            $from->toDateString(),
            $to->toDateString(),
        ];
        foreach ($analitikaTerms as $term) {
            $like = '%' . $term . '%';
            $bindings[] = $like;
            $bindings[] = $like;
        }

        $sql = "
            SELECT
                s.datum_promene,
                COALESCE(NULLIF(LTRIM(RTRIM(n.broj)), ''), '—') AS broj_naloga,
                COALESCE(NULLIF(LTRIM(RTRIM(pp.naziv)), ''), '—') AS partner_naziv,
                COALESCE(NULLIF(LTRIM(RTRIM(k.broj)), ''), '—') AS konto_broj,
                COALESCE(NULLIF(LTRIM(RTRIM(k.naziv)), ''), '—') AS konto_naziv,
                COALESCE(NULLIF(LTRIM(RTRIM(s.valuta)), ''), 'RSD') AS valuta,
                s.duguje,
                s.dduguje,
                s.kurs,
                COALESCE(NULLIF(LTRIM(RTRIM(s.opis)), ''), '') AS opis,
                COALESCE(NULLIF(LTRIM(RTRIM(pv.vrednost)), ''), '') AS analitika_vrednost,
                COALESCE(NULLIF(LTRIM(RTRIM(pv.opis)), ''), '') AS analitika_opis
            FROM {$schema}fk_nk_stavka_naloga_za_knjizenje s
            INNER JOIN {$schema}fk_nk_nalog_za_knjizenje n
                ON n.fk_nk_nalog_za_knjizenje_id = s.fk_nk_nalog_za_knjizenje_id
            INNER JOIN {$schema}fk_kp_konto k
                ON k.fk_kp_konto_id = s.fk_kp_konto_id
            LEFT JOIN {$schema}pp_poslovni_partner pp
                ON pp.pp_poslovni_partner_id = s.pp_poslovni_partner_id
            INNER JOIN {$schema}fk_nk_vrednost_analitike nkva
                ON nkva.fk_nk_stavka_naloga_za_knjizenje_id = s.fk_nk_stavka_naloga_za_knjizenje_id
            INNER JOIN {$schema}pp_vrednost_analitike pv
                ON pv.pp_vrednost_analitike_id = nkva.pp_vrednost_analitike_id
            INNER JOIN {$schema}pp_vrsta_analitike va
                ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
            WHERE n.cp_preduzece_id = ?
              AND s.datum_promene >= ?
              AND s.datum_promene <= ?
              AND k.broj LIKE '53%'
              AND LOWER(COALESCE(va.naziv, '')) LIKE N'%projekat%'
              AND ({$termSql})
              AND (COALESCE(s.duguje, 0) > 0 OR COALESCE(s.dduguje, 0) > 0)
            ORDER BY
                LEFT(COALESCE(k.broj, ''), 3) ASC,
                k.broj ASC,
                partner_naziv ASC,
                s.datum_promene DESC
        ";

        try {
            return DB::connection($conn)->select($sql, $bindings);
        } catch (\Throwable $e) {
            Log::warning('Gantt PSIT ispl detalji upit nije uspeo: ' . $e->getMessage(), [
                'analitika_terms' => $analitikaTerms,
            ]);

            return [];
        }
    }

    /**
     * @return list<object>
     */
    private function fetchServiceCostRows(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        if (! $this->connectionConfigured()) {
            return [];
        }

        $analitikaTerms = $this->resolveProjectAnalitikaTerms($project);
        if ($analitikaTerms === []) {
            return [];
        }

        $from = ($from ?? now()->copy()->startOfYear()->startOfDay());
        $to = ($to ?? now()->copy()->endOfYear()->endOfDay());

        return $this->runProjectServiceCostQuery($analitikaTerms, $from, $to);
    }

    /**
     * @param  list<string>  $analitikaTerms
     * @return list<object>
     */
    private function runNaplacenoAnalitikaQuery(string $partnerNaziv, array $analitikaTerms, Carbon $from, Carbon $to): array
    {
        $conn = 'sqlsrv_finance';
        $schema = $this->schemaPrefix($conn);
        $cpPreduzeceId = (int) env('DB_FIN_CP_PREDUZECE_ID', 1);
        $kontoPrefix = trim((string) env('DB_FIN_GANTT_NAPLACENO_KONTO_PREFIX', '2040'));
        if ($kontoPrefix === '') {
            $kontoPrefix = '2040';
        }

        $termSql = implode(' OR ', array_fill(0, count($analitikaTerms), '(pv.vrednost LIKE ? OR pv.opis LIKE ?)'));
        $bindings = [
            $cpPreduzeceId,
            $kontoPrefix . '%',
            $from->toDateString(),
            $to->toDateString(),
        ];
        foreach ($analitikaTerms as $term) {
            $like = '%' . $term . '%';
            $bindings[] = $like;
            $bindings[] = $like;
        }

        $partnerFilterSql = '';
        if ($partnerNaziv !== '') {
            $partnerFilterSql = " AND REPLACE(LOWER(LTRIM(RTRIM(pp.naziv))), '.', '') = ? ";
            $bindings[] = $this->normalizePartnerName($partnerNaziv);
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
            INNER JOIN {$schema}fk_nk_vrednost_analitike nkva
                ON nkva.fk_nk_stavka_naloga_za_knjizenje_id = s.fk_nk_stavka_naloga_za_knjizenje_id
            INNER JOIN {$schema}pp_vrednost_analitike pv
                ON pv.pp_vrednost_analitike_id = nkva.pp_vrednost_analitike_id
            INNER JOIN {$schema}pp_vrsta_analitike va
                ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
            WHERE n.cp_preduzece_id = ?
              AND k.broj LIKE ?
              AND s.datum_promene >= ?
              AND s.datum_promene <= ?
              AND LOWER(COALESCE(va.naziv, '')) LIKE N'%projekat%'
              AND ({$termSql})
              AND (COALESCE(s.potrazuje, 0) > 0 OR COALESCE(s.dpotrazuje, 0) > 0)
              {$partnerFilterSql}
        ";

        try {
            return DB::connection($conn)->select($sql, $bindings);
        } catch (\Throwable $e) {
            Log::warning('Gantt PSIT naplaceno analitika upit nije uspeo: ' . $e->getMessage(), [
                'partner' => $partnerNaziv,
                'analitika_terms' => $analitikaTerms,
            ]);

            return [];
        }
    }

    /**
     * @param  list<string>  $analitikaTerms
     * @return list<object>
     */
    private function runProjectTroskoviQuery(array $analitikaTerms, Carbon $from, Carbon $to): array
    {
        $conn = 'sqlsrv_finance';
        $schema = $this->schemaPrefix($conn);
        $cpPreduzeceId = (int) env('DB_FIN_CP_PREDUZECE_ID', 1);

        $termSql = implode(' OR ', array_fill(0, count($analitikaTerms), '(pv.vrednost LIKE ? OR pv.opis LIKE ?)'));
        $bindings = [
            $cpPreduzeceId,
            $from->toDateString(),
            $to->toDateString(),
        ];
        foreach ($analitikaTerms as $term) {
            $like = '%' . $term . '%';
            $bindings[] = $like;
            $bindings[] = $like;
        }

        $sql = "
            SELECT
                COALESCE(NULLIF(LTRIM(RTRIM(pp.naziv)), ''), '—') AS partner_naziv,
                COALESCE(NULLIF(LTRIM(RTRIM(k.broj)), ''), '—') AS konto_broj,
                COALESCE(NULLIF(LTRIM(RTRIM(k.naziv)), ''), '—') AS konto_naziv,
                COALESCE(NULLIF(LTRIM(RTRIM(s.valuta)), ''), 'RSD') AS valuta,
                COUNT(1) AS stavki,
                SUM(COALESCE(s.duguje, 0)) AS duguje_rsd,
                SUM(COALESCE(s.potrazuje, 0)) AS potrazuje_rsd,
                SUM(COALESCE(s.dduguje, 0)) AS duguje_dev,
                SUM(COALESCE(s.dpotrazuje, 0)) AS potrazuje_dev,
                MAX(COALESCE(pv.vrednost, '')) AS analitika_vrednost,
                MAX(COALESCE(pv.opis, '')) AS analitika_opis
            FROM {$schema}fk_nk_stavka_naloga_za_knjizenje s
            INNER JOIN {$schema}fk_nk_nalog_za_knjizenje n
                ON n.fk_nk_nalog_za_knjizenje_id = s.fk_nk_nalog_za_knjizenje_id
            INNER JOIN {$schema}fk_kp_konto k
                ON k.fk_kp_konto_id = s.fk_kp_konto_id
            LEFT JOIN {$schema}pp_poslovni_partner pp
                ON pp.pp_poslovni_partner_id = s.pp_poslovni_partner_id
            INNER JOIN {$schema}fk_nk_vrednost_analitike nkva
                ON nkva.fk_nk_stavka_naloga_za_knjizenje_id = s.fk_nk_stavka_naloga_za_knjizenje_id
            INNER JOIN {$schema}pp_vrednost_analitike pv
                ON pv.pp_vrednost_analitike_id = nkva.pp_vrednost_analitike_id
            INNER JOIN {$schema}pp_vrsta_analitike va
                ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
            WHERE n.cp_preduzece_id = ?
              AND s.datum_promene >= ?
              AND s.datum_promene <= ?
              AND LOWER(COALESCE(va.naziv, '')) LIKE N'%projekat%'
              AND ({$termSql})
              AND (
                    COALESCE(s.duguje, 0) > 0
                    OR COALESCE(s.dduguje, 0) > 0
                    OR COALESCE(s.potrazuje, 0) > 0
                    OR COALESCE(s.dpotrazuje, 0) > 0
                  )
            GROUP BY
                COALESCE(NULLIF(LTRIM(RTRIM(pp.naziv)), ''), '—'),
                COALESCE(NULLIF(LTRIM(RTRIM(k.broj)), ''), '—'),
                COALESCE(NULLIF(LTRIM(RTRIM(k.naziv)), ''), '—'),
                COALESCE(NULLIF(LTRIM(RTRIM(s.valuta)), ''), 'RSD')
            ORDER BY
                LEFT(COALESCE(k.broj, ''), 3) ASC,
                konto_broj ASC,
                partner_naziv ASC,
                valuta ASC
        ";

        try {
            return DB::connection($conn)->select($sql, $bindings);
        } catch (\Throwable $e) {
            Log::warning('Gantt PSIT troskovi analitika upit nije uspeo: ' . $e->getMessage(), [
                'analitika_terms' => $analitikaTerms,
            ]);

            return [];
        }
    }

    /**
     * @param  list<string>  $analitikaTerms
     * @return list<object>
     */
    private function runProjectServiceCostQuery(array $analitikaTerms, Carbon $from, Carbon $to): array
    {
        $conn = 'sqlsrv_finance';
        $schema = $this->schemaPrefix($conn);
        $cpPreduzeceId = (int) env('DB_FIN_CP_PREDUZECE_ID', 1);

        $termSql = implode(' OR ', array_fill(0, count($analitikaTerms), '(pv.vrednost LIKE ? OR pv.opis LIKE ?)'));
        $bindings = [
            $cpPreduzeceId,
            $from->toDateString(),
            $to->toDateString(),
        ];
        foreach ($analitikaTerms as $term) {
            $like = '%' . $term . '%';
            $bindings[] = $like;
            $bindings[] = $like;
        }

        $sql = "
            SELECT
                s.datum_promene,
                s.duguje,
                s.dduguje,
                s.valuta,
                s.kurs
            FROM {$schema}fk_nk_stavka_naloga_za_knjizenje s
            INNER JOIN {$schema}fk_nk_nalog_za_knjizenje n
                ON n.fk_nk_nalog_za_knjizenje_id = s.fk_nk_nalog_za_knjizenje_id
            INNER JOIN {$schema}fk_kp_konto k
                ON k.fk_kp_konto_id = s.fk_kp_konto_id
            INNER JOIN {$schema}fk_nk_vrednost_analitike nkva
                ON nkva.fk_nk_stavka_naloga_za_knjizenje_id = s.fk_nk_stavka_naloga_za_knjizenje_id
            INNER JOIN {$schema}pp_vrednost_analitike pv
                ON pv.pp_vrednost_analitike_id = nkva.pp_vrednost_analitike_id
            INNER JOIN {$schema}pp_vrsta_analitike va
                ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
            WHERE n.cp_preduzece_id = ?
              AND s.datum_promene >= ?
              AND s.datum_promene <= ?
              AND k.broj LIKE '53%'
              AND LOWER(COALESCE(va.naziv, '')) LIKE N'%projekat%'
              AND ({$termSql})
              AND (COALESCE(s.duguje, 0) > 0 OR COALESCE(s.dduguje, 0) > 0)
            ORDER BY s.datum_promene ASC
        ";

        try {
            return DB::connection($conn)->select($sql, $bindings);
        } catch (\Throwable $e) {
            Log::warning('Gantt PSIT ispl analitika upit nije uspeo: ' . $e->getMessage(), [
                'analitika_terms' => $analitikaTerms,
            ]);

            return [];
        }
    }

    /**
     * @param  list<string>  $ojSifre
     * @return list<object>
     */
    private function runNaplacenoQuery(string $partnerNaziv, array $ojSifre, Carbon $from, Carbon $to, bool $fullJoins): array
    {
        $conn = 'sqlsrv_finance';
        $schema = $this->schemaPrefix($conn);
        $cpPreduzeceId = (int) env('DB_FIN_CP_PREDUZECE_ID', 1);
        $kontoPrefix = trim((string) env('DB_FIN_GANTT_NAPLACENO_KONTO_PREFIX', '2040'));
        if ($kontoPrefix === '') {
            $kontoPrefix = '2040';
        }

        $ojPlaceholders = implode(', ', array_fill(0, count($ojSifre), '?'));
        $partnerNorm = $this->normalizePartnerName($partnerNaziv);
        $bindings = [
            $cpPreduzeceId,
            $kontoPrefix . '%',
            $from->toDateString(),
            $to->toDateString(),
            $partnerNorm,
            ...$ojSifre,
        ];

        $partnerMatchSql = "REPLACE(LOWER(LTRIM(RTRIM(pp.naziv))), '.', '') = ?";
        $amountFilterSql = '(COALESCE(s.potrazuje, 0) > 0 OR COALESCE(s.dpotrazuje, 0) > 0)';

        $select = '
            SELECT
                s.datum_promene,
                s.potrazuje,
                s.dpotrazuje,
                s.valuta,
                s.kurs
        ';

        if ($fullJoins) {
            $sql = $select . "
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
                  AND {$partnerMatchSql}
                  AND oj.sifra IN ({$ojPlaceholders})
                  AND {$amountFilterSql}
            ";
        } else {
            $sql = $select . "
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
                  AND {$partnerMatchSql}
                  AND oj.sifra IN ({$ojPlaceholders})
                  AND {$amountFilterSql}
            ";
        }

        try {
            return DB::connection($conn)->select($sql, $bindings);
        } catch (\Throwable $e) {
            Log::warning('Gantt PSIT naplaceno upit nije uspeo: ' . $e->getMessage(), [
                'full_joins' => $fullJoins,
                'oj_sifre' => $ojSifre,
                'partner' => $partnerNaziv,
            ]);

            return [];
        }
    }

    /**
     * Iznos za Napl: potražuje, inače d.potražuje (uplata kupca u RSD).
     */
    private function rowNaplacenoAmount(object $row): float
    {
        $potrazuje = (float) ($row->potrazuje ?? 0);
        if ($potrazuje > 0) {
            return $potrazuje;
        }

        $dpotrazuje = (float) ($row->dpotrazuje ?? 0);

        return $dpotrazuje > 0 ? $dpotrazuje : 0.0;
    }

    private function normalizePartnerName(string $naziv): string
    {
        $naziv = strtolower(trim($naziv));

        return str_replace('.', '', $naziv);
    }

    /**
     * @return list<string>
     */
    private function resolveProjectAnalitikaTerms(Project $project): array
    {
        $terms = [];

        $projectName = trim((string) ($project->name ?? ''));
        $zavodniBroj = trim((string) ($project->zavodni_broj ?? ''));

        if ($projectName !== '') {
            $terms[] = $projectName;
        }
        if ($zavodniBroj !== '') {
            $terms[] = $zavodniBroj;
        }
        if ($projectName !== '' && $zavodniBroj !== '' && str_starts_with($projectName, $zavodniBroj . ' ')) {
            $terms[] = trim(substr($projectName, strlen($zavodniBroj)));
        }

        return array_values(array_unique(array_filter($terms, fn ($v) => $v !== '')));
    }

    /**
     * @return list<string>
     */
    private function resolveOjSifre(): array
    {
        $oj = trim((string) env('DB_FIN_GANTT_OJ_SIFRA', '114'));

        return $oj !== '' ? [$oj] : ['114'];
    }

    private function isEurValuta(mixed $valuta): bool
    {
        $valuta = strtoupper(trim((string) ($valuta ?? '')));

        return in_array($valuta, ['EUR', 'EURO', 'EVRO', '€'], true);
    }

    /**
     * Familija konta = prve 3 cifre broja konta (npr. 530, 531, 532).
     */
    private function kontoFamilija(string $kontoBroj): string
    {
        if (preg_match('/^(\d{3})/', $kontoBroj, $matches)) {
            return $matches[1];
        }

        $digits = preg_replace('/\D+/', '', $kontoBroj) ?? '';

        return strlen($digits) >= 3 ? substr($digits, 0, 3) : str_pad($digits, 3, '0');
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function compareByKontoFamilija(array $a, array $b): int
    {
        $famCmp = strcmp((string) ($a['konto_familija'] ?? ''), (string) ($b['konto_familija'] ?? ''));
        if ($famCmp !== 0) {
            return $famCmp;
        }

        $kontoCmp = strcmp((string) ($a['konto_broj'] ?? ''), (string) ($b['konto_broj'] ?? ''));
        if ($kontoCmp !== 0) {
            return $kontoCmp;
        }

        $partnerCmp = strcmp((string) ($a['partner'] ?? ''), (string) ($b['partner'] ?? ''));
        if ($partnerCmp !== 0) {
            return $partnerCmp;
        }

        return strcmp((string) ($a['datum'] ?? ''), (string) ($b['datum'] ?? ''));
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
