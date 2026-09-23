<?php

namespace App\Services\Finance;

use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\SituacijaIzlazna;
use App\Models\UgovorInvestitor;
use App\Support\RomanNumeral;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class SituacijaObracunExcelExporter
{
    /** @var array<string, int> map sheet title => row of F31 on rekapitulacija for formula refs */
    private array $rekapRowByPrivremena = [];

    public function __construct(
        private readonly StructuraSituacijaObracunService $structuraObracun,
    ) {}

    /**
     * @param  array{kurs_eur_rsd?: float, avans_uplacen_rsd?: float|null, avans_kurs?: float|null}  $options
     */
    public function buildFile(
        Project $project,
        UgovorInvestitor $ugovor,
        $situacije,
        array $options = [],
    ): string {
        $data = $this->structuraObracun->build($project, $ugovor, $situacije, $options);
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setTitle('Obračun situacija — ' . ($project->zavodni_broj ?? $project->name))
            ->setCreator('Collision');

        $this->buildRekapitulacija($spreadsheet, $project, $ugovor, $data);
        $this->buildSituacijaSheets($spreadsheet, $project, $ugovor, $data);

        $spreadsheet->setActiveSheetIndex(0);

        return $this->saveSpreadsheet($spreadsheet);
    }

    /**
     * Excel obračun za jednu privremenu / konačnu situaciju (rekapitulacija stavke + obračun).
     *
     * @param  array{kurs_eur_rsd?: float, avans_uplacen_rsd?: float|null, avans_kurs?: float|null}  $options
     */
    public function buildFileForSituacija(
        Project $project,
        UgovorInvestitor $ugovor,
        SituacijaIzlazna $situacija,
        $situacije,
        array $options = [],
    ): string {
        $data = $this->structuraObracun->buildDataForSituacija(
            $project,
            $ugovor,
            $situacije,
            $situacija,
            $options,
        );

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setTitle('Obračun — ' . ($situacija->naziv ?? 'situacija'))
            ->setCreator('Collision');

        $this->buildRekapitulacija($spreadsheet, $project, $ugovor, $data);

        $tip = (string) ($situacija->tip ?? '');
        if ($tip === 'privremena') {
            $priv = collect($data['privremene'] ?? [])
                ->first(fn (array $row) => (int) ($row['situacija_id'] ?? 0) === (int) $situacija->id);
            if ($priv) {
                $sheet = $spreadsheet->createSheet();
                $sheet->setTitle($this->uniqueSheetTitle($priv['naziv'] ?? 'Privremena', ['rekapitulacija']));
                $this->fillPrivremenaSheet($sheet, $project, $ugovor, $ugovor->poslovniPartner, $priv, $data);
            }
        } elseif ($tip === 'konacna' && ! empty($data['konacna'])) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($this->uniqueSheetTitle($data['konacna']['naziv'] ?? 'Konačna', ['rekapitulacija']));
            $this->fillKonacnaSheet($sheet, $project, $ugovor, $ugovor->poslovniPartner, $data['konacna'], $data);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $this->saveSpreadsheet($spreadsheet);
    }

    private function saveSpreadsheet(Spreadsheet $spreadsheet): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'obracun_situacija_') . '.xlsx';
        $writer = new Xlsx($spreadsheet);
        try {
            $writer->setPreCalculateFormulas(true);
            $writer->save($tmp);
        } catch (\Throwable) {
            $writer = new Xlsx($spreadsheet);
            $writer->setPreCalculateFormulas(false);
            $writer->save($tmp);
        }
        $spreadsheet->disconnectWorksheets();

        return $tmp;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function buildRekapitulacija(Spreadsheet $ss, Project $project, UgovorInvestitor $ugovor, array $data): void
    {
        $sheet = $ss->getActiveSheet();
        $sheet->setTitle('rekapitulacija');

        $investitor = $ugovor->poslovniPartner;
        $last = $data['poslednja_privremena'] ?? null;
        $n = (int) ($data['broj_privremenih'] ?? 0);
        $kurs = (float) $data['kurs_eur_rsd'];
        $avans = $data['avans'] ?? [];

        $avansProc = (float) ($data['avans_procenat'] ?? 0);
        $retProc = (float) ($data['depozit_procenat'] ?? $data['retencija_procenat'] ?? 0);

        $datum = (string) ($last['datum'] ?? now()->format('d.m.Y'));
        $sheet->setCellValue('B6', 'Datum:' . $datum);
        $sheet->setCellValue('B7', 'Mesto: Beograd');
        $sheet->setCellValue('A8', 'OBRAČUN IZVEDENIH RADOVA' . ($n > 0 ? ' UZ ' . RomanNumeral::fromInt($n) . ' PRIVREMENU SITUACIJU' : ''));
        $sheet->setCellValue('A9', 'Projekat: ' . ($project->name ?? ''));

        $sheet->setCellValue('I6', 'Avans %');
        $sheet->setCellValue('J6', $avansProc);
        $sheet->setCellValue('I7', 'Depozit %');
        $sheet->setCellValue('J7', $retProc);
        $this->rekapRowByPrivremena['_avans_pct'] = 6;
        $this->rekapRowByPrivremena['_depozit_pct'] = 7;

        $disciplineStart = 10;
        $row = $disciplineStart;
        $disciplineEnd = $row - 1;
        $discipline = $data['discipline'] ?? [];
        $ukupnoIzvedeni = (float) ($last['kumulativ_eur'] ?? $last['bruto_eur'] ?? 0);
        if ($discipline === [] && $ukupnoIzvedeni > 0) {
            $discipline = [[
                'rimski' => RomanNumeral::fromInt(1),
                'naziv' => 'Izvedeni radovi',
                'iznos_eur' => $ukupnoIzvedeni,
            ]];
        }
        foreach ($discipline as $disc) {
            $sheet->setCellValue('A' . $row, $disc['rimski']);
            $sheet->setCellValue('B' . $row, $disc['naziv']);
            $sheet->setCellValue('F' . $row, $disc['iznos_eur']);
            $disciplineEnd = $row;
            $row++;
        }

        $ukupnoRow = $row;
        $sheet->setCellValue('B' . $ukupnoRow, 'UKUPNO RADOVI');
        if ($disciplineEnd >= $disciplineStart) {
            $sheet->setCellValue('F' . $ukupnoRow, '=SUM(F' . $disciplineStart . ':F' . $disciplineEnd . ')');
        } else {
            $sheet->setCellValue('F' . $ukupnoRow, $ukupnoIzvedeni);
        }

        $calcStart = $ukupnoRow + 2;
        $r23 = $calcStart;
        $r27 = $r23 + 4;
        $r31 = $r27 + 4;
        $r35 = $r31 + 4;
        $r39 = $r35 + 4;
        $r43 = $r39 + 4;
        $r45 = $r43 + 2;
        $r49 = $r45 + 4;
        $r51 = $r49 + 2;

        $prethodnaEur = $last['prethodna_eur'] ?? 0;
        $privremeneCount = count($data['privremene'] ?? []);

        // UKUPNO RADOVI = SUM(rekap) = kumulativ izvedenih.
        // F23 bez PDV i F23+2 sa PDV = isti zbir. F27 = prethodna. F31 = F23 − F27.
        $sheet->setCellValue('B' . $r23, 'UKUPNO IZVEDENI RADOVI  BEZ PDV-a:');
        $sheet->setCellValue('F' . $r23, '=F' . $ukupnoRow);
        $sheet->setCellValue('B' . ($r23 + 1), 'PDV:');
        $sheet->setCellValue('F' . ($r23 + 1), 0);
        $sheet->setCellValue('B' . ($r23 + 2), 'UKUPNO IZVEDENI RADOVI  SA PDV-om:');
        $sheet->setCellValue('F' . ($r23 + 2), '=F' . $r23 . '+F' . ($r23 + 1));

        $rim = $n > 0 ? RomanNumeral::fromInt($n) : '';
        $redna = $n > 0 ? RomanNumeral::srZenskiLokativ($n) : '';
        $prethRim = $n > 1 ? RomanNumeral::fromInt($n - 1) . ' ' : '';
        $prethLabel = $n > 1
            ? 'ODBIJA SE ' . $prethRim . 'PRIVREMENA SITUACIJA  BEZ PDV-a:'
            : 'ODBIJA SE PRETHODNA SITUACIJA BEZ PDV-a:';
        $sheet->setCellValue('B' . $r27, $prethLabel);
        $sheet->setCellValue('F' . $r27, $prethodnaEur);
        $sheet->setCellValue('B' . ($r27 + 1), 'PDV:');
        $sheet->setCellValue('F' . ($r27 + 1), 0);
        $sheet->setCellValue('B' . ($r27 + 2), 'ODBIJA SE ' . $prethRim . 'PRIVREMENA SITUACIJA SA  PDV-om:');
        $sheet->setCellValue('F' . ($r27 + 2), '=F' . $r27 . '+F' . ($r27 + 1));

        $sheet->setCellValue('B' . $r31, 'UKUPNO IZVEDENI  RADOVI PO ' . $rim . ' PRIVREMENOJ SITUACIJI BEZ PDV-a:');
        $sheet->setCellValue('F' . $r31, '=F' . $r23 . '-F' . $r27);
        $sheet->setCellValue('B' . ($r31 + 1), 'PDV:');
        $sheet->setCellValue('F' . ($r31 + 1), 0);
        $sheet->setCellValue('B' . ($r31 + 2), 'UKUPNO IZVEDENI  RADOVI PO ' . $rim . ' PRIVREMENOJ SITUACIJI SA  PDV-om:');
        $sheet->setCellValue('F' . ($r31 + 2), '=F' . $r31 . '+F' . ($r31 + 1));

        $sheet->setCellValue('B' . $r35, 'ODBIJA SE UPLAĆEN AVANS BEZ PDV-A:');
        $sheet->setCellValue('F' . $r35, '=F' . $r31 . '*$J$6/100');
        $sheet->setCellValue('B' . ($r35 + 1), 'PDV:');
        $sheet->setCellValue('F' . ($r35 + 1), 0);
        $sheet->setCellValue('B' . ($r35 + 2), 'ODBIJA SE UPLAĆEN AVANS SA PDV-OM:');
        $sheet->setCellValue('F' . ($r35 + 2), '=F' . $r35 . '+F' . ($r35 + 1));

        $sheet->setCellValue('B' . $r39, 'UKUPNO ZA UPLATU PO ' . $redna . ' PRIVREMENOJ SITUACIJI BEZ PDV-a:');
        $sheet->setCellValue('F' . $r39, '=F' . $r31 . '-F' . $r35);
        $sheet->setCellValue('B' . ($r39 + 1), 'PDV:');
        $sheet->setCellValue('F' . ($r39 + 1), 0);
        $sheet->setCellValue('B' . ($r39 + 2), 'UKUPNO ZA UPLATU PO ' . $redna . ' PRIVREMENOJ SITUACIJI SA PDV-om:');
        $sheet->setCellValue('F' . ($r39 + 2), '=F' . $r39);

        $sheet->setCellValue('B' . $r43, 'ZADRŽAVA SE DEPOZIT ' . $retProc . '% ( GARANCIJA ZA DOBRO IZVRŠENJE POSLA) :');
        $sheet->setCellValue('F' . $r43, '=F' . $r31 . '*$J$7/100');
        $sheet->setCellValue('B' . $r45, 'UKUPNO ZA UPLATU PO ' . $redna . ' PRIVREMENOJ SITUACIJI BEZ PDV-a:');
        $sheet->setCellValue('F' . $r45, '=F' . $r39 . '-F' . $r43);
        $sheet->setCellValue('B' . ($r45 + 1), 'PDV:');
        $sheet->setCellValue('F' . ($r45 + 1), 0);
        $sheet->setCellValue('B' . ($r45 + 2), 'UKUPNO ZA UPLATU PO ' . $redna . ' PRIVREMENOJ SITUACIJI SA PDV-om:');
        $sheet->setCellValue('F' . ($r45 + 2), '=F' . $r45);

        $sheet->setCellValue('B' . $r49, 'Obračun po srednjem kursu evra NBS na dan ' . $datum . ' godine  1€=');
        $sheet->setCellValue('D' . $r49, $kurs);

        $sheet->setCellValue('B' . $r51, 'UKUPNO ZA UPLATU PO ' . $rim . ' PRIVREMENOJ SITUACIJI BEZ PDV-a:');
        $sheet->setCellValue('F' . $r51, '=F' . $r45 . '*D' . $r49);
        $sheet->setCellValue('B' . ($r51 + 1), 'PDV:');
        $sheet->setCellValue('F' . ($r51 + 1), 0);
        $sheet->setCellValue('B' . ($r51 + 2), 'UKUPNO ZA UPLATU PO ' . $rim . ' PRIVREMENOJ SITUACIJI SA PDV-om:');
        $sheet->setCellValue('F' . ($r51 + 2), '=F' . $r51 . '+F' . ($r51 + 1));

        $this->rekapRowByPrivremena['_ukupno'] = $ukupnoRow;
        $this->rekapRowByPrivremena['_f23'] = $r23;
        $this->rekapRowByPrivremena['_f27'] = $r27;
        $this->rekapRowByPrivremena['_f31'] = $r31;
        $this->rekapRowByPrivremena['_f35'] = $r35;
        $this->rekapRowByPrivremena['_f43'] = $r43;
        $this->rekapRowByPrivremena['_f45'] = $r45;
        $this->rekapRowByPrivremena['_f51'] = $r51;
        $this->rekapRowByPrivremena['_kurs'] = $r49;
        $this->rekapRowByPrivremena['_last_situacija_id'] = (int) ($last['situacija_id'] ?? 0);

        // Avans blok
        $avansHeaderRow = $disciplineStart + 2;
        $this->rekapRowByPrivremena['_avans_header'] = $avansHeaderRow;
        $sheet->setCellValue('I' . $avansHeaderRow, 'Obračun avansa');
        $sheet->setCellValue('K' . $avansHeaderRow, 'Uplaćen avans');
        $sheet->setCellValue('L' . ($avansHeaderRow - 1), '€');
        $sheet->setCellValue('M' . ($avansHeaderRow - 1), 'Din.');
        $sheet->setCellValue('N' . ($avansHeaderRow - 1), 'Kurs avansa');
        $sheet->setCellValue('N' . $avansHeaderRow, (float) ($avans['kurs'] ?? $kurs));
        $uplacenEur = (float) ($avans['uplacen_eur'] ?? 0);
        if ($uplacenEur > 0) {
            $sheet->setCellValue('L' . $avansHeaderRow, $uplacenEur);
            $sheet->setCellValue('M' . $avansHeaderRow, '=L' . $avansHeaderRow . '*N' . $avansHeaderRow);
        } else {
            $sheet->setCellValue('M' . $avansHeaderRow, (float) ($avans['uplacen_rsd'] ?? 0));
            $sheet->setCellValue('L' . $avansHeaderRow, '=M' . $avansHeaderRow . '/N' . $avansHeaderRow);
        }

        $sheet->setCellValue('K' . ($avansHeaderRow + 1), 'Ostatak Avansa');
        $sheet->setCellValue('K' . ($avansHeaderRow + 2), 'Opravdan avans');
        $firstSitRow = $avansHeaderRow + 3;
        $lastSitRow = $firstSitRow + max(0, $privremeneCount - 1);
        if ($privremeneCount > 0) {
            $sheet->setCellValue('L' . ($avansHeaderRow + 1), '=L' . $avansHeaderRow . '-SUM(L' . $firstSitRow . ':L' . $lastSitRow . ')');
            $sheet->setCellValue('M' . ($avansHeaderRow + 1), '=M' . $avansHeaderRow . '-SUM(M' . $firstSitRow . ':M' . $lastSitRow . ')');
        } else {
            $sheet->setCellValue('L' . ($avansHeaderRow + 1), (float) ($avans['ostatak_eur'] ?? 0));
            $sheet->setCellValue('M' . ($avansHeaderRow + 1), (float) ($avans['ostatak_rsd'] ?? 0));
        }
        $sheet->setCellValue('L' . ($avansHeaderRow + 2), '=L' . $avansHeaderRow . '-L' . ($avansHeaderRow + 1));
        $sheet->setCellValue('M' . ($avansHeaderRow + 2), '=M' . $avansHeaderRow . '-M' . ($avansHeaderRow + 1));

        $sitRow = $firstSitRow;
        $privIndex = 0;
        foreach ($data['privremene'] ?? [] as $priv) {
            $privIndex++;
            $label = $priv['redni_broj'] === 1 ? 'I Priv Sit' : (string) $priv['rimski'];
            $sheet->setCellValue('I' . $sitRow, $label);
            if ($privIndex === $privremeneCount) {
                $sheet->setCellValue('L' . $sitRow, '=F' . $r35);
            } else {
                $odbitakEur = (float) ($priv['odbitak_avans_eur'] ?? 0);
                $sheet->setCellValue('L' . $sitRow, $odbitakEur > 0
                    ? $odbitakEur
                    : '=ROUND(' . (float) $priv['bruto_eur'] . '*$J$6/100,4)');
            }
            $sheet->setCellValue('M' . $sitRow, '=L' . $sitRow . '*$N$' . $avansHeaderRow);
            $this->rekapRowByPrivremena['priv_' . $priv['redni_broj']] = $sitRow;
            $sitRow++;
        }

        $sheet->getColumnDimension('B')->setWidth(55);
        $sheet->getColumnDimension('F')->setWidth(18);
        $sheet->getColumnDimension('L')->setWidth(16);
        $sheet->getColumnDimension('M')->setWidth(18);
        $signRow = $r51 + 5;
        $sheet->setCellValue('B' . $signRow, 'u Beogradu,');
        $sheet->setCellValue('B' . ($signRow + 2), 'Naručilac');
        $sheet->setCellValue('D' . ($signRow + 2), 'Izvođač');
        $sheet->setCellValue('B' . ($signRow + 5), '_______________________');
        $sheet->setCellValue('D' . ($signRow + 5), '_______________________');
        $sheet->setCellValue('B' . ($signRow + 8), 'Nadzorni organ');
        $sheet->setCellValue('D' . ($signRow + 8), 'Odgovorni izvođač radova');
        $sheet->setCellValue('B' . ($signRow + 11), '_______________________');
        $sheet->setCellValue('D' . ($signRow + 11), '_______________________');

        $sheet->getStyle('F' . $disciplineStart . ':F' . ($r45 + 2))
            ->getNumberFormat()->setFormatCode('#,##0.00" €"');
        $sheet->getStyle('F' . $r51 . ':F' . ($r51 + 2))
            ->getNumberFormat()->setFormatCode('#,##0.00" Din."');
        $sheet->getStyle('L' . $avansHeaderRow . ':L' . max($avansHeaderRow + 2, $sitRow))
            ->getNumberFormat()->setFormatCode('#,##0.00" €"');
        $sheet->getStyle('M' . $avansHeaderRow . ':M' . max($avansHeaderRow + 2, $sitRow))
            ->getNumberFormat()->setFormatCode('#,##0.00" Din."');
        $sheet->getStyle('N' . $avansHeaderRow)
            ->getNumberFormat()->setFormatCode('#,##0.0000');
        $sheet->getStyle('D' . $r49)
            ->getNumberFormat()->setFormatCode('#,##0.0000" Din."');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function buildSituacijaSheets(Spreadsheet $ss, Project $project, UgovorInvestitor $ugovor, array $data): void
    {
        $investitor = $ugovor->poslovniPartner;
        $usedTitles = ['rekapitulacija'];

        if (! empty($data['avans_situacija'])) {
            $title = $this->uniqueSheetTitle($data['avans_situacija']['naziv'] ?? 'Avans', $usedTitles);
            $usedTitles[] = $title;
            $sheet = $ss->createSheet();
            $sheet->setTitle($title);
            $this->fillAvansSheet($sheet, $project, $ugovor, $investitor, $data);
        }

        foreach ($data['privremene'] ?? [] as $priv) {
            $title = $this->uniqueSheetTitle($priv['naziv'] ?? ('Privremena ' . $priv['rimski']), $usedTitles);
            $usedTitles[] = $title;
            $sheet = $ss->createSheet();
            $sheet->setTitle($title);
            $this->fillPrivremenaSheet($sheet, $project, $ugovor, $investitor, $priv, $data);
        }

        if (! empty($data['konacna'])) {
            $k = $data['konacna'];
            $title = $this->uniqueSheetTitle($k['naziv'] ?? 'Konačna situacija', $usedTitles);
            $sheet = $ss->createSheet();
            $sheet->setTitle($title);
            $this->fillKonacnaSheet($sheet, $project, $ugovor, $investitor, $k, $data);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillPrivremenaSheet($sheet, Project $project, UgovorInvestitor $ugovor, ?PoslovniPartner $investitor, array $priv, array $data): void
    {
        $n = (int) $priv['redni_broj'];
        $prethN = $n - 1;

        $lastId = (int) ($this->rekapRowByPrivremena['_last_situacija_id'] ?? $data['poslednja_privremena']['situacija_id'] ?? 0);
        $linkToRekap = $lastId > 0
            && (int) ($priv['situacija_id'] ?? 0) === $lastId
            && isset($this->rekapRowByPrivremena['_f23'], $this->rekapRowByPrivremena['_kurs']);

        $this->fillHeader($sheet, $priv['naziv'] ?? 'Privremena situacija', $project, $ugovor, $investitor);

        $sheet->setCellValue('A18', 'Br.');
        $sheet->setCellValue('B18', 'Opis');
        $sheet->setCellValue('D18', 'Ukupno bez PDVa: ');
        $sheet->setCellValue('F18', 'PDV:');
        $sheet->setCellValue('G18', 'Ukupno sa PDVom: ');

        $r = $this->rekapRowByPrivremena;
        $rekap = 'rekapitulacija';
        $kursRef = $rekap . '!D' . $r['_kurs'];
        $avansKursRef = $rekap . '!N' . ($r['_avans_header'] ?? 12);

        // Structura: list ide odozdo (D19 = D20+D21, D21 = D22+D23, D23 = D24+D25).
        // D22 avans × kurs avansa N12; D20 sačuvani RSD prethodne, ne F27 × tekući kurs.
        $sheet->setCellValue('A19', '1');
        $sheet->setCellValue('B19', 'Ukupna vrednost izvedenih radova');
        $sheet->setCellValue('D19', '=SUM(D20:E21)');
        $sheet->setCellValue('F19', 0);
        $sheet->setCellValue('G19', '=D19+F19');

        $sheet->setCellValue('A20', '2');
        $sheet->setCellValue(
            'B20',
            $prethN > 0
                ? 'Odbija se vrednost izvedenih radova po ' . RomanNumeral::fromInt($prethN) . ' privremenoj situaciji'
                : 'Odbija se vrednost izvedenih radova po prethodnoj privremenoj situaciji (nema)'
        );
        $sheet->setCellValue('D20', (float) ($priv['prethodna_rsd'] ?? 0));
        $sheet->setCellValue('F20', 0);
        $sheet->setCellValue('G20', '=D20+F20');

        $sheet->setCellValue('A21', '3');
        $sheet->setCellValue('B21', 'Ukupno po ' . RomanNumeral::fromInt($n) . ' privremenoj situaciji');
        $sheet->setCellValue('D21', '=SUM(D22:E23)');
        $sheet->setCellValue('F21', 0);
        $sheet->setCellValue('G21', '=D21+F21');

        $sheet->setCellValue('A22', '4');
        $sheet->setCellValue('B22', 'Odbija se uplaćen avans (' . (float) ($data['avans_procenat'] ?? 0) . '%)');
        $sheet->setCellValue(
            'D22',
            $linkToRekap
                ? '=SUM(' . $rekap . '!F' . $r['_f35'] . '*' . $avansKursRef . ')'
                : (float) ($priv['odbitak_avans_rsd'] ?? 0)
        );
        $sheet->setCellValue('F22', 0);
        $sheet->setCellValue('G22', '=D22+F22');

        $sheet->setCellValue('A23', '5');
        $sheet->setCellValue('B23', 'Preostalo za uplatu (posle avansa)');
        $sheet->setCellValue('D23', '=SUM(D24:E25)');
        $sheet->setCellValue('F23', 0);
        $sheet->setCellValue('G23', '=D23+F23');

        $sheet->setCellValue('A24', '6');
        $sheet->setCellValue('B24', 'Zadržava se depozit ' . (float) ($data['depozit_procenat'] ?? $data['retencija_procenat'] ?? 0) . '% na ime garancije za dobro izvršenje posla');
        $sheet->setCellValue(
            'D24',
            $linkToRekap
                ? '=SUM(' . $rekap . '!F' . $r['_f43'] . '*' . $kursRef . ')'
                : (float) ($priv['retencija_rsd'] ?? 0)
        );
        $sheet->setCellValue('F24', 0);
        $sheet->setCellValue('G24', '=D24+F24');

        $sheet->setCellValue('A25', '7');
        $sheet->setCellValue('B25', 'Ukupno za uplatu po situaciji');
        $sheet->setCellValue(
            'D25',
            $linkToRekap
                ? '=SUM(' . $rekap . '!F' . $r['_f51'] . ')'
                : (float) ($priv['za_uplatu_rsd'] ?? 0)
        );
        $sheet->setCellValue('F25', 0);
        $sheet->setCellValue('G25', '=D25+F25');

        $sheet->setCellValue('B30', 'Porez na dodatu vrednost nije obračunat na osnovu čl.10 stav 2 tačka 3 Zakona o PDV-u.');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillAvansSheet($sheet, Project $project, UgovorInvestitor $ugovor, ?PoslovniPartner $investitor, array $data): void
    {
        $av = $data['avans_situacija'];
        $kurs = (float) ($av['kurs_eur_rsd'] ?? $data['avans']['kurs'] ?? $data['kurs_eur_rsd'] ?? 0);
        $brutoRsd = isset($av['uplaceno_rsd'])
            ? (float) $av['uplaceno_rsd']
            : ($kurs > 0 ? round((float) ($av['bruto'] ?? 0) * $kurs, 2) : null);

        $this->fillHeader($sheet, $av['naziv'] ?? 'Avans', $project, $ugovor, $investitor);
        $sheet->setCellValue('B19', 'Avans po ugovoru (bruto EUR)');
        $sheet->setCellValue('D19', (float) ($av['bruto'] ?? 0));
        if ($kurs > 0) {
            $sheet->setCellValue('B20', 'Kurs NBS 1€=');
            $sheet->setCellValue('D20', $kurs);
            $sheet->setCellValue('B21', 'Avans po ugovoru (bruto RSD)');
            $sheet->setCellValue('D21', '=D19*D20');
        } elseif ($brutoRsd !== null) {
            $sheet->setCellValue('B21', 'Avans po ugovoru (bruto RSD)');
            $sheet->setCellValue('D21', $brutoRsd);
        }
        $sheet->setCellValue('B25', 'Ukupno za uplatu po avansu');
        $sheet->setCellValue('D25', '=D19');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillKonacnaSheet($sheet, Project $project, UgovorInvestitor $ugovor, ?PoslovniPartner $investitor, array $konacna, array $data): void
    {
        $this->fillHeader($sheet, $konacna['naziv'] ?? 'Konačna situacija', $project, $ugovor, $investitor);
        $sheet->setCellValue('B19', 'Konačna situacija (bruto)');
        $sheet->setCellValue('D19', $konacna['za_uplatu_rsd'] ?? 0);
        $sheet->setCellValue('B25', 'Ukupno za uplatu');
        $sheet->setCellValue('D25', $konacna['za_uplatu_rsd'] ?? 0);
    }

    private function fillHeader($sheet, string $naslov, Project $project, UgovorInvestitor $ugovor, ?PoslovniPartner $investitor): void
    {
        $sheet->setCellValue('B8', $naslov);
        $sheet->setCellValue('C8', $project->zavodni_broj ?? '');
        $sheet->setCellValue('E9', $investitor?->naziv ?? '');
        $sheet->setCellValue('B10', 'Datum :');
        $sheet->setCellValue('C10', now()->format('d.m.Y'));
        $sheet->setCellValue('B11', 'Mesto:');
        $sheet->setCellValue('C11', $project->grad ?? 'Beograd');
        $sheet->setCellValue('B14', 'Valuta plaćanja:');
        $sheet->setCellValue('C14', $ugovor->valuta_placanja ?? $ugovor->valuta ?? 'RSD');
        $sheet->setCellValue('B15', 'Oznaka projekta:');
        $sheet->setCellValue('C15', $project->zavodni_broj ?? '');
    }

    private function uniqueSheetTitle(string $name, array $used): string
    {
        $title = preg_replace('/[\\\\\\/?*\\[\\]:]/', ' ', $name) ?? 'Situacija';
        $title = trim(mb_substr($title, 0, 31));
        if ($title === '') {
            $title = 'Situacija';
        }
        $base = $title;
        $i = 2;
        while (in_array($title, $used, true)) {
            $suffix = ' (' . $i . ')';
            $title = mb_substr($base, 0, 31 - strlen($suffix)) . $suffix;
            $i++;
        }

        return $title;
    }
}
