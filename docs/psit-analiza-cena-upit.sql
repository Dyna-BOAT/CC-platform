-- PS.IT analiza cena / fakturisanih stavki
-- Korak 1: pronađi tačnu tabelu stavki i kolone u tvojoj PS.IT bazi.

SELECT
    c.TABLE_NAME,
    c.COLUMN_NAME,
    c.DATA_TYPE
FROM INFORMATION_SCHEMA.COLUMNS c
WHERE c.TABLE_SCHEMA = 'dbo'
  AND (
      c.TABLE_NAME LIKE '%fd_ur%'
      OR c.TABLE_NAME LIKE '%stavk%'
      OR c.TABLE_NAME LIKE '%artik%'
      OR c.TABLE_NAME LIKE '%roba%'
  )
  AND (
      c.COLUMN_NAME LIKE '%artik%'
      OR c.COLUMN_NAME LIKE '%sifra%'
      OR c.COLUMN_NAME LIKE '%naziv%'
      OR c.COLUMN_NAME LIKE '%kolic%'
      OR c.COLUMN_NAME LIKE '%jedin%'
      OR c.COLUMN_NAME LIKE '%partner%'
      OR c.COLUMN_NAME LIKE '%promet%'
      OR c.COLUMN_NAME LIKE '%plac%'
      OR c.COLUMN_NAME LIKE '%pdv%'
      OR c.COLUMN_NAME LIKE '%iznos%'
      OR c.COLUMN_NAME LIKE '%osnov%'
      OR c.COLUMN_NAME LIKE '%dokument%'
  )
ORDER BY c.TABLE_NAME, c.COLUMN_NAME;


-- Korak 2: kada potvrdiš stvarna imena tabela, koristi ovaj glavni upit.
-- Najčešći scenario je:
--   fd_ur          = zaglavlje ulazne fakture
--   fd_ur_stavka   = stavke fakture
--   pp_poslovni_partner = partner
--   pp_organizaciona_jedinica = projekat / OJ
--
-- AKO SU IMENA U TVOM PS.IT-u DRUGAČIJA:
-- zameni sledeće identifikatore:
--   dbo.fd_ur_stavka
--   st.fd_ur_id
--   st.sifra_artikla
--   st.naziv_artikla
--   st.kolicina
--   st.jedinica_mere
--   st.iznos_bez_pdv
--   st.iznos_sa_pdv
--   p.sifra
--   u.broj_dokumenta
--   u.datum_racuna
--   u.datum_isporuke
--   u.rok_placanja

SELECT
    st.sifra_artikla                          AS [šifra artikla],
    st.naziv_artikla                          AS [naziv artikla],
    SUM(COALESCE(st.kolicina, 0))            AS [suma(količina)],
    st.jedinica_mere                          AS [jed. mere],
    p.sifra                                   AS [šifra poslovnog partnera],
    p.naziv                                   AS [naziv poslovnog partnera],
    u.broj_dokumenta                          AS [broj dokumenta],
    u.rok_placanja                            AS [rok plaćanja],
    u.datum_racuna                            AS [datum izdavanja],
    u.datum_isporuke                          AS [datum prometa],
    SUM(COALESCE(st.iznos_bez_pdv, 0))        AS [Suma(faktrisano bez pdv)],
    SUM(COALESCE(st.iznos_sa_pdv, 0))         AS [Suma(faktrisano sa pdv)],
    oj.naziv                                  AS [projekat]
FROM dbo.fd_ur u
LEFT JOIN dbo.fd_ur_stavka st
    ON st.fd_ur_id = u.fd_ur_id
LEFT JOIN dbo.pp_poslovni_partner p
    ON p.pp_poslovni_partner_id = u.pp_poslovni_partner_id
LEFT JOIN dbo.pp_organizaciona_jedinica oj
    ON oj.pp_organizaciona_jedinica_id = u.pp_organizaciona_jedinica_id
WHERE 1 = 1
  -- opciono:
  -- AND YEAR(u.datum_racuna) = 2026
  -- AND p.naziv LIKE '%KARIN KOMERC%'
  -- AND oj.sifra = '114'
GROUP BY
    st.sifra_artikla,
    st.naziv_artikla,
    st.jedinica_mere,
    p.sifra,
    p.naziv,
    u.broj_dokumenta,
    u.rok_placanja,
    u.datum_racuna,
    u.datum_isporuke,
    oj.naziv
ORDER BY
    u.datum_racuna DESC,
    p.naziv,
    st.naziv_artikla;


-- Korak 3: ako želiš baš 1 red kao u primeru, bez grupisanja po više dokumenata,
-- filtriraj po konkretnom dokumentu:
--
-- AND u.broj_dokumenta = '424'
--
-- ili po artiklu:
--
-- AND st.sifra_artikla = 'MAT089'


-- =============================================================================
-- pp_vrsta_analitike — tip subanalitike (projekat, vozila, lpa, …)
-- =============================================================================
-- Vrednost na stavci je u s.subanalitika; TIP određuje konto (fk_kp_konto).

-- 1) Kolone na kontu i stavci koje se odnose na analitiku
SELECT c.TABLE_NAME, c.COLUMN_NAME, c.DATA_TYPE
FROM INFORMATION_SCHEMA.COLUMNS c
WHERE c.TABLE_SCHEMA = 'dbo'
  AND c.TABLE_NAME IN (
      'fk_kp_konto',
      'fk_nk_stavka_naloga_za_knjizenje',
      'fk_nk_nalog_za_knjizenje'
  )
  AND (
      c.COLUMN_NAME LIKE '%analit%'
      OR c.COLUMN_NAME LIKE '%preduz%'
  )
ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION;

-- 2) Tabele šifarnika vrednosti analitike (pp_analitika, md_analitika, …)
SELECT c.TABLE_NAME, c.COLUMN_NAME, c.DATA_TYPE
FROM INFORMATION_SCHEMA.COLUMNS c
WHERE c.TABLE_SCHEMA = 'dbo'
  AND (
      c.TABLE_NAME LIKE '%analit%'
      OR c.TABLE_NAME LIKE '%subanalit%'
  )
  AND c.TABLE_NAME NOT IN ('pp_vrsta_analitike')
ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION;

-- 3) Primer: stavka + tip subanalitike sa konta + vrednost
SELECT TOP 30
    s.broj_dokumenta,
    k.broj                          AS konto_broj,
    va.naziv                        AS vrsta_analitike,
    s.subanalitika                  AS vrednost_subanalitike,
    s.opis,
    o.naziv                         AS organizaciona_jedinica
FROM dbo.fk_nk_stavka_naloga_za_knjizenje s
LEFT JOIN dbo.fk_kp_konto k
    ON k.fk_kp_konto_id = s.fk_kp_konto_id
LEFT JOIN dbo.pp_vrsta_analitike va
    ON va.pp_vrsta_analitike_id = k.pp_vrsta_analitike_id
LEFT JOIN dbo.pp_organizaciona_jedinica o
    ON o.pp_organizaciona_jedinica_id = s.pp_organizaciona_jedinica_id
WHERE s.subanalitika IS NOT NULL
  AND LTRIM(RTRIM(s.subanalitika)) <> ''
ORDER BY s.datum_promene DESC;

-- Napomena: pp_vrsta_analitike je po preduzeću (cp_preduzece_id).
-- Isti tip „projekat” ima različit ID po preduzeću (npr. 5, 10, 11, 24).

-- =============================================================================
-- Pravi model analitike na stavci knjiženja (potvrđeno u mAS2)
-- =============================================================================
-- fk_nk_vrednost_analitike  → veza stavka ↔ pp_vrednost_analitike
-- pp_vrednost_analitike      → vrednost + opis, pp_vrsta_analitike_id
-- pp_vrsta_analitike         → tip (projekat, vozila, lpa, …)

SELECT TOP 30
    s.broj_dokumenta,
    k.broj                          AS konto_broj,
    va.naziv                        AS vrsta_analitike,
    pv.vrednost                     AS vrednost_analitike,
    pv.opis                         AS naziv_analitike,
    s.subanalitika                  AS subanalitika_na_stavci,
    s.opis,
    o.naziv                         AS organizaciona_jedinica
FROM dbo.fk_nk_stavka_naloga_za_knjizenje s
INNER JOIN dbo.fk_nk_vrednost_analitike nkva
    ON nkva.fk_nk_stavka_naloga_za_knjizenje_id = s.fk_nk_stavka_naloga_za_knjizenje_id
INNER JOIN dbo.pp_vrednost_analitike pv
    ON pv.pp_vrednost_analitike_id = nkva.pp_vrednost_analitike_id
INNER JOIN dbo.pp_vrsta_analitike va
    ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
LEFT JOIN dbo.fk_kp_konto k
    ON k.fk_kp_konto_id = s.fk_kp_konto_id
LEFT JOIN dbo.pp_organizaciona_jedinica o
    ON o.pp_organizaciona_jedinica_id = s.pp_organizaciona_jedinica_id
WHERE s.broj_dokumenta IS NOT NULL
ORDER BY s.datum_promene DESC;

-- Više analitika po jednoj stavci (npr. projekat + vozilo):
SELECT
    s.fk_nk_stavka_naloga_za_knjizenje_id,
    s.broj_dokumenta,
    va.naziv        AS vrsta,
    pv.vrednost,
    pv.opis
FROM dbo.fk_nk_stavka_naloga_za_knjizenje s
INNER JOIN dbo.fk_nk_vrednost_analitike nkva
    ON nkva.fk_nk_stavka_naloga_za_knjizenje_id = s.fk_nk_stavka_naloga_za_knjizenje_id
INNER JOIN dbo.pp_vrednost_analitike pv
    ON pv.pp_vrednost_analitike_id = nkva.pp_vrednost_analitike_id
INNER JOIN dbo.pp_vrsta_analitike va
    ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
WHERE s.broj_dokumenta = '424'   -- zameni konkretnim brojem
ORDER BY s.rb, va.naziv;

-- Ako gornji upit vrati 0 redova za konkretan dokument, proveri da li TE stavke
-- imaju analitiku (tabela ima ~162k redova ukupno, ali ne svaka stavka):

SELECT
    COUNT(DISTINCT s.fk_nk_stavka_naloga_za_knjizenje_id) AS ukupno_stavki,
    COUNT(DISTINCT nkva.fk_nk_stavka_naloga_za_knjizenje_id) AS stavki_sa_analitikom,
    COUNT(DISTINCT CASE WHEN o.naziv IS NOT NULL THEN s.fk_nk_stavka_naloga_za_knjizenje_id END) AS stavki_sa_oj
FROM dbo.fk_nk_stavka_naloga_za_knjizenje s
LEFT JOIN dbo.fk_nk_vrednost_analitike nkva
    ON nkva.fk_nk_stavka_naloga_za_knjizenje_id = s.fk_nk_stavka_naloga_za_knjizenje_id
LEFT JOIN dbo.pp_organizaciona_jedinica o
    ON o.pp_organizaciona_jedinica_id = s.pp_organizaciona_jedinica_id
WHERE s.broj_dokumenta = '424';

-- Sve analitike na stavkama dokumenta 424 (ako postoje):
SELECT
    s.rb,
    s.opis,
    va.naziv        AS vrsta,
    pv.vrednost,
    pv.opis         AS naziv_analitike,
    o.naziv         AS projekat_oj
FROM dbo.fk_nk_stavka_naloga_za_knjizenje s
LEFT JOIN dbo.fk_nk_vrednost_analitike nkva
    ON nkva.fk_nk_stavka_naloga_za_knjizenje_id = s.fk_nk_stavka_naloga_za_knjizenje_id
LEFT JOIN dbo.pp_vrednost_analitike pv
    ON pv.pp_vrednost_analitike_id = nkva.pp_vrednost_analitike_id
LEFT JOIN dbo.pp_vrsta_analitike va
    ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
LEFT JOIN dbo.pp_organizaciona_jedinica o
    ON o.pp_organizaciona_jedinica_id = s.pp_organizaciona_jedinica_id
WHERE s.broj_dokumenta = '424'
ORDER BY s.rb, va.naziv;

-- Koje vrste analitike postoje u sistemu (broj veza):
SELECT TOP 20
    va.naziv,
    COUNT(*) AS broj_veza
FROM dbo.fk_nk_vrednost_analitike nkva
INNER JOIN dbo.pp_vrednost_analitike pv
    ON pv.pp_vrednost_analitike_id = nkva.pp_vrednost_analitike_id
INNER JOIN dbo.pp_vrsta_analitike va
    ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
GROUP BY va.naziv
ORDER BY COUNT(*) DESC;

-- Projekat na stavci knjiženja je često NULL — traži na zaglavlju fakture:
SELECT
    ur.broj_dokumenta,
    p.naziv             AS partner,
    oj.naziv            AS projekat_na_fakturi,
    oj.sifra            AS oj_sifra
FROM dbo.fd_ur ur
LEFT JOIN dbo.pp_poslovni_partner p
    ON p.pp_poslovni_partner_id = ur.pp_poslovni_partner_id
LEFT JOIN dbo.pp_organizaciona_jedinica oj
    ON oj.pp_organizaciona_jedinica_id = ur.pp_organizaciona_jedinica_id
WHERE ur.broj_dokumenta = '424';

-- I analitika tipa „projekat” na stavkama knjiženja (ako postoji):
SELECT s.rb, va.naziv, pv.vrednost, pv.opis
FROM dbo.fk_nk_stavka_naloga_za_knjizenje s
INNER JOIN dbo.fk_nk_vrednost_analitike nkva
    ON nkva.fk_nk_stavka_naloga_za_knjizenje_id = s.fk_nk_stavka_naloga_za_knjizenje_id
INNER JOIN dbo.pp_vrednost_analitike pv ON pv.pp_vrednost_analitike_id = nkva.pp_vrednost_analitike_id
INNER JOIN dbo.pp_vrsta_analitike va ON va.pp_vrsta_analitike_id = pv.pp_vrsta_analitike_id
WHERE s.broj_dokumenta = '424'
  AND LOWER(va.naziv) LIKE '%projekat%';

-- Kompletan izveštaj analize cena (bez fk_nk_vrednost_analitike):
SELECT
    fus.artikal_id,
    fus.naziv_artikla,
    fus.kolicina,
    fus.jedinica_mere,
    p.sifra             AS sifra_partnera,
    p.naziv             AS naziv_partnera,
    ur.broj_dokumenta,
    ur.rok_placanja,
    ur.datum_racuna,
    ur.datum_isporuke,
    oj.naziv            AS projekat
FROM dbo.fd_ur ur
INNER JOIN dbo.fd_ur_stavka fus ON fus.fd_ur_id = ur.fd_ur_id
LEFT JOIN dbo.pp_poslovni_partner p ON p.pp_poslovni_partner_id = ur.pp_poslovni_partner_id
LEFT JOIN dbo.pp_organizaciona_jedinica oj ON oj.pp_organizaciona_jedinica_id = ur.pp_organizaciona_jedinica_id
WHERE ur.broj_dokumenta = '424';
