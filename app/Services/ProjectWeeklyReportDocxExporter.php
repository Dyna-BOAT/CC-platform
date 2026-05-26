<?php

namespace App\Services;

use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;

class ProjectWeeklyReportDocxExporter
{
    /**
     * @param  array<string, mixed>  $payload  from ProjectWeeklyReportService::build()
     */
    public function exportToTempFile(array $payload): string
    {
        $phpWord = new PhpWord();
        $phpWord->setDefaultFontName('Calibri');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection();

        $header = $payload['header'] ?? [];
        $manual = $payload['manual'] ?? [];

        $section->addText('NEDELJNI IZVEŠTAJ', ['bold' => true, 'size' => 14]);
        $section->addText('Obrazac: '.ProjectWeeklyReportService::TEMPLATE_REFERENCE, ['size' => 8, 'italic' => true]);
        $section->addTextBreak(1);

        $this->addHeading($section, '1. Podaci o projektu');
        $this->addKeyValue($section, 'Projekat', $header['project_name'] ?? '—');
        $this->addKeyValue($section, 'Zavodni broj', $header['zavodni_broj'] ?? '—');
        $this->addKeyValue($section, 'Investitor', $header['investitor'] ?? '—');
        $this->addKeyValue($section, 'Projektant', $header['projektant'] ?? '—');
        $this->addKeyValue($section, 'Lokacija', $header['lokacija'] ?? '—');
        $this->addKeyValue($section, 'Generalni izvođač', $header['general_contractor'] ?? '—');
        $this->addKeyValue($section, 'Period izveštaja', $payload['week_label'] ?? '—');
        $this->addKeyValue($section, 'Verzija dinamike', (string) ($payload['verzija'] ?? '—'));

        if (! empty($header['ugovor_vrednost'])) {
            $val = number_format((float) $header['ugovor_vrednost'], 2, ',', '.');
            $this->addKeyValue($section, 'Vrednost ugovora', $val.' '.($header['ugovor_valuta'] ?? 'RSD'));
        }
        $this->addKeyValue($section, 'Period ugovora', $header['ugovor_period'] ?? '—');

        $section->addTextBreak(1);
        $this->addHeading($section, '2. Rezime nedelje');
        $section->addText($manual['rezime_nedelje'] ?? '—');

        $section->addTextBreak(1);
        $this->addHeading($section, '3. Vremenske prilike / uslovi na gradilištu');
        $section->addText($manual['vreme_uslovi'] ?? '—');

        $section->addTextBreak(1);
        $this->addHeading($section, '4. Izvršeni i planirani radovi (dinamika)');
        $section->addText(
            'Stavke u izabranoj nedelji, grupisane po grupi radova. Ukupno: '.(int) ($payload['summary']['total'] ?? 0),
            ['italic' => true]
        );
        $section->addTextBreak(1);

        $byGrupa = $payload['dinamika_by_grupa'] ?? [];
        if ($byGrupa === []) {
            $section->addText('Nema stavki za izabrane filtere i period.');
        } else {
            foreach ($byGrupa as $grupaName => $items) {
                $section->addText($grupaName, ['bold' => true, 'size' => 11]);
                $this->addDinamikaTable($section, $items);
                $section->addTextBreak(1);
            }
        }

        $this->addHeading($section, '5. Odstupanja i kritične stavke');
        $section->addText($manual['odstupanja'] ?? '—');
        $critical = (int) ($payload['summary']['critical_count'] ?? 0);
        if ($critical > 0) {
            $section->addText("Broj stavki sa prioritetom Kritična/STOP: {$critical}", ['bold' => true]);
        }

        $section->addTextBreak(1);
        $this->addHeading($section, '6. BZnR i kontrola kvaliteta');
        $bznr = trim((string) ($manual['bznr_kvalitet'] ?? ''));
        if ($bznr === '' && ! empty($header['licna_karta_stanje_bzo'])) {
            $bznr = 'BZO (lična karta): '.($header['licna_karta_stanje_bzo'] ?? '');
            if (! empty($header['licna_karta_kvalitet'])) {
                $bznr .= "\nKvalitet: ".$header['licna_karta_kvalitet'];
            }
        }
        $section->addText($bznr !== '' ? $bznr : '—');

        $section->addTextBreak(1);
        $this->addHeading($section, '7. Plan za narednu nedelju');
        $section->addText($manual['plan_naredne_nedelje'] ?? '—');

        $section->addTextBreak(2);
        $section->addText('Generisano iz Structura Portala: '.now()->format('d.m.Y H:i'), ['size' => 8, 'color' => '666666']);

        $tmp = tempnam(sys_get_temp_dir(), 'nedeljni_');
        $path = $tmp.'.docx';
        @unlink($tmp);

        $writer = IOFactory::createWriter($phpWord, 'Word2007');
        $writer->save($path);

        return $path;
    }

    /**
     * @param  \PhpOffice\PhpWord\Element\Section  $section
     */
    private function addHeading($section, string $text): void
    {
        $section->addText($text, ['bold' => true, 'size' => 12]);
    }

    /**
     * @param  \PhpOffice\PhpWord\Element\Section  $section
     */
    private function addKeyValue($section, string $label, string $value): void
    {
        $section->addText("{$label}: {$value}");
    }

    /**
     * @param  \PhpOffice\PhpWord\Element\Section  $section
     * @param  list<array<string, mixed>>  $items
     */
    private function addDinamikaTable($section, array $items): void
    {
        $table = $section->addTable(['borderSize' => 6, 'borderColor' => '999999', 'cellMargin' => 60]);

        $headerFont = ['bold' => true];
        $table->addRow();
        foreach (['Prioritet', 'Status', 'Opis', 'Plan IR', 'Realni', 'Kooperant'] as $h) {
            $table->addCell(1800)->addText($h, $headerFont);
        }

        foreach ($items as $row) {
            $table->addRow();
            $prio = match ($row['label'] ?? '') {
                'stop' => 'STOP',
                'kriticna' => 'Kritična',
                default => '—',
            };
            $status = ProjectWeeklyReportService::STATUS_OPTIONS[$row['status_aktivnosti'] ?? 'planirano']
                ?? ($row['status_aktivnosti'] ?? '—');
            $opis = trim(($row['sifra_ugovaranja'] ?? $row['sifra'] ?? '').' '.($row['opis_radova'] ?? ''));
            $plan = ($row['pocetak_ir'] ?? '—').' – '.($row['kraj_ir'] ?? '—');
            $real = ($row['realni_pocetak'] ?? '—').' – '.($row['realni_kraj'] ?? '—');

            $table->addCell(1200)->addText($prio);
            $table->addCell(1200)->addText($status);
            $table->addCell(3500)->addText($opis);
            $table->addCell(1500)->addText($plan);
            $table->addCell(1500)->addText($real);
            $table->addCell(2000)->addText((string) ($row['kooperant'] ?? '—'));
        }
    }
}
