<?php

namespace App\Services;

use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Element\Table;

class ProjectWeeklyReportDocxExporter
{
    public function exportToTempFile(array $payload): string
    {
        $phpWord = new PhpWord();
        $phpWord->setDefaultFontName('Arial');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection([
            'marginTop' => 720,
            'marginBottom' => 720,
            'marginLeft' => 720,
            'marginRight' => 720,
        ]);

        $this->addCoverPage($section, $payload);

        $section->addPageBreak();

        $header = $payload['header'] ?? [];
        $manual = $payload['manual'] ?? [];
        $weekLabel = $header['week_label'] ?? '';

        $section->addTitle('Sadržaj izveštaja', 1);
        $section->addText('Period: '.$weekLabel, ['size' => 10]);

        $this->addManualBlock($section, 'Opšti komentar', $manual['general_comment'] ?? null);
        $this->addManualBlock($section, 'Komentar o radovima', $manual['works_comment'] ?? null);
        $this->addManualBlock($section, 'Komentar o BZO', $manual['bzo_comment'] ?? null);
        $this->addManualBlock($section, 'Komentar o kvalitetu', $manual['quality_comment'] ?? null);
        $this->addManualBlock($section, 'Komentar o dinamici', $manual['dynamics_comment'] ?? null);
        $this->addManualBlock($section, 'Komentar o troškovima', $manual['costs_comment'] ?? null);
        $this->addManualBlock($section, 'Komentar o ugovoru', $manual['contract_comment'] ?? null);
        $this->addManualBlock($section, 'Komentar o timu', $manual['team_comment'] ?? null);
        $this->addManualBlock($section, 'Komentar o dokumentaciji', $manual['documentation_comment'] ?? null);
        $this->addManualBlock($section, 'Komentar o komunikaciji', $manual['communication_comment'] ?? null);
        $this->addManualBlock($section, 'Komentar o rizicima', $manual['risks_comment'] ?? null);
        $this->addManualBlock($section, 'Komentar o sledećim aktivnostima', $manual['next_activities_comment'] ?? null);

        $dinamika = $payload['dinamika'] ?? [];
        if ($dinamika !== []) {
            $section->addTitle('Dinamika izvođenja', 2);
            foreach ($dinamika as $group) {
                $section->addText((string) ($group['label'] ?? 'Grupa'), ['bold' => true, 'size' => 11]);
                foreach ($group['items'] ?? [] as $item) {
                    $line = trim(
                        ($item['sifra'] ?? '').' '.
                        ($item['naziv'] ?? '').' — '.
                        ($item['status_label'] ?? '')
                    );
                    $section->addText($line, ['size' => 9]);
                }
                $section->addTextBreak(1);
            }
        }

        $tmp = tempnam(sys_get_temp_dir(), 'nedeljni_izvestaj_');
        $path = $tmp.'.docx';
        @unlink($tmp);

        $writer = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007');
        $writer->save($path);

        return $path;
    }

    private function addCoverPage(\PhpOffice\PhpWord\Element\Section $section, array $payload): void
    {
        $cover = $payload['header']['docx_cover'] ?? [];
        $tableBorder = [
            'borderSize' => 6,
            'borderColor' => '000000',
            'cellMargin' => 60,
        ];

        $top = $section->addTable($tableBorder);
        $top->addRow(1200);

        $logoCell = $top->addCell(2200, ['valign' => 'center']);
        $this->addLogo($logoCell);

        $titleCell = $top->addCell(5000, ['valign' => 'center']);
        $titleCell->addText(
            'DVONEDELJNI IZVEŠTAJ',
            ['bold' => true, 'size' => 16],
            ['alignment' => Jc::CENTER]
        );

        $metaCell = $top->addCell(2800);
        $this->addFormMetaTable($metaCell, $cover, $tableBorder);

        $section->addTextBreak(1);

        $info = $section->addTable($tableBorder);
        $this->addInfoRow($info, 'DVONEDELJNI IZVEŠTAJ BR.', (string) ($cover['report_number'] ?? '—'), true);
        $this->addInfoRow($info, 'GRADILIŠTE', (string) ($cover['gradiliste'] ?? '—'));
        $this->addInfoRow($info, 'Datum', (string) ($cover['report_date'] ?? '—'));
        $this->addInfoRow($info, 'Broj nedelja', (string) ($cover['week_number'] ?? '—'));
        $this->addInfoRow($info, 'Mesto', (string) ($cover['mesto'] ?? '—'));
        $this->addInfoRow($info, 'Predmet izveštaja', (string) ($cover['predmet_izvestaja'] ?? '—'));
        $this->addInfoRow($info, 'Izveštaj pripremio', (string) ($cover['izvestaj_pripremio'] ?? '—'));

        $section->addTextBreak(1);
        $section->addText('Status Ugovora:', ['bold' => true, 'underline' => 'single', 'size' => 11]);
        $section->addTextBreak(1);

        $contract = $section->addTable($tableBorder);
        $this->addContractRow($contract, 'Broj Ugovora :', (string) ($cover['broj_ugovora'] ?? '—'));
        $this->addContractRow($contract, 'Ugovorni rok:', (string) ($cover['ugovorni_rok'] ?? '—'));

        $grayRow = $contract->addRow();
        $grayLabel = $grayRow->addCell(3500, ['bgColor' => 'D9D9D9', 'valign' => 'center']);
        $grayLabel->addText(
            'Članovi tima:',
            ['bold' => true, 'italic' => true, 'underline' => 'single', 'size' => 10],
            ['alignment' => Jc::END]
        );
        $grayValue = $grayRow->addCell(6500, ['bgColor' => 'D9D9D9', 'valign' => 'center']);
        $grayValue->addText(
            (string) ($cover['team_members_line'] ?? '—'),
            ['underline' => 'single', 'size' => 10]
        );

        $this->addContractRow($contract, 'Kordinator projekta:', (string) ($cover['koordinator'] ?? '—'), false, Jc::END);
        $this->addContractRow($contract, 'Rukovodilac radova:', (string) ($cover['rukovodilac_radova'] ?? '—'), false, Jc::END);
    }

    private function addLogo(\PhpOffice\PhpWord\Element\Cell $cell): void
    {
        $configured = (string) config('weekly-report.logo_path', 'images/SC_logo_dva_reda.jpg');
        $candidates = [
            public_path($configured),
            public_path('images/SC_logo_crna_slova.png'),
            public_path('images/SC_logo_dva_reda.jpg'),
        ];

        foreach ($candidates as $path) {
            if (is_string($path) && $path !== '' && is_file($path)) {
                $cell->addImage($path, ['width' => 130, 'height' => 55]);

                return;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $cover
     * @param  array<string, mixed>  $tableBorder
     */
    private function addFormMetaTable(\PhpOffice\PhpWord\Element\Cell $parent, array $cover, array $tableBorder): void
    {
        $meta = $parent->addTable($tableBorder);
        $rows = [
            ['Oznaka:', (string) ($cover['form_oznaka'] ?? 'DI.OB.49')],
            ['Datum:', (string) ($cover['form_datum'] ?? '—')],
            ['Verzija:', (string) ($cover['form_verzija'] ?? 'A01')],
        ];

        foreach ($rows as [$label, $value]) {
            $row = $meta->addRow();
            $row->addCell(1200)->addText($label, ['size' => 9]);
            $row->addCell(1600)->addText($value, ['size' => 9]);
        }
    }

    private function addInfoRow(Table $table, string $label, string $value, bool $boldValue = false): void
    {
        $row = $table->addRow();
        $row->addCell(3200)->addText($label, ['bold' => true, 'size' => 10]);
        $valueStyle = ['size' => 10];
        if ($boldValue) {
            $valueStyle['bold'] = true;
        }
        $row->addCell(6800)->addText($value, $valueStyle);
    }

    private function addContractRow(
        Table $table,
        string $label,
        string $value,
        bool $boldLabel = true,
        string $labelAlign = Jc::START
    ): void {
        $row = $table->addRow();
        $labelStyle = ['size' => 10, 'underline' => 'single'];
        if ($boldLabel) {
            $labelStyle['bold'] = true;
        }
        $row->addCell(3200)->addText($label, $labelStyle, ['alignment' => $labelAlign]);
        $row->addCell(6800)->addText($value, ['size' => 10, 'underline' => 'single']);
    }

    private function addManualBlock(\PhpOffice\PhpWord\Element\Section $section, string $title, ?string $text): void
    {
        if ($text === null || trim($text) === '') {
            return;
        }

        $section->addText($title, ['bold' => true, 'size' => 10]);
        $section->addText($text, ['size' => 10]);
        $section->addTextBreak(1);
    }
}
