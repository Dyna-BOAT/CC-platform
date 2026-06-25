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
