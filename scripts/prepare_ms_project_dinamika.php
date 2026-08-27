<?php
/**
 * Pretvara MS Project copy-paste / TSV u CSV za import dinamike.
 *
 * Podržani ulazi:
 * 1) TSV sa kolonama: Task name | Duration | Start | Finish | Predecessors | Successors
 * 2) Stari MS Project "slepjeni" export (scripts/ms_project_raw.txt)
 *
 * Pokretanje:
 *   php scripts/prepare_ms_project_dinamika.php [ulaz.tsv|txt] [izlaz.csv]
 *
 * Primer (Fenix):
 *   php scripts/prepare_ms_project_dinamika.php tmp/fenix_ms_project_paste.tsv storage/app/dinamika/fenix_dinamika_import.csv
 *
 * Šifre / WBS (TSV / predmer grupe):
 *   - Uzimaju se iz prefiksa naziva zadatka pre "-" ili razmaka (npr. 1.3, 00, 3.1.1, 06.1, 8)
 *   - NE inventarišu se katalog šifre tipa 2.0.0 / 19.1.1
 *   - Faze bez prefiksa (ZEMLJANI RADOVI (1,faza)...) nasleđuju roditeljski WBS
 * Datumi: MS Project "Wed 01/07/26" = DD/MM/YY → 1.7.2026
 */

$inputFile = $argv[1] ?? __DIR__ . '/ms_project_raw.txt';
$outputFile = $argv[2] ?? dirname(__DIR__) . '/storage/app/dinamika/dinamika_import_priprema.csv';

if (!is_file($inputFile)) {
    fwrite(STDERR, "Nema ulaznog fajla: {$inputFile}\n");
    fwrite(STDERR, "Sačuvaj MS Project export (TSV ili raw) pa pokreni ponovo.\n");
    exit(1);
}

$outDir = dirname($outputFile);
if (!is_dir($outDir)) {
    mkdir($outDir, 0775, true);
}

$raw = file_get_contents($inputFile);
$raw = str_replace(["\r\n", "\r"], "\n", $raw);

/**
 * Opis bez predmer prefiksa (za napomene / MAPIRANJE).
 */
function taskLabel(string $taskName): string
{
    $name = trim($taskName);
    if (preg_match('/^(?:\d+(?:\.\d+)*)\s*[-–—]\s*(.+)$/u', $name, $m)) {
        return trim($m[1]);
    }
    if (preg_match('/^(?:\d+(?:\.\d+)*)\s+(.+)$/u', $name, $m)) {
        return trim($m[1]);
    }

    return $name;
}

/**
 * Legacy keyword map — SAMO za stari slepljeni MS Project export.
 * TSV / Fenix predmer putanja NE koristi ove inventisane katalog šifre.
 */
function mapKategorijaLegacy(string $taskName): array
{
    $n = mb_strtoupper($taskName, 'UTF-8');
    $n = str_replace(['Č', 'Ć', 'Ž', 'Š', 'Đ', '–', '—'], ['C', 'C', 'Z', 'S', 'DJ', '-', '-'], $n);

    $rules = [
        ['/OGRADA|KAPIJ/u', '1.2.7', 'Ograda'],
        ['/MOBILIZACIJA|PRIPREMNI RADOVI/u', '1.2.0', 'Formiranje i održavanje gradilišta'],
        ['/GEODETSK/u', '1.1.0', 'Geodetski radovi'],
        ['/ZEMLJANI/u', '2.0.0', 'Zemljani radovi'],
        ['/BETONSKI/u', '3.0.0', 'Betonski i AB radovi'],
    ];

    foreach ($rules as [$re, $sifra, $naziv]) {
        if (preg_match($re, $n) || preg_match($re, $taskName)) {
            return ['sifra' => $sifra, 'naziv' => $naziv, 'status' => 'legacy'];
        }
    }

    return [
        'sifra' => '0.0.0',
        'naziv' => 'Nepoznato — mapirati ručno',
        'status' => 'nemapirano',
    ];
}

function parseMsDate(?string $value): ?string
{
    if ($value === null || trim($value) === '' || trim($value) === '?') {
        return null;
    }
    $value = trim($value);

    // MS Project: "Wed 01/07/26" = DD/MM/YY (European) — never MM/DD guess for normal dates
    if (preg_match('/(?:[A-Za-z]{3}\s+)?(\d{1,2})\/(\d{1,2})\/(\d{2,4})/', $value, $m)) {
        $d = (int) $m[1];
        $mo = (int) $m[2];
        $y = (int) $m[3];
        if ($y < 100) {
            $y += 2000;
        }
        // Only swap if second number cannot be a month (invalid DD/MM → try MM/DD)
        if ($mo > 12 && $d <= 12) {
            return sprintf('%d.%d.%04d', $mo, $d, $y);
        }

        return sprintf('%d.%d.%04d', $d, $mo, $y);
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
        return sprintf('%d.%d.%04d', (int) $m[3], (int) $m[2], (int) $m[1]);
    }
    if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $value, $m)) {
        return sprintf('%d.%d.%04d', (int) $m[1], (int) $m[2], (int) $m[3]);
    }
    try {
        $dt = new DateTime($value);

        return $dt->format('j.n.Y');
    } catch (Throwable) {
        return null;
    }
}

/**
 * Predmer / WBS prefiks iz naziva zadatka.
 * Primeri: 1.3-BETONSKI → 1.3; 00-MOBILIZACIJA → 00; 03.1 HIDRO... → 03.1; 8-SPOLJNO → 8
 */
function extractWbs(string $taskName): string
{
    $name = trim($taskName);
    // Leading zeros allowed (00, 01, 02, 03.1, 04, 06.1, 07)
    if (preg_match('/^(\d+(?:\.\d+)*)\s*[-–—]/u', $name, $m)) {
        return $m[1];
    }
    // "03.1 HIDROTEHNIČKE..." — code then space (no dash)
    if (preg_match('/^(\d+(?:\.\d+)*)\s+\S/u', $name, $m)) {
        return $m[1];
    }

    return '';
}

function extractFaza(string $taskName): string
{
    if (preg_match('/\((\d+)\s*,?\s*faza\)/iu', $taskName, $m)) {
        return $m[1];
    }

    return '';
}

function looksLikeTsvHeader(string $line): bool
{
    $l = mb_strtolower($line, 'UTF-8');

    return str_contains($l, 'task name') || str_contains($l, 'opis_aktivnosti') || str_contains($l, 'duration');
}

function isSummaryTask(string $name, string $pred, string $succ): bool
{
    if ($pred !== '' || $succ !== '') {
        // Special: duplicate leaf "8-SPOLJNO..." with preds is stavka
        return false;
    }

    return (bool) (
        preg_match('/^(00-|01-|02-|03\.|04-|05-|06\.|07-|8-|PROIZVODNO|ZAVRŠETAK|ZAVRSETAK)/u', $name)
        || preg_match('/INSTALACIJE\s*$|SAOBRAĆAJNICE\s*$|SAOBRACAJNICE\s*$|GRAĐEVINSKI RADOVI\s*$|GRADEVINSKI RADOVI\s*$/u', $name)
        || preg_match('/^\d+(?:\.\d+)*-ZEMLJANI RADOVI\s*$/u', $name)
    );
}

function parseTsvSchedule(string $raw): array
{
    $lines = explode("\n", $raw);
    $rows = [];
    $headerSeen = false;
    $rowNum = 0;
    $lastPrefixedWbs = '';

    foreach ($lines as $line) {
        $line = rtrim($line, "\n");
        if (trim($line) === '' || trim($line) === '...') {
            continue;
        }
        if (preg_match('/^\s*\.{3}\s*$/', $line)) {
            continue;
        }

        $parts = preg_split("/\t+/", $line);
        if ($parts === false) {
            continue;
        }
        if (count($parts) < 4) {
            $dateTok = '(?:[A-Za-z]{3}\s+)?\d{1,2}[./]\d{1,2}[./]\d{2,4}|\d{4}-\d{2}-\d{2}';
            if (preg_match('/^(.+?)\s+(\d+\s+days?)\s+(' . $dateTok . ')\s+(' . $dateTok . ')(?:\t(.*?)(?:\t(.*))?)?$/iu', trim($line), $m)) {
                $parts = [
                    trim($m[1]),
                    trim($m[2]),
                    trim($m[3]),
                    trim($m[4]),
                    trim($m[5] ?? ''),
                    trim($m[6] ?? ''),
                ];
            } else {
                continue;
            }
        }

        $name = trim($parts[0] ?? '');
        if ($name === '') {
            continue;
        }
        if (!$headerSeen && looksLikeTsvHeader($line)) {
            $headerSeen = true;
            continue;
        }
        if (preg_match('/^task\s*name/iu', $name)) {
            $headerSeen = true;
            continue;
        }

        $duration = trim($parts[1] ?? '');
        $start = parseMsDate($parts[2] ?? null);
        $finish = parseMsDate($parts[3] ?? null);
        $pred = trim($parts[4] ?? '');
        $succ = trim($parts[5] ?? '');

        if (!$start || !$finish) {
            continue;
        }

        $rowNum++;
        $wbsFromName = extractWbs($name);
        $fazaNum = extractFaza($name);
        $label = taskLabel($name);

        if ($wbsFromName !== '') {
            $lastPrefixedWbs = $wbsFromName;
            $sifra = $wbsFromName;
            $wbsKod = $wbsFromName;
            $status = 'predmer_wbs';
        } elseif ($fazaNum !== '' && $lastPrefixedWbs !== '') {
            // Phase under parent (e.g. under 1.1-ZEMLJANI): sifra = parent, wbs = parent-fN
            $sifra = $lastPrefixedWbs;
            $wbsKod = $lastPrefixedWbs . '-f' . $fazaNum;
            $status = 'predmer_faza';
        } elseif (preg_match('/ZAVRŠETAK|ZAVRSETAK/iu', $name)) {
            $sifra = 'ZAV';
            $wbsKod = 'ZAV';
            $status = 'milestone';
        } elseif ($lastPrefixedWbs !== '') {
            $sifra = $lastPrefixedWbs;
            $wbsKod = $lastPrefixedWbs;
            $status = 'predmer_inherit';
        } else {
            // Root project row without numeric prefix
            $sifra = '0';
            $wbsKod = '0';
            $status = 'root';
        }

        $isSummary = isSummaryTask($name, $pred, $succ);
        if (!$isSummary && $pred === '' && $succ === '' && preg_match('/^8-/u', $name)) {
            $isSummary = true; // first duplicate SPOLJNO without links
        }
        $nivo = $isSummary ? 'summary' : ($fazaNum !== '' ? 'faza' : 'grupa_predmera');
        if (!$isSummary && $pred !== '' && preg_match('/^8-/u', $name)) {
            $nivo = 'stavka';
        }

        $napomeneParts = [
            'kat:' . $label,
            'map:' . $status,
            'msp_id:' . $rowNum,
            'nivo:' . $nivo,
        ];
        if ($fazaNum !== '') {
            $napomeneParts[] = 'faza:' . $fazaNum;
        }
        if ($wbsFromName !== '') {
            $napomeneParts[] = 'wbs_src:' . $wbsFromName;
        }

        $rows[] = [
            'id' => $rowNum,
            'sifra_ugovaranja' => $sifra,
            'wbs_kod' => $wbsKod,
            'sifra' => $sifra,
            'pozicija_predmera' => '',
            'opis_aktivnosti' => $name,
            'kolicina' => '',
            'jedinica_mere' => '',
            'trajanje' => $duration,
            'planirani_pocetak' => $start,
            'planirani_kraj' => $finish,
            'prethodnici' => $pred,
            'naslednici' => $succ,
            'datum_ugovaranja' => '',
            'realni_pocetak' => '',
            'realni_kraj' => '',
            'cena' => '',
            'napomene' => implode(' | ', $napomeneParts),
            'lokacija_na_objektu_opis' => 'FENIX BUS - Novi Sad',
            'lokacija_na_objektu_slika' => '',
            'lokacija_pin_x' => '',
            'lokacija_pin_y' => '',
            '_kat_status' => $status,
            '_kat_naziv' => $label,
        ];
    }

    return $rows;
}

function extractMsId(string $token): ?int
{
    if (!preg_match('/^(\d{2,4})/', $token, $m)) {
        return null;
    }
    $digits = $m[1];
    $len = strlen($digits);
    if ($len % 2 === 0) {
        $half = substr($digits, 0, $len / 2);
        if ($half === substr($digits, $len / 2)) {
            return (int) $half;
        }
    }

    return (int) $digits;
}

function parseResource(string $resource): array
{
    $resource = trim($resource);
    $kolicina = '';
    $jm = '';
    if (preg_match('/\[([\d.,\s]+)\s*([^\]]*)\]/u', $resource, $m)) {
        $kolicina = str_replace([' ', '.'], ['', ''], $m[1]);
        $kolicina = str_replace(',', '.', $kolicina);
        $jm = trim($m[2]);
        $jm = str_replace(["m'", 'm2', 'm3', 'm²', 'm³'], ['m', 'm2', 'm3', 'm2', 'm3'], $jm);
    }

    return [$kolicina, $jm];
}

function parseLegacySlepljeni(string $raw): array
{
    $raw = preg_replace('/(?=(?:\d{4})(?=[A-ZČĆŽŠĐ]))/u', "\n", $raw) ?? $raw;
    $lines = explode("\n", $raw);
    $rows = [];
    $sectionCounter = 0;
    $leafCounter = 0;

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '') {
            continue;
        }
        if (preg_match('/^IDIDTask Mode/i', $line) || preg_match('/^Page\s+\d+/i', $line)) {
            continue;
        }
        if (!preg_match_all('/[A-Z][a-z]{2}\s+\d{1,2}\/\d{1,2}\/\d{2,4}|\?/', $line, $dateMatches, PREG_OFFSET_CAPTURE)) {
            continue;
        }
        if (count($dateMatches[0]) < 2) {
            continue;
        }

        $startPos = $dateMatches[0][0][1];
        $finishPos = $dateMatches[0][1][1];
        $prefix = substr($line, 0, $startPos);
        $suffix = substr($line, $finishPos);

        if (!preg_match('/^(\d{2,4})(.*)$/u', $prefix, $pm)) {
            continue;
        }
        $id = extractMsId($pm[1]);
        if ($id === null) {
            continue;
        }
        $middle = $pm[2];
        if (!preg_match('/^(.+?)(\d+\s+days?|\d+\s+day)(.*)$/iu', $middle, $tm)) {
            continue;
        }

        $taskName = trim($tm[1]);
        $duration = trim($tm[2]);
        $predAndRest = trim($tm[3]);
        $startRaw = $dateMatches[0][0][0];
        $finishRaw = $dateMatches[0][1][0];

        $resource = '';
        if (preg_match('/\[.+$/u', $suffix, $rm)) {
            $resource = trim($rm[0]);
        } elseif (preg_match('/\[[^\]]+\]/u', $predAndRest, $rm2)) {
            $resource = trim($rm2[0]);
            $predAndRest = trim(str_replace($resource, '', $predAndRest));
        }

        $isSummary = $resource === '' && (
            preg_match('/RADOVI$/u', $taskName)
            || preg_match('/INSTALACIJE$/u', $taskName)
            || preg_match('/KONSTRUKCIJA$/u', $taskName)
            || preg_match('/SIGNALIZACIJA$/u', $taskName)
            || preg_match('/^PRIPREMNI /u', $taskName)
            || preg_match('/^ZEMLJANI /u', $taskName)
        );

        [$kolicina, $jm] = parseResource($resource);
        $planStart = parseMsDate($startRaw);
        $planEnd = parseMsDate($finishRaw);
        if (!$planStart || !$planEnd) {
            continue;
        }

        if ($isSummary) {
            $sectionCounter++;
            $leafCounter = 0;
            $fallbackSifra = "9.{$sectionCounter}.0";
        } else {
            $leafCounter++;
            $fallbackSifra = "9.{$sectionCounter}.{$leafCounter}";
        }

        $wbs = extractWbs($taskName);
        if ($wbs !== '') {
            $sifra = $wbs;
            $status = 'predmer_wbs';
            $naziv = taskLabel($taskName);
        } else {
            $kat = mapKategorijaLegacy($taskName);
            $sifra = $kat['status'] !== 'nemapirano' ? $kat['sifra'] : $fallbackSifra;
            $status = $kat['status'];
            $naziv = $kat['naziv'];
        }

        $rows[] = [
            'id' => $id,
            'sifra_ugovaranja' => $wbs !== '' ? $wbs : (string) $id,
            'wbs_kod' => $wbs !== '' ? $wbs : (string) $id,
            'sifra' => $sifra,
            'pozicija_predmera' => '',
            'opis_aktivnosti' => $taskName,
            'kolicina' => $kolicina,
            'jedinica_mere' => $jm,
            'trajanje' => $duration,
            'planirani_pocetak' => $planStart,
            'planirani_kraj' => $planEnd,
            'prethodnici' => $predAndRest,
            'naslednici' => '',
            'datum_ugovaranja' => '',
            'realni_pocetak' => '',
            'realni_kraj' => '',
            'cena' => '',
            'napomene' => 'kat:' . $naziv . ' | map:' . $status,
            'lokacija_na_objektu_opis' => '',
            'lokacija_na_objektu_slika' => '',
            'lokacija_pin_x' => '',
            'lokacija_pin_y' => '',
            '_kat_status' => $status,
            '_kat_naziv' => $naziv,
        ];
    }

    return $rows;
}

$firstLines = array_slice(array_values(array_filter(explode("\n", $raw), fn ($l) => trim($l) !== '')), 0, 3);
$isTsv = false;
foreach ($firstLines as $fl) {
    if (looksLikeTsvHeader($fl) || substr_count($fl, "\t") >= 3) {
        $isTsv = true;
        break;
    }
}

$rows = $isTsv ? parseTsvSchedule($raw) : parseLegacySlepljeni($raw);

if ($rows === []) {
    fwrite(STDERR, "Nije parsiran nijedan red. Proveri format ulaza.\n");
    exit(1);
}

$headers = [
    'id', 'sifra_ugovaranja', 'wbs_kod', 'sifra', 'pozicija_predmera', 'opis_aktivnosti',
    'kolicina', 'jedinica_mere', 'trajanje', 'planirani_pocetak', 'planirani_kraj',
    'prethodnici', 'naslednici', 'datum_ugovaranja', 'realni_pocetak', 'realni_kraj',
    'cena', 'napomene', 'lokacija_na_objektu_opis', 'lokacija_na_objektu_slika',
    'lokacija_pin_x', 'lokacija_pin_y',
];

$fp = fopen($outputFile, 'w');
if ($fp === false) {
    fwrite(STDERR, "Ne mogu da otvorim izlaz: {$outputFile}\n");
    exit(1);
}
fprintf($fp, "\xEF\xBB\xBF");
fputcsv($fp, $headers, ';');
foreach ($rows as $row) {
    $line = [];
    foreach ($headers as $h) {
        $line[] = $row[$h] ?? '';
    }
    fputcsv($fp, $line, ';');
}
fclose($fp);

$stats = [];
foreach ($rows as $r) {
    $s = $r['_kat_status'] ?? 'predmer_wbs';
    $stats[$s] = ($stats[$s] ?? 0) + 1;
}

$reportFile = preg_replace('/\.csv$/i', '_MAPIRANJE.txt', $outputFile) ?: ($outputFile . '_MAPIRANJE.txt');
$report = [];
$report[] = 'Fenix / MS Project → Dinamika import — mapiranje (predmer WBS iz naziva)';
$report[] = '======================================================================';
$report[] = 'Ulaz: ' . $inputFile;
$report[] = 'Izlaz: ' . $outputFile;
$report[] = 'Redova: ' . count($rows);
$report[] = 'Statusi: ' . json_encode($stats, JSON_UNESCAPED_UNICODE);
$report[] = '';
$report[] = 'PRAVILO: sifra = sifra_ugovaranja = prefiks iz Task name (predmer).';
$report[] = 'wbs_kod = isti prefiks; faze bez prefiksa → wbs_kod=roditelj-fN, sifra=roditelj.';
$report[] = 'NE inventarišu se katalog šifre (2.0.0, 19.1.1, …).';
$report[] = 'Datumi: Wed 01/07/26 = DD/MM/YY → 1.7.2026';
$report[] = '';
$report[] = sprintf("%-6s %-10s %-10s %-12s %-40s %s", 'msp', 'sifra', 'wbs_kod', 'status', 'kategorija', 'opis');
$report[] = str_repeat('-', 120);
foreach ($rows as $i => $r) {
    $msp = $i + 1;
    $report[] = sprintf(
        "%-6s %-10s %-10s %-12s %-40s %s",
        (string) $msp,
        $r['sifra'],
        $r['wbs_kod'],
        $r['_kat_status'],
        mb_substr($r['_kat_naziv'], 0, 40),
        mb_substr($r['opis_aktivnosti'], 0, 55)
    );
}
$report[] = '';
$report[] = 'NAPOMENE:';
$report[] = '- Kolona id = MS Project Task ID (za prethodnike/naslednike). Ako je nema, import dodeljuje redni broj.';
$report[] = '- Ako sifra ne postoji u šifarniku, stavka se i dalje kreira, ali bez grupa/vrsta/pozicija FK.';
$report[] = '- Kreiraj kategorije u portalu sa istim predmer šiframa (1.1, 1.3, 3.1.1, …) pre ili posle importa.';
$report[] = '- Pre importa izaberi project_id (FENIKSBUS / 114-25-1505) u UI plana ugovaranja.';
file_put_contents($reportFile, implode("\n", $report) . "\n");

echo 'Uspesno: ' . count($rows) . " redova -> {$outputFile}\n";
echo "Mapiranje: {$reportFile}\n";
echo 'Format: CSV ; separator, UTF-8 BOM, datumi j.n.Y' . "\n";
echo 'Statusi: ' . json_encode($stats, JSON_UNESCAPED_UNICODE) . "\n";
