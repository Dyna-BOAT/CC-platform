<?php

namespace App\Services;

use PhpOffice\PhpWord\Element\Cell;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;

class ProjectWeeklyReportDocxExporter
{
    /** @var array<string, mixed> */
    private array $tableBorder = [
        'borderSize' => 6,
        'borderColor' => '000000',
        'cellMargin' => 60,
    ];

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
        $this->addReportBody($section, $payload);

        $tmp = tempnam(sys_get_temp_dir(), 'nedeljni_izvestaj_');
        $path = $tmp.'.docx';
        @unlink($tmp);

        $writer = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007');
        $writer->save($path);

        return $path;
    }

    private function addReportBody(Section $section, array $payload): void
    {
        $section->addPageBreak();

        $this->addPercentSection($section, $payload['percent_table'] ?? []);
        $this->addDinamikaSection($section, $payload['manual']['sections'] ?? []);
        $this->addStandaloneSections($section, $payload['manual']['sections'] ?? []);
    }

    private function addPercentSection(Section $section, array $percentTable): void
    {
        $title = (string) config('weekly-report.percent_section_title');
        $section->addTextBreak(1);
        $section->addText($title, ['bold' => true, 'size' => 11, 'underline' => 'single']);
        $section->addTextBreak(1);

        $intro = (string) config('weekly-report.percent_section_intro');
        if ($intro !== '') {
            $section->addText($intro, ['size' => 10]);
            $section->addTextBreak(1);
        }

        $prilogTitle = (string) config('weekly-report.prilog_1_title');
        $section->addText($prilogTitle, ['bold' => true, 'size' => 10], ['alignment' => Jc::CENTER]);
        $section->addTextBreak(1);

        $this->addPercentTable($section, $percentTable);
        $section->addTextBreak(2);
    }

    private function addDinamikaSection(Section $section, array $sections): void
    {
        $title = (string) config('weekly-report.dinamika_section_title', 'DINAMIKA RADOVA');
        $section->addText($title, ['bold' => true, 'size' => 11, 'underline' => 'single']);
        $section->addTextBreak(1);

        $dinamikaKeys = ['mikro_dinamika', 'ag_radovi', 'tt_vik_instalacije', 'ee_instalacije'];
        foreach ($dinamikaKeys as $key) {
            $this->addSubsection($section, $key, $sections[$key] ?? null);
        }
    }

    private function addStandaloneSections(Section $section, array $sections): void
    {
        $ordered = [
            'osnove_crteze',
            'radovi_naredne_dve_nedelje',
            'radovi_kriticni_put',
            'kasnjenja',
            'status_nabavke',
            'projektna_dokumentacija',
            'dodatne_ponude',
            'fotodokumentacija',
        ];

        foreach ($ordered as $key) {
            if ($key === 'status_nabavke') {
                $this->addStatusNabavkeSection($section, $sections[$key] ?? null);
                continue;
            }

            $meta = config('weekly-report.section_fields.'.$key, []);
            if (($meta['docx'] ?? true) === false) {
                continue;
            }

            $label = (string) ($meta['label'] ?? $key);
            $text = $sections[$key] ?? null;

            if ($key === 'osnove_crteze') {
                $section->addTextBreak(1);
                $section->addText($label, ['bold' => true, 'size' => 10, 'underline' => 'single'], ['alignment' => Jc::CENTER]);
                $section->addTextBreak(1);
                if ($text !== null && trim($text) !== '') {
                    $this->addMultilineText($section, $text);
                } else {
                    $section->addText('(crteži / slike se dodaju ručno u Word)', ['italic' => true, 'size' => 9]);
                }
                $section->addTextBreak(2);
                continue;
            }

            $section->addTextBreak(1);
            $heading = str_contains($label, ':') ? $label : $label.':';
            $section->addText($heading, ['bold' => true, 'size' => 10]);
            $section->addTextBreak(1);

            if ($text !== null && trim($text) !== '') {
                $this->addMultilineText($section, $text);
            }

            $section->addTextBreak(2);
        }
    }

    private function addStatusNabavkeSection(Section $section, ?string $customText): void
    {
        $section->addTextBreak(1);
        $section->addText('STATUS NABAVKE MATERIJALA', ['bold' => true, 'size' => 11, 'underline' => 'single']);
        $section->addTextBreak(2);

        if ($customText !== null && trim($customText) !== '') {
            $this->addMultilineText($section, $customText);
            $section->addTextBreak(1);
        }

        foreach (config('weekly-report.prilog_2_registri', []) as $line) {
            $section->addText($line, ['size' => 10], ['alignment' => Jc::CENTER]);
            $section->addTextBreak(2);
        }
    }

    private function addSubsection(Section $section, string $key, ?string $text): void
    {
        $meta = config('weekly-report.section_fields.'.$key, []);
        if (($meta['docx'] ?? true) === false) {
            return;
        }

        $label = (string) ($meta['label'] ?? $key);
        $section->addText($label, ['bold' => true, 'size' => 10]);
        $section->addTextBreak(1);

        if ($text !== null && trim($text) !== '') {
            $this->addMultilineText($section, $text, ['size' => 10]);
        }

        $section->addTextBreak(2);
    }

    private function addMultilineText(Section $section, string $text, array $font = ['size' => 10]): void
    {
        $lines = preg_split("/\r\n|\n|\r/", $text) ?: [];
        foreach ($lines as $line) {
            $section->addText($line, $font);
        }
    }

    /**
     * @param  array<string, mixed>  $percentTable
     */
    private function addPercentTable(Section $section, array $percentTable): void
    {
        $groups = $percentTable['groups'] ?? [];
        $buckets = $percentTable['buckets'] ?? [];
        $asOf = (string) ($percentTable['as_of'] ?? '');

        if ($groups === []) {
            $section->addText('Nema stavki za tabelu procenata.', ['italic' => true, 'size' => 9]);

            return;
        }

        $table = $section->addTable($this->tableBorder);
        $header = $table->addRow();
        $header->addCell(3200)->addText('Grupa / stavka', ['bold' => true, 'size' => 8]);
        $header->addCell(900)->addText('Do '.$asOf, ['bold' => true, 'size' => 8], ['alignment' => Jc::CENTER]);
        foreach ($buckets as $bucket) {
            $header->addCell(900)->addText(
                (string) ($bucket['label'] ?? ''),
                ['bold' => true, 'size' => 7],
                ['alignment' => Jc::CENTER]
            );
        }
        $header->addCell(1100)->addText('Plan IR', ['bold' => true, 'size' => 8], ['alignment' => Jc::CENTER]);
        $header->addCell(1100)->addText('Realni', ['bold' => true, 'size' => 8], ['alignment' => Jc::CENTER]);

        $colCount = 2 + count($buckets) + 2;

        foreach ($groups as $group) {
            $groupRow = $table->addRow();
            $groupRow->addCell(9000, ['gridSpan' => $colCount, 'bgColor' => 'E7E6E6'])
                ->addText((string) ($group['label'] ?? ''), ['bold' => true, 'size' => 8]);

            foreach ($group['vrste'] ?? [] as $vrsta) {
                if (! empty($vrsta['label'])) {
                    $vrstaRow = $table->addRow();
                    $vrstaRow->addCell(9000, ['gridSpan' => $colCount, 'bgColor' => 'F2F2F2'])
                        ->addText((string) $vrsta['label'], ['italic' => true, 'size' => 8]);
                }
                foreach ($vrsta['stavke'] ?? [] as $row) {
                    $this->addPercentDataRow($table, $row, $buckets);
                }
            }

            foreach ($group['stavke'] ?? [] as $row) {
                $this->addPercentDataRow($table, $row, $buckets);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $buckets
     * @param  array<string, mixed>  $row
     */
    private function addPercentDataRow(Table $table, array $row, array $buckets): void
    {
        $dataRow = $table->addRow();
        $dataRow->addCell(3200)->addText((string) ($row['label'] ?? '—'), ['size' => 8]);

        $cum = $row['cumulative']['display'] ?? '—';
        $dataRow->addCell(900)->addText((string) $cum, ['size' => 8], ['alignment' => Jc::CENTER]);

        foreach ($buckets as $bucket) {
            $bk = $bucket['key'] ?? '';
            $val = (float) ($row['buckets'][$bk] ?? 0);
            $display = $val > 0
                ? rtrim(rtrim(number_format($val, 1, '.', ''), '0'), '.').'%'
                : '—';
            $dataRow->addCell(900)->addText($display, ['size' => 8], ['alignment' => Jc::CENTER]);
        }

        $plan = trim(($row['plan_od'] ?? '—').' – '.($row['plan_do'] ?? '—'));
        $real = trim(($row['real_od'] ?? '—').' – '.($row['real_do'] ?? '—'));
        $dataRow->addCell(1100)->addText($plan, ['size' => 7], ['alignment' => Jc::CENTER]);
        $dataRow->addCell(1100)->addText($real, ['size' => 7], ['alignment' => Jc::CENTER]);
    }

    private function addCoverPage(Section $section, array $payload): void
    {
        $cover = $payload['header']['docx_cover'] ?? [];

        $top = $section->addTable($this->tableBorder);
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
        $this->addFormMetaTable($metaCell, $cover);

        $section->addTextBreak(1);

        $info = $section->addTable($this->tableBorder);
        $this->addCoverFieldRow($info, 'DVONEDELJNI IZVEŠTAJ BR.', (string) ($cover['report_number'] ?? '—'));
        $this->addCoverFieldRow($info, 'GRADILIŠTE:', (string) ($cover['gradiliste'] ?? '—'));
        $this->addCoverFieldRow($info, 'Datum:', (string) ($cover['report_date'] ?? '—'));
        $this->addCoverFieldRow($info, 'Broj nedelja:', (string) ($cover['week_number'] ?? '—'));
        $this->addCoverFieldRow($info, 'Mesto:', (string) ($cover['mesto'] ?? '—'));
        $this->addCoverFieldRow($info, 'Predmet izveštaja:', (string) ($cover['predmet_izvestaja'] ?? '—'));
        $this->addCoverFieldRow($info, 'Izveštaj pripremio:', (string) ($cover['izvestaj_pripremio'] ?? '—'));

        $section->addTextBreak(1);
        $section->addText('Status Ugovora:', ['bold' => true, 'underline' => 'single', 'size' => 11]);
        $section->addTextBreak(1);

        $contract = $section->addTable($this->tableBorder);
        $this->addContractRow($contract, 'Broj Ugovora :', (string) ($cover['broj_ugovora'] ?? '—'));
        $this->addContractRow($contract, 'Ugovorni rok:', (string) ($cover['ugovorni_rok'] ?? '—'));
        $this->addContractRow($contract, 'Ugovorne obaveze:', (string) ($cover['ugovorne_obaveze'] ?? '—'));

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

    private function addCoverFieldRow(Table $table, string $label, string $value): void
    {
        $row = $table->addRow();
        $row->addCell(3200)->addText($label, ['bold' => true, 'size' => 10]);
        $row->addCell(6800)->addText($value, ['size' => 10]);
    }

    private function addLogo(Cell $cell): void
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
     */
    private function addFormMetaTable(Cell $parent, array $cover): void
    {
        $meta = $parent->addTable($this->tableBorder);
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
}
