<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Spajanje stavki knjiženja sa stavkama fakture (fd_ir_stavka / fd_ur_stavka)
 * i analitikom (fk_nk_vrednost_analitike → pp_vrednost_analitike → pp_vrsta_analitike).
 */
class PsitKontoStavkaArtikalSql
{
    /** @var array<string, list<string>> */
    private static array $tableColumnsCache = [];

    /**
     * @param  array{
     *     include_art?: bool,
     *     include_analitika?: bool,
     *     include_proj?: bool
     * }  $options
     * @return array{
     *     from: string,
     *     from_base: string,
     *     select: string,
     *     has_vrsta_analitike: bool,
     *     analitika: array<string, mixed>
     * }
     */
    public static function queryParts(string $schema, ?string $conn = null, array $options = []): array
    {
        $includeArt = (bool) ($options['include_art'] ?? true);
        $includeAnalitika = (bool) ($options['include_analitika'] ?? true);
        $includeProj = (bool) ($options['include_proj'] ?? true);
        $analitika = self::buildAnalitikaContext($conn);

        return [
            'from_base' => self::buildBaseFromSql($schema),
            'from' => self::buildFromSql($schema, $analitika, $includeArt, $includeAnalitika, $includeProj),
            'select' => self::buildSelectColumns($analitika['enabled']),
            'has_vrsta_analitike' => $analitika['enabled'],
            'analitika' => $analitika,
        ];
    }

    public static function fromSql(string $schema, ?string $conn = null): string
    {
        return self::queryParts($schema, $conn)['from'];
    }

    /**
     * @return array{
     *     enabled: bool,
     *     stavka_link_table: ?string,
     *     has_fd_ur_analitika: bool,
     *     has_fd_ir_analitika: bool
     * }
     */
    private static function buildAnalitikaContext(?string $conn): array
    {
        if (! $conn) {
            return [
                'enabled' => false,
                'stavka_link_table' => null,
                'has_fd_ur_analitika' => false,
                'has_fd_ir_analitika' => false,
            ];
        }

        return Cache::remember('psit_analitika_ctx:'.$conn, 86400, function () use ($conn) {
            $stavkaLink = null;
            foreach (['fk_nk_vrednost_analitike', 'fk_nk_vrednost_analitike_sve'] as $table) {
                if (self::tableColumns($conn, $table) !== []) {
                    $stavkaLink = $table;
                    break;
                }
            }

            $hasPp = self::tableColumns($conn, 'pp_vrednost_analitike') !== []
                && self::tableColumns($conn, 'pp_vrsta_analitike') !== [];
            $hasFdUr = self::tableColumns($conn, 'fd_ur_vrednost_analitike') !== [];
            $hasFdIr = self::tableColumns($conn, 'fd_ir_vrednost_analitike') !== [];

            return [
                'enabled' => $stavkaLink !== null || $hasPp || $hasFdUr || $hasFdIr,
                'stavka_link_table' => $stavkaLink,
                'has_fd_ur_analitika' => $hasFdUr && $hasPp,
                'has_fd_ir_analitika' => $hasFdIr && $hasPp,
            ];
        });
    }

    private static function buildBaseFromSql(string $schema): string
    {
        return "
            FROM {$schema}fk_nk_stavka_naloga_za_knjizenje s
            LEFT JOIN {$schema}fk_nk_nalog_za_knjizenje n
                ON n.fk_nk_nalog_za_knjizenje_id = s.fk_nk_nalog_za_knjizenje_id
            LEFT JOIN {$schema}fk_kp_konto k
                ON k.fk_kp_konto_id = s.fk_kp_konto_id
            LEFT JOIN {$schema}pp_poslovni_partner p
                ON p.pp_poslovni_partner_id = s.pp_poslovni_partner_id
            LEFT JOIN {$schema}pp_organizaciona_jedinica o
                ON o.pp_organizaciona_jedinica_id = s.pp_organizaciona_jedinica_id
        ";
    }

    /**
     * @param  array<string, mixed>  $analitika
     */
    private static function buildFromSql(
        string $schema,
        array $analitika,
        bool $includeArt = true,
        bool $includeAnalitika = true,
        bool $includeProj = true,
    ): string {
        $base = self::buildBaseFromSql($schema);
        $parts = [];

        if ($includeArt) {
            $matchSql = self::stavkaMatchSql('s', 'fis');
            $parts[] = "
            OUTER APPLY (
                SELECT TOP 1
                    x.artikal_id,
                    x.naziv_artikla,
                    x.jedinica_mere,
                    x.kolicina,
                    x.izvor
                FROM (
                    SELECT
                        fis.artikal_id,
                        fis.naziv_artikla,
                        fis.jedinica_mere,
                        fis.kolicina,
                        'ir' AS izvor,
                        CASE
                            WHEN LTRIM(RTRIM(COALESCE(s.opis, ''))) = LTRIM(RTRIM(COALESCE(fis.naziv_artikla, ''))) THEN 0
                            ELSE 1
                        END AS match_rank
                    FROM {$schema}fd_ir ir
                    INNER JOIN {$schema}fd_ir_stavka fis
                        ON fis.fd_ir_id = ir.fd_ir_id
                    WHERE ir.pp_poslovni_partner_id = s.pp_poslovni_partner_id
                      AND COALESCE(s.broj_dokumenta, '') <> ''
                      AND CAST(COALESCE(ir.broj_dokumenta, '') AS NVARCHAR(255))
                          = CAST(s.broj_dokumenta AS NVARCHAR(255))
                      AND ({$matchSql})

                    UNION ALL

                    SELECT
                        fus.artikal_id,
                        fus.naziv_artikla,
                        fus.jedinica_mere,
                        fus.kolicina,
                        'ur' AS izvor,
                        CASE
                            WHEN LTRIM(RTRIM(COALESCE(s.opis, ''))) = LTRIM(RTRIM(COALESCE(fus.naziv_artikla, ''))) THEN 0
                            ELSE 1
                        END AS match_rank
                    FROM {$schema}fd_ur ur
                    INNER JOIN {$schema}fd_ur_stavka fus
                        ON fus.fd_ur_id = ur.fd_ur_id
                    WHERE ur.pp_poslovni_partner_id = s.pp_poslovni_partner_id
                      AND COALESCE(s.broj_dokumenta, '') <> ''
                      AND CAST(COALESCE(ur.broj_dokumenta, '') AS NVARCHAR(255))
                          = CAST(s.broj_dokumenta AS NVARCHAR(255))
                      AND (" . self::stavkaMatchSql('s', 'fus') . ")
                ) x
                ORDER BY x.match_rank, x.artikal_id
            ) art";
        }

        if ($includeAnalitika && $analitika['enabled']) {
            $parts[] = self::analitikaApplySql($schema, $analitika);
        }

        if ($includeProj) {
            $parts[] = self::projekatApplySql($schema);
        }

        return $base.implode('', $parts);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private static function analitikaApplySql(string $schema, array $ctx): string
    {
        $branches = [];

        if (! empty($ctx['stavka_link_table'])) {
            $link = $schema . $ctx['stavka_link_table'];
            $branches[] = "
                    SELECT
                        va.naziv AS vrsta_analitike,
                        va.pp_vrsta_analitike_id,
                        pv.vrednost AS vrednost_analitike,
                        pv.opis AS opis_analitike,
                        0 AS src_rank,
                        CASE WHEN LOWER(va.naziv) LIKE N'%projekat%' THEN 0 ELSE 1 END AS tip_rank
                    FROM {$link} nkva
                    INNER JOIN {$schema}pp_vrednost_analitike pv
                        ON pv.pp_vrednost_analitike_id = nkva.pp_vrednost_analitike_id
                    INNER JOIN {$schema}pp_vrsta_analitike va
                        ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
                    WHERE nkva.fk_nk_stavka_naloga_za_knjizenje_id = s.fk_nk_stavka_naloga_za_knjizenje_id
            ";
        }

        $branches[] = self::subanalitikaMatchBranch($schema);

        if (! empty($ctx['has_fd_ur_analitika'])) {
            $branches[] = "
                    SELECT
                        va.naziv,
                        va.pp_vrsta_analitike_id,
                        pv.vrednost,
                        pv.opis,
                        2 AS src_rank,
                        CASE WHEN LOWER(va.naziv) LIKE N'%projekat%' THEN 0 ELSE 1 END
                    FROM {$schema}fd_ur ur_a
                    INNER JOIN {$schema}fd_ur_vrednost_analitike uva
                        ON uva.fd_ur_id = ur_a.fd_ur_id
                    INNER JOIN {$schema}pp_vrednost_analitike pv
                        ON pv.pp_vrednost_analitike_id = uva.pp_vrednost_analitike_id
                    INNER JOIN {$schema}pp_vrsta_analitike va
                        ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
                    WHERE ur_a.pp_poslovni_partner_id = s.pp_poslovni_partner_id
                      AND COALESCE(s.broj_dokumenta, '') <> ''
                      AND CAST(COALESCE(ur_a.broj_dokumenta, '') AS NVARCHAR(255))
                          = CAST(s.broj_dokumenta AS NVARCHAR(255))
            ";
        }

        if (! empty($ctx['has_fd_ir_analitika'])) {
            $branches[] = "
                    SELECT
                        va.naziv,
                        va.pp_vrsta_analitike_id,
                        pv.vrednost,
                        pv.opis,
                        2 AS src_rank,
                        CASE WHEN LOWER(va.naziv) LIKE N'%projekat%' THEN 0 ELSE 1 END
                    FROM {$schema}fd_ir ir_a
                    INNER JOIN {$schema}fd_ir_vrednost_analitike iva
                        ON iva.fd_ir_id = ir_a.fd_ir_id
                    INNER JOIN {$schema}pp_vrednost_analitike pv
                        ON pv.pp_vrednost_analitike_id = iva.pp_vrednost_analitike_id
                    INNER JOIN {$schema}pp_vrsta_analitike va
                        ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
                    WHERE ir_a.pp_poslovni_partner_id = s.pp_poslovni_partner_id
                      AND COALESCE(s.broj_dokumenta, '') <> ''
                      AND CAST(COALESCE(ir_a.broj_dokumenta, '') AS NVARCHAR(255))
                          = CAST(s.broj_dokumenta AS NVARCHAR(255))
            ";
        }

        // Projekat na stavci knjiženja (OJ) — često NULL; ostaje kao rezerva.
        $branches[] = "
                    SELECT
                        N'projekat (OJ stavka)' AS vrsta_analitike,
                        CAST(NULL AS INT) AS pp_vrsta_analitike_id,
                        COALESCE(CAST(o.pp_organizaciona_jedinica_id AS NVARCHAR(50)), '') AS vrednost_analitike,
                        o.naziv AS opis_analitike,
                        3 AS src_rank,
                        0 AS tip_rank
                    WHERE s.pp_organizaciona_jedinica_id IS NOT NULL
                      AND NULLIF(LTRIM(RTRIM(COALESCE(o.naziv, ''))), '') IS NOT NULL
        ";

        $union = implode("\n                    UNION ALL\n", $branches);

        return "
            OUTER APPLY (
                SELECT TOP 1
                    z.vrsta_analitike,
                    z.pp_vrsta_analitike_id,
                    z.vrednost_analitike,
                    z.opis_analitike
                FROM (
                    {$union}
                ) z
                ORDER BY z.src_rank, z.tip_rank, z.vrsta_analitike
            ) anal
        ";
    }

    private static function projekatApplySql(string $schema): string
    {
        return "
            OUTER APPLY (
                SELECT TOP 1
                    z.projekat_naziv,
                    z.projekat_izvor
                FROM (
                    SELECT
                        oj_u.naziv AS projekat_naziv,
                        'fd_ur' AS projekat_izvor,
                        0 AS src_rank
                    FROM {$schema}fd_ur ur_p
                    LEFT JOIN {$schema}pp_organizaciona_jedinica oj_u
                        ON oj_u.pp_organizaciona_jedinica_id = ur_p.pp_organizaciona_jedinica_id
                    WHERE ur_p.pp_poslovni_partner_id = s.pp_poslovni_partner_id
                      AND COALESCE(s.broj_dokumenta, '') <> ''
                      AND CAST(COALESCE(ur_p.broj_dokumenta, '') AS NVARCHAR(255))
                          = CAST(s.broj_dokumenta AS NVARCHAR(255))
                      AND NULLIF(LTRIM(RTRIM(COALESCE(oj_u.naziv, ''))), '') IS NOT NULL

                    UNION ALL

                    SELECT
                        oj_i.naziv,
                        'fd_ir',
                        1
                    FROM {$schema}fd_ir ir_p
                    LEFT JOIN {$schema}pp_organizaciona_jedinica oj_i
                        ON oj_i.pp_organizaciona_jedinica_id = ir_p.pp_organizaciona_jedinica_id
                    WHERE ir_p.pp_poslovni_partner_id = s.pp_poslovni_partner_id
                      AND COALESCE(s.broj_dokumenta, '') <> ''
                      AND CAST(COALESCE(ir_p.broj_dokumenta, '') AS NVARCHAR(255))
                          = CAST(s.broj_dokumenta AS NVARCHAR(255))
                      AND NULLIF(LTRIM(RTRIM(COALESCE(oj_i.naziv, ''))), '') IS NOT NULL
                ) z
                ORDER BY z.src_rank
            ) proj
        ";
    }

    private static function subanalitikaMatchBranch(string $schema): string
    {
        return "
                    SELECT
                        va.naziv AS vrsta_analitike,
                        va.pp_vrsta_analitike_id,
                        pv.vrednost AS vrednost_analitike,
                        pv.opis AS opis_analitike,
                        1 AS src_rank,
                        CASE WHEN LOWER(va.naziv) LIKE N'%projekat%' THEN 0 ELSE 1 END AS tip_rank
                    FROM {$schema}pp_vrednost_analitike pv
                    INNER JOIN {$schema}pp_vrsta_analitike va
                        ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
                    WHERE NULLIF(LTRIM(RTRIM(COALESCE(s.subanalitika, ''))), '') IS NOT NULL
                      AND (
                          LTRIM(RTRIM(CAST(pv.vrednost AS NVARCHAR(255))))
                              = LTRIM(RTRIM(CAST(s.subanalitika AS NVARCHAR(255))))
                          OR LTRIM(RTRIM(CAST(pv.opis AS NVARCHAR(255))))
                              = LTRIM(RTRIM(CAST(s.subanalitika AS NVARCHAR(255))))
                          OR (
                              TRY_CAST(LTRIM(RTRIM(s.subanalitika)) AS INT) IS NOT NULL
                              AND pv.pp_vrednost_analitike_id = TRY_CAST(LTRIM(RTRIM(s.subanalitika)) AS INT)
                          )
                      )
        ";
    }

    private static function stavkaMatchSql(string $sAlias, string $fAlias): string
    {
        return "
            (
                NULLIF(LTRIM(RTRIM({$sAlias}.subanalitika)), '') IS NOT NULL
                AND CAST({$fAlias}.artikal_id AS NVARCHAR(50)) = LTRIM(RTRIM({$sAlias}.subanalitika))
            )
            OR LTRIM(RTRIM(COALESCE({$sAlias}.opis, ''))) = LTRIM(RTRIM(COALESCE({$fAlias}.naziv_artikla, '')))
            OR (
                LEN(LTRIM(RTRIM(COALESCE({$fAlias}.naziv_artikla, '')))) >= 3
                AND {$sAlias}.opis LIKE '%' + {$fAlias}.naziv_artikla + '%'
            )
        ";
    }

    public static function selectColumns(?string $schema = null, ?string $conn = null): string
    {
        if ($schema !== null) {
            return self::queryParts($schema, $conn)['select'];
        }

        return self::buildSelectColumns(false);
    }

    private static function buildSelectColumns(bool $hasAnalitika): string
    {
        $analitika = $hasAnalitika
            ? "
                    anal.vrsta_analitike,
                    anal.vrednost_analitike,
                    anal.opis_analitike,"
            : '';

        $projekatFromAnalitika = $hasAnalitika
            ? "NULLIF(CASE WHEN LOWER(COALESCE(anal.vrsta_analitike, '')) LIKE N'%projekat%' THEN anal.opis_analitike END, ''),"
            : '';

        return "
                    art.artikal_id,
                    art.naziv_artikla AS naziv_artikla_psit,
                    art.jedinica_mere AS jedinica_mere_psit,
                    art.kolicina AS kolicina_psit,
                    art.izvor AS artikal_izvor,
                    {$analitika}
                    COALESCE(
                        {$projekatFromAnalitika}
                        NULLIF(o.naziv, ''),
                        NULLIF(proj.projekat_naziv, '')
                    ) AS projekat,
                    proj.projekat_izvor AS projekat_izvor,
                    o.naziv AS organizaciona_jedinica,
        ";
    }

    /** @return list<string> */
    public static function tableColumns(string $conn, string $table): array
    {
        $cacheKey = $conn . ':' . strtolower($table);
        if (isset(self::$tableColumnsCache[$cacheKey])) {
            return self::$tableColumnsCache[$cacheKey];
        }

        try {
            $rows = DB::connection($conn)->select('
                SELECT COLUMN_NAME
                FROM INFORMATION_SCHEMA.COLUMNS
                WHERE TABLE_SCHEMA = ?
                  AND TABLE_NAME = ?
            ', ['dbo', $table]);
        } catch (\Throwable) {
            self::$tableColumnsCache[$cacheKey] = [];

            return [];
        }

        self::$tableColumnsCache[$cacheKey] = collect($rows)
            ->map(fn ($r) => strtolower((string) ($r->COLUMN_NAME ?? '')))
            ->filter()
            ->values()
            ->all();

        return self::$tableColumnsCache[$cacheKey];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<mixed>  $params
     * @param  array<string, mixed>  $analitikaCtx
     * @return list<string>
     */
    public static function artikalWhereClauses(
        array $filters,
        array &$params,
        bool $hasAnalitika = false,
        string $schema = '',
        array $analitikaCtx = []
    ): array {
        $where = [];

        if ($hasAnalitika && ! empty($filters['vrsta_analitike'])) {
            $term = '%' . $filters['vrsta_analitike'] . '%';
            // Koristi vec izracunatu analitiku iz OUTER APPLY umesto dodatnih EXISTS
            // podupita po svakoj stavci, jer oni lako izazovu 504 na vecim skupovima.
            $where[] = '(anal.vrsta_analitike LIKE ? OR o.naziv LIKE ?)';
            $params[] = $term;
            $params[] = $term;
        }

        if (! empty($filters['subanalitika'])) {
            $term = '%' . $filters['subanalitika'] . '%';
            if ($hasAnalitika) {
                $where[] = '(
                    anal.vrednost_analitike LIKE ?
                    OR anal.opis_analitike LIKE ?
                    OR s.subanalitika LIKE ?
                    OR o.naziv LIKE ?
                )';
                $params[] = $term;
                $params[] = $term;
                $params[] = $term;
                $params[] = $term;
            } else {
                $where[] = '(s.subanalitika LIKE ? OR o.naziv LIKE ?)';
                $params[] = $term;
                $params[] = $term;
            }
        }

        if (! empty($filters['sifra_artikla'])) {
            $term = '%' . $filters['sifra_artikla'] . '%';
            $where[] = '(
                s.subanalitika LIKE ?
                OR ' . self::invoiceLineExistsSql($schema, 'CAST(fx.artikal_id AS NVARCHAR(50)) LIKE ?') . '
            )';
            $params[] = $term;
            $params[] = $term;
        }

        if (! empty($filters['naziv_artikla'])) {
            $term = '%' . $filters['naziv_artikla'] . '%';
            $where[] = '(s.opis LIKE ? OR ' . self::invoiceLineExistsSql($schema, 'fx.naziv_artikla LIKE ?') . ')';
            $params[] = $term;
            $params[] = $term;
        }

        if (! empty($filters['jedinica_mere'])) {
            $jm = strtoupper(trim((string) $filters['jedinica_mere']));
            $where[] = '(
                s.opis LIKE ?
                OR s.opis LIKE ?
                OR s.opis LIKE ?
                OR s.opis LIKE ?
                OR ' . self::invoiceLineExistsSql($schema, 'fx.jedinica_mere LIKE ?') . '
            )';
            $params[] = '%' . $jm . '%';
            $params[] = '%/' . $jm . '/%';
            $params[] = '%/' . strtolower($jm) . '/%';
            $params[] = '% ' . $jm . '%';
            $params[] = '%' . $jm . '%';
        }

        if (isset($filters['kolicina']) && $filters['kolicina'] !== '' && $filters['kolicina'] !== null) {
            $where[] = self::invoiceLineExistsSql($schema, 'fx.kolicina = ?');
            $params[] = (float) $filters['kolicina'];
        }

        return $where;
    }

    /**
     * @param  list<mixed>  $params
     * @return list<string>
     */
    public static function projekatWhereClauses(array $filters, array &$params, bool $hasAnalitika = false, string $schema = ''): array
    {
        if (empty($filters['oj'])) {
            return [];
        }

        $term = '%' . $filters['oj'] . '%';
        $parts = ['o.naziv LIKE ?'];
        $params[] = $term;

        if ($schema !== '') {
            $parts[] = "EXISTS (
                SELECT 1
                FROM {$schema}fd_ur ur_oj
                LEFT JOIN {$schema}pp_organizaciona_jedinica oj_u
                    ON oj_u.pp_organizaciona_jedinica_id = ur_oj.pp_organizaciona_jedinica_id
                WHERE ur_oj.pp_poslovni_partner_id = s.pp_poslovni_partner_id
                  AND COALESCE(s.broj_dokumenta, '') <> ''
                  AND CAST(COALESCE(ur_oj.broj_dokumenta, '') AS NVARCHAR(255)) = CAST(s.broj_dokumenta AS NVARCHAR(255))
                  AND oj_u.naziv LIKE ?
            )";
            $params[] = $term;

            $parts[] = "EXISTS (
                SELECT 1
                FROM {$schema}fd_ir ir_oj
                LEFT JOIN {$schema}pp_organizaciona_jedinica oj_i
                    ON oj_i.pp_organizaciona_jedinica_id = ir_oj.pp_organizaciona_jedinica_id
                WHERE ir_oj.pp_poslovni_partner_id = s.pp_poslovni_partner_id
                  AND COALESCE(s.broj_dokumenta, '') <> ''
                  AND CAST(COALESCE(ir_oj.broj_dokumenta, '') AS NVARCHAR(255)) = CAST(s.broj_dokumenta AS NVARCHAR(255))
                  AND oj_i.naziv LIKE ?
            )";
            $params[] = $term;
        }

        return ['(' . implode(' OR ', $parts) . ')'];
    }

    /**
     * Brzi filter za slucaj kada korisnik trazi projekat preko analitike projekta.
     * Oslanja se na vec izracunate kolone iz OUTER APPLY (`anal` i `proj`) umesto
     * dodatnih EXISTS podupita nad velikim PS.IT tabelama.
     *
     * @param  array<string, mixed>  $filters
     * @param  list<mixed>  $params
     * @return list<string>
     */
    public static function projectAnalitikaWhereClauses(array $filters, array &$params): array
    {
        $vrsta = trim((string) ($filters['vrsta_analitike'] ?? ''));
        $subanalitika = trim((string) ($filters['subanalitika'] ?? ''));
        $oj = trim((string) ($filters['oj'] ?? ''));

        if ($vrsta === '' || $subanalitika === '') {
            return [];
        }

        $clauses = [];

        $clauses[] = "LOWER(COALESCE(anal.vrsta_analitike, '')) LIKE ?";
        $params[] = '%' . mb_strtolower($vrsta) . '%';

        $projectTerm = '%' . $subanalitika . '%';
        $clauses[] = "(
            anal.vrednost_analitike LIKE ?
            OR anal.opis_analitike LIKE ?
            OR s.subanalitika LIKE ?
            OR COALESCE(
                NULLIF(CASE WHEN LOWER(COALESCE(anal.vrsta_analitike, '')) LIKE N'%projekat%' THEN anal.opis_analitike END, ''),
                NULLIF(o.naziv, ''),
                NULLIF(proj.projekat_naziv, '')
            ) LIKE ?
        )";
        $params[] = $projectTerm;
        $params[] = $projectTerm;
        $params[] = $projectTerm;
        $params[] = $projectTerm;

        if ($oj !== '') {
            $ojTerm = '%' . $oj . '%';
            $clauses[] = "COALESCE(
                NULLIF(CASE WHEN LOWER(COALESCE(anal.vrsta_analitike, '')) LIKE N'%projekat%' THEN anal.opis_analitike END, ''),
                NULLIF(o.naziv, ''),
                NULLIF(proj.projekat_naziv, '')
            ) LIKE ?";
            $params[] = $ojTerm;
        }

        return $clauses;
    }

    private static function invoiceLineExistsSql(string $schema, string $extraCondition): string
    {
        $irMatch = self::stavkaMatchSql('s', 'fis');
        $urMatch = self::stavkaMatchSql('s', 'fus');

        return "EXISTS (
            SELECT 1
            FROM (
                SELECT fis.artikal_id, fis.naziv_artikla, fis.jedinica_mere, fis.kolicina
                FROM {$schema}fd_ir ir
                INNER JOIN {$schema}fd_ir_stavka fis ON fis.fd_ir_id = ir.fd_ir_id
                WHERE ir.pp_poslovni_partner_id = s.pp_poslovni_partner_id
                  AND COALESCE(s.broj_dokumenta, '') <> ''
                  AND CAST(COALESCE(ir.broj_dokumenta, '') AS NVARCHAR(255)) = CAST(s.broj_dokumenta AS NVARCHAR(255))
                  AND ({$irMatch})
                UNION ALL
                SELECT fus.artikal_id, fus.naziv_artikla, fus.jedinica_mere, fus.kolicina
                FROM {$schema}fd_ur ur
                INNER JOIN {$schema}fd_ur_stavka fus ON fus.fd_ur_id = ur.fd_ur_id
                WHERE ur.pp_poslovni_partner_id = s.pp_poslovni_partner_id
                  AND COALESCE(s.broj_dokumenta, '') <> ''
                  AND CAST(COALESCE(ur.broj_dokumenta, '') AS NVARCHAR(255)) = CAST(s.broj_dokumenta AS NVARCHAR(255))
                  AND ({$urMatch})
            ) fx
            WHERE {$extraCondition}
        )";
    }
}
