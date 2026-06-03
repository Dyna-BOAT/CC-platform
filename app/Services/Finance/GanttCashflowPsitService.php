<?php

namespace App\Services\Finance;

use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GanttCashflowPsitService
{
    /**
     * Kontekst za dijagnostiku kada Gantt prikaže prazno Napl.
     *
     * @return array{connected: bool, partner: ?string, oj_sifre: list<string>, row_count: int}
     */
    public function naplacenoFetchContext(Project $project, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $ugovor = $project->ugovorInvestitora()->with('poslovniPartner')->first();
        $partnerNaziv = trim((string) ($ugovor?->poslovniPartner?->naziv ?? ''));
        $ojSifre = $this->resolveOjSifre($project);

        return [
            'connected' => $this->connectionConfigured(),
            'partner' => $partnerNaziv !== '' ? $partnerNaziv : null,
            'oj_sifre' => $ojSifre,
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
        $ojSifre = $this->resolveOjSifre($project);

        if ($partnerNaziv === '' || $ojSifre === []) {
            return [];
        }

        $from = ($from ?? now()->copy()->startOfYear()->startOfDay());
        $to = ($to ?? now()->copy()->endOfYear()->endOfDay());

        foreach ([true, false] as $fullJoins) {
            $rows = $this->runNaplacenoQuery($partnerNaziv, $ojSifre, $from, $to, $fullJoins);
            if ($rows !== []) {
                return $rows;
            }
        }

        return [];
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
    private function resolveOjSifre(Project $project): array
    {
        $unique = [];

        $envOj = trim((string) env('DB_FIN_GANTT_OJ_SIFRA', ''));
        if ($envOj !== '') {
            $unique[] = $envOj;
        }

        $zavodni = trim((string) ($project->zavodni_broj ?? ''));
        if ($zavodni !== '' && ! in_array($zavodni, $unique, true)) {
            $unique[] = $zavodni;
        }

        // Samo čist numerički zavodni broj (npr. "114"), ne izvlačiti brojeve iz "3256/2025-..."
        if ($zavodni !== '' && preg_match('/^\d{1,6}$/', $zavodni) && ! in_array($zavodni, $unique, true)) {
            $unique[] = $zavodni;
        }

        return $unique;
    }

    private function isEurValuta(mixed $valuta): bool
    {
        $valuta = strtoupper(trim((string) ($valuta ?? '')));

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
