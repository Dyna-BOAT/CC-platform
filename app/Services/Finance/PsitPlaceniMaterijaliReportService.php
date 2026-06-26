<?php

namespace App\Services\Finance;

use App\Models\Project;
use App\Support\PsitKontoStavkaArtikalSql;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PsitPlaceniMaterijaliReportService
{
    private const CONN = 'sqlsrv_finance';

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     connected: bool,
     *     error: ?string,
     *     rows: LengthAwarePaginator|Collection<int, object>,
     *     total: int
     * }
     */
    public function report(array $filters): array
    {
        if (! $this->connectionConfigured()) {
            return [
                'connected' => false,
                'error' => 'PSIT konekcija nije podešena (DB_FIN_* u .env).',
                'rows' => collect(),
                'total' => 0,
            ];
        }

        $schema = $this->schemaPrefix();
        $urCols = PsitKontoStavkaArtikalSql::tableColumns(self::CONN, 'fd_ur');
        $stCols = PsitKontoStavkaArtikalSql::tableColumns(self::CONN, 'fd_ur_stavka');

        if ($urCols === [] || $stCols === []) {
            return [
                'connected' => true,
                'error' => 'PSIT tabele fd_ur / fd_ur_stavka nisu pronađene.',
                'rows' => collect(),
                'total' => 0,
            ];
        }

        $sifraArtiklaExpr = $this->sifraArtiklaExpr($stCols);
        $nazivArtiklaExpr = $this->pickExpr($stCols, 'st', ['naziv_artikla', 'opis', 'naziv'], "''");
        $jmExpr = $this->pickExpr($stCols, 'st', ['jedinica_mere', 'jm', 'j_m'], "''");
        $kolicinaExpr = $this->pickExpr($stCols, 'st', ['kolicina', 'kolicina_stavke'], '0');
        [$bezPdvExpr, $saPdvExpr] = $this->amountExprs($stCols);

        $datumIzdavanjaExpr = $this->pickExpr($urCols, 'ur', [
            'datum_izdavanja',
            'datum_racuna',
            'datum_dokumenta',
            'datum',
        ], 'NULL');
        $datumPrometaExpr = $this->pickExpr($urCols, 'ur', [
            'datum_isporuke',
            'datum_za_pdv_obracun',
            'datum_nastanka_dpo',
            'datum_promene',
        ], 'NULL');
        $rokPlacanjaExpr = $this->pickExpr($urCols, 'ur', [
            'rok_placanja',
            'datum_valute',
            'datum_placanja',
        ], 'NULL');
        $brojDokExpr = $this->pickExpr($urCols, 'ur', ['broj_dokumenta', 'poziv_na_broj', 'spoljni_broj'], "''");

        $partnerJoinCol = $this->partnerJoinColumn($urCols);
        $ojJoinCol = $this->ojJoinColumn($urCols);

        $where = [];
        $params = [];

        $cpPreduzeceId = (int) env('DB_FIN_CP_PREDUZECE_ID', 1);
        if (in_array('cp_preduzece_id', $urCols, true)) {
            $where[] = 'ur.cp_preduzece_id = ?';
            $params[] = $cpPreduzeceId;
        }

        if (! empty($filters['datum_od'])) {
            $where[] = "CAST({$datumIzdavanjaExpr} AS DATE) >= ?";
            $params[] = $filters['datum_od'];
        }
        if (! empty($filters['datum_do'])) {
            $where[] = "CAST({$datumIzdavanjaExpr} AS DATE) <= ?";
            $params[] = $filters['datum_do'];
        }
        if (! empty($filters['partner'])) {
            $where[] = 'p.naziv LIKE ?';
            $params[] = '%' . $filters['partner'] . '%';
        }
        if (! empty($filters['sifra_partnera'])) {
            $where[] = 'p.sifra LIKE ?';
            $params[] = '%' . $filters['sifra_partnera'] . '%';
        }
        if (! empty($filters['broj_dokumenta'])) {
            $where[] = "CAST({$brojDokExpr} AS NVARCHAR(255)) LIKE ?";
            $params[] = '%' . $filters['broj_dokumenta'] . '%';
        }
        if (! empty($filters['sifra_artikla'])) {
            $where[] = "CAST({$sifraArtiklaExpr} AS NVARCHAR(100)) LIKE ?";
            $params[] = '%' . $filters['sifra_artikla'] . '%';
        }
        if (! empty($filters['naziv_artikla'])) {
            $where[] = "{$nazivArtiklaExpr} LIKE ?";
            $params[] = '%' . $filters['naziv_artikla'] . '%';
        }

        $this->applyProjectFilter($filters, $where, $params);

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $groupBy = "
            {$sifraArtiklaExpr},
            {$nazivArtiklaExpr},
            {$jmExpr},
            p.sifra,
            p.naziv,
            {$brojDokExpr},
            {$rokPlacanjaExpr},
            {$datumIzdavanjaExpr},
            {$datumPrometaExpr},
            o.naziv
        ";

        $fromSql = "
            FROM {$schema}fd_ur ur
            INNER JOIN {$schema}fd_ur_stavka st
                ON st.fd_ur_id = ur.fd_ur_id
            LEFT JOIN {$schema}pp_poslovni_partner p
                ON p.pp_poslovni_partner_id = ur.{$partnerJoinCol}
            LEFT JOIN {$schema}pp_organizaciona_jedinica o
                ON o.pp_organizaciona_jedinica_id = ur.{$ojJoinCol}
        ";

        $selectSql = "
            SELECT
                {$sifraArtiklaExpr} AS sifra_artikla,
                {$nazivArtiklaExpr} AS naziv_artikla,
                SUM(COALESCE({$kolicinaExpr}, 0)) AS suma_kolicina,
                {$jmExpr} AS jedinica_mere,
                p.sifra AS sifra_partnera,
                p.naziv AS naziv_partnera,
                {$brojDokExpr} AS broj_dokumenta,
                {$rokPlacanjaExpr} AS rok_placanja,
                {$datumIzdavanjaExpr} AS datum_izdavanja,
                {$datumPrometaExpr} AS datum_prometa,
                SUM(COALESCE({$bezPdvExpr}, 0)) AS suma_bez_pdv,
                SUM(COALESCE({$saPdvExpr}, 0)) AS suma_sa_pdv,
                o.naziv AS projekat
            {$fromSql}
            {$whereSql}
            GROUP BY {$groupBy}
            ORDER BY {$datumIzdavanjaExpr} DESC, {$brojDokExpr}, {$sifraArtiklaExpr}
        ";

        $countSql = "
            SELECT COUNT(1) AS c
            FROM (
                SELECT 1 AS x
                {$fromSql}
                {$whereSql}
                GROUP BY {$groupBy}
            ) q
        ";

        $perPage = max(10, min(200, (int) ($filters['per_page'] ?? 50)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $offset = ($page - 1) * $perPage;

        try {
            $countRow = DB::connection(self::CONN)->selectOne($countSql, $params);
            $total = (int) ($countRow->c ?? 0);

            $pagedSql = $selectSql . "\nOFFSET ? ROWS FETCH NEXT ? ROWS ONLY";
            $rows = collect(DB::connection(self::CONN)->select(
                $pagedSql,
                array_merge($params, [$offset, $perPage])
            ));

            $paginator = new LengthAwarePaginator(
                $rows,
                $total,
                $perPage,
                $page,
                [
                    'path' => (string) ($filters['path'] ?? request()->url()),
                    'query' => (array) ($filters['query'] ?? request()->query()),
                ]
            );

            return [
                'connected' => true,
                'error' => null,
                'rows' => $paginator,
                'total' => $total,
            ];
        } catch (\Throwable $e) {
            return [
                'connected' => true,
                'error' => $e->getMessage(),
                'rows' => collect(),
                'total' => 0,
            ];
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<string>  $where
     * @param  list<mixed>  $params
     */
    private function applyProjectFilter(array $filters, array &$where, array &$params): void
    {
        if (empty($filters['project_id'])) {
            return;
        }

        $project = Project::query()->find((int) $filters['project_id']);
        if (! $project) {
            return;
        }

        $terms = array_values(array_filter(array_unique([
            trim((string) ($project->zavodni_broj ?? '')),
            trim((string) ($project->name ?? '')),
        ])));

        if ($terms === []) {
            return;
        }

        $or = [];
        foreach ($terms as $term) {
            $or[] = '(o.naziv LIKE ? OR o.sifra LIKE ? OR CAST(o.naziv AS NVARCHAR(255)) LIKE ?)';
            $params[] = '%' . $term . '%';
            $params[] = '%' . $term . '%';
            $params[] = '%' . $term . '%';
        }

        $where[] = '(' . implode(' OR ', $or) . ')';
    }

    /**
     * @param  list<string>  $columns
     */
    private function sifraArtiklaExpr(array $columns): string
    {
        $candidates = ['sifra_robe', 'sifra_artikla', 'artikal_sifra', 'artikal_id'];
        foreach ($candidates as $col) {
            if (in_array($col, $columns, true)) {
                return "CAST(st.{$col} AS NVARCHAR(100))";
            }
        }

        return "''";
    }

    /**
     * @param  list<string>  $columns
     * @return array{0: string, 1: string}
     */
    private function amountExprs(array $columns): array
    {
        $bezCandidates = [
            'iznos_bez_pdv',
            'osnovica',
            'vrednost_bez_pdv',
            'iznos_bez_prava_odbitka',
            'neto_iznos',
            'iznos',
        ];
        $saCandidates = [
            'iznos_sa_pdv',
            'ukupno_sa_pdv',
            'vrednost_sa_pdv',
            'bruto_iznos',
            'ukupno',
        ];

        $bez = null;
        foreach ($bezCandidates as $col) {
            if (in_array($col, $columns, true)) {
                $bez = "st.{$col}";
                break;
            }
        }

        $sa = null;
        foreach ($saCandidates as $col) {
            if (in_array($col, $columns, true)) {
                $sa = "st.{$col}";
                break;
            }
        }

        if ($bez === null && $sa !== null) {
            $bez = $sa;
        }
        if ($sa === null && $bez !== null) {
            $pdvCol = null;
            foreach (['iznos_pdv', 'pdv_iznos', 'iznos_pdv_opsta_stopa'] as $col) {
                if (in_array($col, $columns, true)) {
                    $pdvCol = "st.{$col}";
                    break;
                }
            }
            $sa = $pdvCol !== null
                ? "({$bez} + COALESCE({$pdvCol}, 0))"
                : $bez;
        }

        return [
            $bez ?? '0',
            $sa ?? ($bez ?? '0'),
        ];
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $candidates
     */
    private function pickExpr(array $columns, string $alias, array $candidates, string $fallback): string
    {
        foreach ($candidates as $col) {
            if (in_array($col, $columns, true)) {
                return "{$alias}.{$col}";
            }
        }

        return $fallback;
    }

    /**
     * @param  list<string>  $columns
     */
    private function partnerJoinColumn(array $columns): string
    {
        foreach (['pp_poslovni_partner_id', 'poslovni_partner_id'] as $col) {
            if (in_array($col, $columns, true)) {
                return $col;
            }
        }

        return 'pp_poslovni_partner_id';
    }

    /**
     * @param  list<string>  $columns
     */
    private function ojJoinColumn(array $columns): string
    {
        foreach (['pp_organizaciona_jedinica_id', 'organizaciona_jedinica_id'] as $col) {
            if (in_array($col, $columns, true)) {
                return $col;
            }
        }

        return 'pp_organizaciona_jedinica_id';
    }

    private function connectionConfigured(): bool
    {
        $host = trim((string) env('DB_FIN_HOST', ''));
        $db = trim((string) env('DB_FIN_DATABASE', ''));

        return $host !== '' && $db !== '';
    }

    private function schemaPrefix(): string
    {
        $dbName = (string) (config('database.connections.' . self::CONN . '.database') ?? '');
        $dbName = $dbName !== '' ? $dbName : 'mAS2';

        return $dbName . '.dbo.';
    }
}
