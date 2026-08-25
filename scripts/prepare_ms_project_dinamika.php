<?php
/**
 * Pretvara MS Project copy-paste / TSV u CSV za import dinamike (Plan ugovaranja).
 * Pokretanje: php scripts/prepare_ms_project_dinamika.php [ulaz.txt] [izlaz.csv]
 */

$inputFile = $argv[1] ?? __DIR__ . '/ms_project_raw.txt';
$outputFile = $argv[2] ?? dirname(__DIR__) . '/storage/app/dinamika_import_priprema.csv';

if (!is_file($inputFile)) {
    fwrite(STDERR, "Nema ulaznog fajla: {$inputFile}\n");
    fwrite(STDERR, "Sačuvaj MS Project export kao scripts/ms_project_raw.txt pa pokreni ponovo.\n");
    exit(1);
}

$raw = file_get_contents($inputFile);
$raw = str_replace(["\r\n", "\r"], "\n", $raw);
// MS Project copy-paste često spoji sve u jedan red — podeli pre svakog zadatka (ID se duplira: 1616 = 16)
$raw = preg_replace('/(?=(?:\d{4})(?=[A-ZČĆŽŠĐ]))/u', "\n", $raw) ?? $raw;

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

function parseMsDate(?string $value): ?string
{
    if ($value === null || trim($value) === '' || trim($value) === '?') {
        return null;
    }
    $value = trim($value);
    try {
        $dt = new DateTime($value);

        return $dt->format('d.m.Y');
    } catch (Throwable) {
        if (preg_match('/(\d{1,2})\/(\d{1,2})\/(\d{2,4})/', $value, $m)) {
            $y = (int) $m[3];
            if ($y < 100) {
                $y += 2000;
            }

            return sprintf('%02d.%02d.%04d', (int) $m[2], (int) $m[1], $y);
        }
    }

    return null;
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

function buildSifra(int $id, bool $isSummary, int &$sectionCounter, int &$leafCounter): string
{
    if ($isSummary) {
        $sectionCounter++;
        $leafCounter = 0;

        return "9.{$sectionCounter}.0";
    }
    $leafCounter++;

    return "9.{$sectionCounter}.{$leafCounter}";
}

$lines = explode("\n", $raw);
$rows = [];
$sectionCounter = 0;
$leafCounter = 0;

foreach ($lines as $line) {
    $line = trim($line);
    if ($line === '') {
        continue;
    }
    if (preg_match('/^IDIDTask Mode/i', $line)) {
        continue;
    }
    if (preg_match('/^Page\s+\d+/i', $line)) {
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
    $between = substr($line, $startPos, $finishPos - $startPos);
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
        || (preg_match('/^\d+\s+days?$/iu', $duration) && strlen($taskName) < 80 && !preg_match('/Ugradnja|Nabavka|Montaža|Izrada|Polaganje|Betoniranje/i', $taskName))
    );

    [$kolicina, $jm] = parseResource($resource);
    $planStart = parseMsDate($startRaw);
    $planEnd = parseMsDate($finishRaw);

    if (!$planStart || !$planEnd) {
        continue;
    }

    $sifra = buildSifra($id, $isSummary, $sectionCounter, $leafCounter);

    $rows[] = [
        'sifra_ugovaranja' => (string) $id,
        'sifra' => $sifra,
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
        'napomene' => '',
        'lokacija_na_objektu_opis' => '',
        'lokacija_na_objektu_slika' => '',
        'lokacija_pin_x' => '',
        'lokacija_pin_y' => '',
    ];
}

if ($rows === []) {
    fwrite(STDERR, "Nije parsiran nijedan red. Proveri format ulaza.\n");
    exit(1);
}

$headers = [
    'sifra_ugovaranja', 'sifra', 'opis_aktivnosti', 'kolicina', 'jedinica_mere',
    'trajanje', 'planirani_pocetak', 'planirani_kraj', 'prethodnici', 'naslednici',
    'datum_ugovaranja', 'realni_pocetak', 'realni_kraj',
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

echo "Uspesno: " . count($rows) . " redova -> {$outputFile}\n";
echo "Datumi: format d.m.Y (npr. 23.05.2026)\n";
echo "sifra: privremeno 9.X.Y — zameni stvarnim siframa iz kataloga ako treba uparivanje.\n";
