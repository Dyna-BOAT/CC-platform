<?php

namespace App\Services\Meeting;

use App\Models\MeetingZapisnik;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;
use Throwable;
use ZipArchive;

class ZapisnikDocxExporter
{
    public function exportToTempFile(MeetingZapisnik $z): string
    {
        if (! $z->isCoordinationMeeting()) {
            return $this->exportGeneric($z);
        }

        $rows = $this->contentRows($z);
        $templatePath = resource_path('templates/DI.OB.01-zapisnik-template.docx');
        if (is_readable($templatePath) && ! $this->hasAttachments($z)) {
            try {
                return $this->exportFromTemplate($z, $templatePath, $rows);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $this->exportCoordinationPhpWord($z, $rows);
    }

    /**
     * @param  list<array{tema:string, konstatacije:string, akcija:string, odgovoran:string, rok:string}>  $rows
     */
    private function exportFromTemplate(MeetingZapisnik $z, string $templatePath, array $rows): string
    {
        $z->loadMissing(['project:id,name', 'user:id,name']);
        $previousEscape = Settings::isOutputEscapingEnabled();
        Settings::setOutputEscapingEnabled(true);

        try {
            $template = new TemplateProcessor($templatePath);
            foreach ($this->headerValues($z) as $name => $value) {
                $template->setValue($name, $this->sanitizeText($value));
            }

            $safeRows = [];
            foreach ($rows as $row) {
                $safeRows[] = [
                    'tema' => $this->sanitizeText($row['tema']),
                    'konstatacije' => $this->sanitizeText($row['konstatacije']),
                    'akcija' => $this->sanitizeText($row['akcija']),
                    'odgovoran' => $this->sanitizeText($row['odgovoran']),
                    'rok' => $this->sanitizeText($row['rok']),
                ];
            }

            $template->cloneRowAndSetValues('tema', $safeRows);
            $path = $this->tempDocxPath();
            $template->saveAs($path);
            $this->assertValidDocx($path);

            return $path;
        } finally {
            Settings::setOutputEscapingEnabled($previousEscape);
        }
    }

    /**
     * @param  list<array{tema:string, konstatacije:string, akcija:string, odgovoran:string, rok:string}>  $rows
     */
    private function exportCoordinationPhpWord(MeetingZapisnik $z, array $rows): string
    {
        $z->loadMissing(['project:id,name', 'user:id,name']);
        $phpWord = new PhpWord();
        $phpWord->setDefaultFontName('Arial');
        $phpWord->setDefaultFontSize(10);
        $section = $phpWord->addSection([
            'marginTop' => 900,
            'marginBottom' => 900,
            'marginLeft' => 1134,
            'marginRight' => 1134,
        ]);

        $values = $this->headerValues($z);
        $this->addBrandHeading($section, 12);
        $section->addText($values['document_title'], ['bold' => true, 'size' => 14], ['alignment' => Jc::CENTER]);
        $section->addTextBreak(1);

        foreach ([
            'Sastanak broj' => $values['meeting_number'],
            'Mesto čuvanja/Fajl' => $values['storage_location'],
            'Predmet sastanka' => $values['subject'],
            'Projekat' => $values['project'],
            'Datum održavanja sastanka' => $values['meeting_date'],
            'Mesto održavanja' => $values['location'],
            'Prisutni' => $values['participants'],
            'Odsutni' => $values['absent_participants'],
            'Zapisnik vodio' => $values['prepared_by'],
            'Datum izrade' => $values['record_date'],
            'Dostavljeno' => $values['distribution_list'],
        ] as $label => $value) {
            $run = $section->addTextRun();
            $run->addText($label.': ', ['bold' => true]);
            $this->addMultilineRun($run, $value);
        }

        $section->addTextBreak(1);
        $table = $section->addTable([
            'borderSize' => 6,
            'borderColor' => '000000',
            'cellMargin' => 80,
            'width' => 100 * 50,
            'unit' => 'pct',
        ]);
        $table->addRow();
        foreach (['Tema', 'Konstatacije / zaključci', 'Akcija', 'Odgovoran', 'Rok'] as $heading) {
            $table->addCell(1800, ['bgColor' => 'D9D9D9'])->addText($heading, ['bold' => true, 'size' => 9]);
        }
        foreach ($rows as $row) {
            $table->addRow();
            $table->addCell(1800)->addText($row['tema'], ['bold' => true, 'size' => 9]);
            foreach (['konstatacije', 'akcija', 'odgovoran', 'rok'] as $field) {
                $cell = $table->addCell(1800);
                $this->addMultilineCell($cell, $row[$field]);
            }
        }

        $this->appendAttachmentsSection($section, $z);

        $path = $this->tempDocxPath();
        \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007')->save($path);
        $this->assertValidDocx($path);

        return $path;
    }

    private function exportGeneric(MeetingZapisnik $z): string
    {
        $z->loadMissing(['project:id,name']);

        $phpWord = new PhpWord();
        $phpWord->setDefaultFontName('Arial');
        $phpWord->setDefaultFontSize(11);

        $section = $phpWord->addSection([
            'marginTop' => 900,
            'marginBottom' => 900,
            'marginLeft' => 1134,
            'marginRight' => 1134,
        ]);

        $this->addBrandHeading($section, 14);
        $section->addTextBreak(1);
        $section->addText(
            mb_strtoupper($z->title ?: 'Zapisnik sa sastanka'),
            ['bold' => true, 'size' => 16],
            ['alignment' => Jc::CENTER]
        );
        $section->addTextBreak(1);

        foreach ([
            'Tip sastanka' => $z->meetingTypeLabel(),
            'Projekat' => $z->project?->name ?? '—',
            'Datum' => $z->meeting_date?->format('d.m.Y') ?? '—',
            'Mesto' => $z->location ?: '—',
            'Učesnici' => $z->participants ?: '—',
        ] as $label => $value) {
            $run = $section->addTextRun();
            $run->addText($label.': ', ['bold' => true]);
            $this->addMultilineRun($run, (string) $value);
        }

        foreach ([
            '1. Dnevni red / agenda' => $z->agenda ?: '—',
            '2. Tok sastanka' => $z->transcript ?: '—',
            '3. Zaključci' => $z->conclusions ?: '—',
            '4. Aktivnosti / zadaci' => $z->action_items ?: '—',
        ] as $heading => $body) {
            $section->addTextBreak(1);
            $section->addText($heading, ['bold' => true, 'size' => 12, 'underline' => 'single']);
            foreach (preg_split('/\R/u', (string) $body) ?: [] as $line) {
                $section->addText($line !== '' ? $line : ' ');
            }
        }

        $this->appendAttachmentsSection($section, $z);

        $path = $this->tempDocxPath();
        \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007')->save($path);
        $this->assertValidDocx($path);

        return $path;
    }

    /** @return array<string, string> */
    private function headerValues(MeetingZapisnik $z): array
    {
        $projectName = $z->project?->name ?? '—';
        $meetingDate = $z->meeting_date?->format('d.m.Y') ?? '—';
        $recordDate = $z->record_date?->format('d.m.Y') ?? now()->format('d.m.Y');
        $meetingNumber = trim((string) $z->meeting_number);
        if ($meetingNumber === '') {
            $meetingNumber = sprintf('%03d/%s', $z->id ?: 0, $z->meeting_date?->format('y') ?? now()->format('y'));
        }

        $subject = trim((string) ($z->title ?: $z->meetingTypeLabel()));
        if ($projectName !== '—' && ! str_contains(mb_strtolower($subject), mb_strtolower($projectName))) {
            $subject .= ' — '.$projectName;
        }

        return [
            'document_title' => 'ZAPISNIK SA SASTANKA '.$meetingNumber.'/'.$meetingDate,
            'meeting_number' => $meetingNumber,
            'storage_location' => $z->storage_location ?: 'Server',
            'subject' => $subject,
            'project' => $projectName,
            'meeting_date' => $meetingDate,
            'location' => $z->location ?: '—',
            'participants' => $this->multilineNames($z->participants),
            'absent_participants' => $this->multilineNames($z->absent_participants),
            'record_date' => $recordDate,
            'prepared_by' => $z->prepared_by ?: ($z->user?->name ?? '—'),
            'distribution_list' => $z->distribution_list ?: 'Učesnicima sastanka, Uprava kompanije',
        ];
    }

    /**
     * @return list<array{tema:string, konstatacije:string, akcija:string, odgovoran:string, rok:string}>
     */
    public function contentRows(MeetingZapisnik $z): array
    {
        if ($z->isCoordinationMeeting()) {
            return $this->koordinacioniThemeRows($z);
        }

        $topics = $this->listLines($z->agenda);
        $conclusions = $this->listLines($z->conclusions);
        $actions = $this->actionLines($z->action_items);
        $count = max(count($topics), count($conclusions), count($actions), 1);
        $rows = [];

        for ($i = 0; $i < min($count, 40); $i++) {
            $action = $actions[$i] ?? ['akcija' => '', 'odgovoran' => '', 'rok' => ''];
            $rows[] = [
                'tema' => $topics[$i] ?? ($i === 0 ? 'OSTALO' : ''),
                'konstatacije' => $conclusions[$i] ?? '',
                'akcija' => $action['akcija'],
                'odgovoran' => $action['odgovoran'],
                'rok' => $action['rok'],
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{tema:string, konstatacije:string, akcija:string, odgovoran:string, rok:string}>
     */
    private function koordinacioniThemeRows(MeetingZapisnik $z): array
    {
        $source = trim((string) ($z->conclusions ?: ''));
        if ($source === '') {
            $source = trim((string) ($z->transcript ?: ''));
        }

        $sections = $this->parseThemeSections($source);
        $actions = $this->actionsByTheme($z->action_items);
        $matched = array_filter($sections, fn (string $body) => trim($body) !== '');

        if ($matched === [] && $source !== '') {
            $action = $actions['RAZNO'] ?? ['akcija' => '', 'odgovoran' => '', 'rok' => ''];

            return [[
                'tema' => 'RAZNO',
                'konstatacije' => $source,
                'akcija' => $action['akcija'],
                'odgovoran' => $action['odgovoran'],
                'rok' => $action['rok'],
            ]];
        }

        $always = ['DINAMIKA IZVOĐENJA', 'KAŠNJENJE RADOVA'];
        $rows = [];
        foreach (MeetingZapisnik::KOORDINACIONI_TEME as $tema) {
            $body = trim((string) ($sections[$tema] ?? ''));
            $action = $actions[$tema] ?? ['akcija' => '', 'odgovoran' => '', 'rok' => ''];
            if ($body === '' && $action['akcija'] === '' && ! in_array($tema, $always, true)) {
                continue;
            }
            $rows[] = [
                'tema' => $tema,
                'konstatacije' => $body !== '' ? $body : 'Nije posebno konstatovano na ovom sastanku.',
                'akcija' => $action['akcija'],
                'odgovoran' => $action['odgovoran'],
                'rok' => $action['rok'],
            ];
        }

        return $rows !== [] ? $rows : [[
            'tema' => 'RAZNO',
            'konstatacije' => $source !== '' ? $source : '—',
            'akcija' => '',
            'odgovoran' => '',
            'rok' => '',
        ]];
    }

    /**
     * @return array<string, string>
     */
    public function parseThemeSections(?string $text): array
    {
        $out = [];
        $current = null;
        foreach (preg_split('/\R/u', trim((string) $text)) ?: [] as $line) {
            $matched = $this->matchThemeHeading($line);
            if ($matched !== null) {
                $current = $matched;
                $out[$current] = $out[$current] ?? '';
                continue;
            }
            if ($current === null) {
                $current = 'RAZNO';
                $out[$current] = $out[$current] ?? '';
            }
            $out[$current] .= ($out[$current] !== '' ? "\n" : '').$line;
        }

        return $out;
    }

    private function matchThemeHeading(string $line): ?string
    {
        $trim = trim($line);
        if ($trim === '') {
            return null;
        }

        $trim = preg_replace('/^#{1,6}\s+/u', '', $trim) ?? $trim;
        $trim = preg_replace('/^\s*(?:\d+[.)]|[-•*])\s+/u', '', $trim) ?? $trim;
        $trim = trim($trim, " \t:-");
        $upper = mb_strtoupper($trim);

        foreach (MeetingZapisnik::KOORDINACIONI_TEME as $tema) {
            if ($upper === $tema) {
                return $tema;
            }
        }

        return null;
    }

    /**
     * @return array<string, array{akcija:string, odgovoran:string, rok:string}>
     */
    private function actionsByTheme(?string $text): array
    {
        $grouped = [];
        foreach ($this->actionLines($text) as $row) {
            $hay = mb_strtoupper($row['akcija'].' '.$row['odgovoran']);
            $tema = 'RAZNO';
            foreach (MeetingZapisnik::KOORDINACIONI_TEME as $candidate) {
                if (str_contains($hay, $candidate) || str_contains(mb_strtoupper($row['akcija']), $candidate)) {
                    $tema = $candidate;
                    break;
                }
            }
            $grouped[$tema][] = $row;
        }

        $out = [];
        foreach ($grouped as $tema => $rows) {
            $out[$tema] = [
                'akcija' => implode("\n", array_map(fn ($r) => $r['akcija'], $rows)),
                'odgovoran' => implode("\n", array_filter(array_map(fn ($r) => $r['odgovoran'], $rows))),
                'rok' => implode("\n", array_filter(array_map(fn ($r) => $r['rok'], $rows))),
            ];
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function listLines(?string $text): array
    {
        $lines = preg_split('/\R+/u', trim((string) $text)) ?: [];

        return array_values(array_filter(array_map(function (string $line): string {
            return trim((string) preg_replace('/^\s*(?:[-•*]|\d+[.)])\s*/u', '', $line));
        }, $lines), fn (string $line) => $line !== ''));
    }

    /**
     * @return list<array{akcija:string, odgovoran:string, rok:string}>
     */
    private function actionLines(?string $text): array
    {
        $out = [];
        foreach ($this->listLines($text) as $line) {
            $parts = preg_split('/\s+[—–]\s+/u', $line) ?: [];
            if (count($parts) >= 3) {
                $out[] = [
                    'odgovoran' => trim((string) $parts[0]),
                    'akcija' => trim((string) $parts[1]),
                    'rok' => preg_replace('/^rok:\s*/iu', '', trim(implode(' — ', array_slice($parts, 2)))) ?? '',
                ];
            } else {
                $out[] = ['akcija' => $line, 'odgovoran' => '', 'rok' => ''];
            }
        }

        return $out;
    }

    private function multilineNames(?string $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '—';
        }

        return trim((string) preg_replace('/\s*;\s*/u', "\n", $value));
    }

    private function sanitizeText(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? $value;

        return $value;
    }

    private function addMultilineRun(\PhpOffice\PhpWord\Element\TextRun $run, string $value): void
    {
        $parts = preg_split('/\R/u', $value) ?: [$value];
        foreach ($parts as $i => $part) {
            if ($i > 0) {
                $run->addTextBreak();
            }
            $run->addText($part !== '' ? $part : ' ');
        }
    }

    private function addMultilineCell(\PhpOffice\PhpWord\Element\Cell $cell, string $value): void
    {
        $parts = preg_split('/\R/u', $value) ?: [''];
        foreach ($parts as $part) {
            $cell->addText($part !== '' ? $part : ' ', ['size' => 9]);
        }
    }

    private function hasAttachments(MeetingZapisnik $z): bool
    {
        $attachments = is_array($z->attachments) ? $z->attachments : [];

        return $attachments !== [];
    }

    private function appendAttachmentsSection(\PhpOffice\PhpWord\Element\Section $section, MeetingZapisnik $z): void
    {
        $attachments = is_array($z->attachments) ? $z->attachments : [];
        if ($attachments === []) {
            return;
        }

        $section->addPageBreak();
        $section->addText('Prilozi', ['bold' => true, 'size' => 12, 'underline' => 'single']);

        foreach ($attachments as $index => $attachment) {
            $section->addTextBreak(1);
            $section->addText(
                sprintf('%d. %s', $index + 1, trim((string) ($attachment['name'] ?? 'Prilog')) ?: 'Prilog'),
                ['bold' => true, 'size' => 11]
            );

            $diskPath = trim((string) ($attachment['disk_path'] ?? ''));
            if ($diskPath === '' || ! is_readable(storage_path('app/'.$diskPath))) {
                $section->addText('Prilog je evidentiran, ali fajl trenutno nije dostupan u lokalnom skladištu.', ['italic' => true, 'size' => 10]);
                continue;
            }

            $mime = strtolower((string) ($attachment['mime'] ?? ''));
            if (! str_starts_with($mime, 'image/')) {
                $section->addText('Prilog nije slika i nije moguće prikazati pregled u Word dokumentu.', ['italic' => true, 'size' => 10]);
                continue;
            }

            try {
                $section->addImage(storage_path('app/'.$diskPath), [
                    'width' => 520,
                    'alignment' => Jc::CENTER,
                ]);
            } catch (Throwable $e) {
                report($e);
                $section->addText('Prilog nije moguće umetnuti u Word dokument.', ['italic' => true, 'size' => 10]);
            }
        }
    }

    private function tempDocxPath(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'zapisnik_');
        $path = $tmp.'.docx';
        @unlink($tmp);

        return $path;
    }

    public function assertValidDocx(string $path): void
    {
        if (! is_readable($path)) {
            throw new RuntimeException('Generisani Word fajl nije sačuvan.');
        }

        $zip = new ZipArchive();
        $opened = $zip->open($path, ZipArchive::CHECKCONS);
        if ($opened !== true) {
            throw new RuntimeException('Generisani Word nije validan ZIP (kod '.$opened.').');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if (! is_string($xml) || trim($xml) === '') {
            throw new RuntimeException('Generisani Word nema document.xml.');
        }

        $previous = libxml_use_internal_errors(true);
        $ok = simplexml_load_string($xml) !== false;
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $ok) {
            throw new RuntimeException('Generisani Word ima neispravan XML — Microsoft Word ne može da ga otvori.');
        }
    }

    private function addBrandHeading(\PhpOffice\PhpWord\Element\Section $section, int $size): void
    {
        $brand = app(\App\Services\CompanyBrandService::class);
        $logo = $brand->logoAbsolutePath();
        if (is_file($logo)) {
            $section->addImage($logo, [
                'width' => 160,
                'height' => 60,
                'alignment' => Jc::CENTER,
            ]);
        }

        $section->addText($brand->displayName(), ['bold' => true, 'size' => $size], ['alignment' => Jc::CENTER]);
    }
}
