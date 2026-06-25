<?php

namespace App\Support;

/**
 * Spajanje stavki knjiženja sa stavkama fakture (fd_ir_stavka / fd_ur_stavka).
 */
class PsitKontoStavkaArtikalSql
{
    /**
     * FROM + JOIN deo upita (bez WHERE).
     */
    public static function fromSql(string $schema): string
    {
        $matchSql = self::stavkaMatchSql('s', 'fis');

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
                      AND CAST(COALESCE(ir.broj_dokumenta, ir.broj, '') AS NVARCHAR(255))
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
                      AND CAST(COALESCE(ur.broj_dokumenta, ur.broj, '') AS NVARCHAR(255))
                          = CAST(s.broj_dokumenta AS NVARCHAR(255))
                      AND (" . self::stavkaMatchSql('s', 'fus') . ")
                ) x
                ORDER BY x.match_rank, x.artikal_id
            ) art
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

    public static function selectColumns(): string
    {
        return "
                    art.artikal_id,
                    art.naziv_artikla AS naziv_artikla_psit,
                    art.jedinica_mere AS jedinica_mere_psit,
                    art.kolicina AS kolicina_psit,
                    art.izvor AS artikal_izvor
        ";
    }

    /**
     * @param  array<string, mixed>  $filters
     * @param  list<mixed>  $params
     * @return list<string>
     */
    public static function artikalWhereClauses(array $filters, array &$params): array
    {
        $where = [];

        if (! empty($filters['sifra_artikla'])) {
            $term = '%' . $filters['sifra_artikla'] . '%';
            $where[] = '(
                s.subanalitika LIKE ?
                OR CAST(art.artikal_id AS NVARCHAR(50)) LIKE ?
            )';
            $params[] = $term;
            $params[] = $term;
        }

        if (! empty($filters['naziv_artikla'])) {
            $term = '%' . $filters['naziv_artikla'] . '%';
            $where[] = '(art.naziv_artikla LIKE ? OR s.opis LIKE ?)';
            $params[] = $term;
            $params[] = $term;
        }

        if (! empty($filters['jedinica_mere'])) {
            $jm = strtoupper(trim((string) $filters['jedinica_mere']));
            $where[] = '(
                art.jedinica_mere LIKE ?
                OR s.opis LIKE ?
                OR s.opis LIKE ?
                OR s.opis LIKE ?
            )';
            $params[] = '%' . $jm . '%';
            $params[] = '%/' . $jm . '/%';
            $params[] = '%/' . strtolower($jm) . '/%';
            $params[] = '% ' . $jm . '%';
        }

        if (isset($filters['kolicina']) && $filters['kolicina'] !== '' && $filters['kolicina'] !== null) {
            $where[] = 'art.kolicina = ?';
            $params[] = (float) $filters['kolicina'];
        }

        return $where;
    }
}
