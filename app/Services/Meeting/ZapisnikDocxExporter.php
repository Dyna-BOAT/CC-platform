<?php

namespace App\Services\Meeting;

use App\Models\MeetingZapisnik;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;

class ZapisnikDocxExporter
{
    public function exportToTempFile(MeetingZapisnik $z): string
    {
        if (MeetingZapisnik::normalizeMeetingType($z->meeting_type) !== 'koordinacioni') {
            return $this->exportGeneric($z);
        }

        $templatePath = resource_path('templates/DI.OB.01-zapisnik-template.docx');
        if (! is_readable($templatePath)) {
            throw new RuntimeException('DI.OB.01 Word šablon nije pronađen.');
        }

        $z->loadMissing(['project:id,name', 'user:id,name']);
        $template = new TemplateProcessor($templatePath);
        $projectName = $z->project?->name ?? '—';
        $meetingDate = $z->meeting_date?->format('d.m.Y') ?? '—';
        $recordDate = $z->record_date?->format('d.m.Y') ?? now()->format('d.m.Y');
        $meetingNumber = trim((string) $z->meeting_number);
        if ($meetingNumber === '') {
            $meetingNumber = sprintf('%03d/%s', $z->id, $z->meeting_date?->format('y') ?? now()->format('y'));
        }

        $subject = trim((string) ($z->title ?: $z->meetingTypeLabel()));
        if ($projectName !== '—' && ! str_contains(mb_strtolower($subject), mb_strtolower($projectName))) {
            $subject .= ' — '.$projectName;
        }

        $values = [
            'document_title' => 'ZAPISNIK SA SASTANKA '.$meetingNumber.'/'.$meetingDate,
            'meeting_number' => $meetingNumber,
            'storage_location' => $z->storage_location ?: 'Server',
            'subject' => $subject,
            'project' => $projectName,
            'meeting_date' => $meetingDate,
            'location' => $z->location ?: '—',
            'participants' => $this->multilineNames($z->participants),
            'absent_participants' => $this->multilineNames($z->absent_participants),
            'start_time' => $this->timeValue($z->start_time),
            'end_time' => $this->timeValue($z->end_time),
            'record_date' => $recordDate,
            'prepared_by' => $z->prepared_by ?: ($z->user?->name ?? '—'),
            'distribution_list' => $z->distribution_list ?: 'Učesnicima sastanka, Uprava kompanije',
        ];
        foreach ($values as $name => $value) {
            $template->setValue($name, $value);
        }

        $rows = $this->contentRows($z);
        $template->cloneRow('tema', count($rows));
        foreach ($rows as $index => $row) {
            $number = $index + 1;
            foreach (['tema', 'konstatacije', 'akcija', 'odgovoran', 'rok'] as $field) {
                $template->setValue($field.'#'.$number, $row[$field]);
            }
        }

        $tmp = tempnam(sys_get_temp_dir(), 'zapisnik_');
        $path = $tmp.'.docx';
        @unlink($tmp);
        $template->saveAs($path);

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

        $section->addText('STRUCTURA CONCEPT', ['bold' => true, 'size' => 14], ['alignment' => Jc::CENTER]);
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
            $run->addText((string) $value);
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

        $tmp = tempnam(sys_get_temp_dir(), 'zapisnik_');
        $path = $tmp.'.docx';
        @unlink($tmp);
        \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007')->save($path);

        return $path;
    }

    /**
     * @return list<array{tema:string, konstatacije:string, akcija:string, odgovoran:string, rok:string}>
     */
    private function contentRows(MeetingZapisnik $z): array
    {
        if (MeetingZapisnik::normalizeMeetingType($z->meeting_type) === 'koordinacioni') {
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
        $sections = $this->parseThemeSections($z->conclusions);
        $actions = $this->actionsByTheme($z->action_items);
        $rows = [];
        $always = ['DINAMIKA IZVOĐENJA', 'KAŠNJENJE RADOVA'];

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
            'konstatacije' => trim((string) $z->conclusions) ?: '—',
            'akcija' => '',
            'odgovoran' => '',
            'rok' => '',
        ]];
    }

    /**
     * @return array<string, string>
     */
    private function parseThemeSections(?string $text): array
    {
        $out = [];
        $current = null;
        foreach (preg_split('/\R/u', trim((string) $text)) ?: [] as $line) {
            $trim = trim($line);
            $matched = null;
            foreach (MeetingZapisnik::KOORDINACIONI_TEME as $tema) {
                if (mb_strtoupper($trim) === $tema) {
                    $matched = $tema;
                    break;
                }
            }
            if ($matched !== null) {
                $current = $matched;
                $out[$current] = $out[$current] ?? '';
                continue;
            }
            if ($current === null) {
                continue;
            }
            $out[$current] .= ($out[$current] !== '' ? "\n" : '').$line;
        }

        return $out;
    }

    /**
     * @return array<string, array{akcija:string, odgovoran:string, rok:string}>
     */
    private function actionsByTheme(?string $text): array
    {
        $grouped = [];
        foreach ($this->actionLines($text) as $row) {
            $hay = $row['akcija'].' '.$row['odgovoran'];
            $tema = 'RAZNO';
            foreach (MeetingZapisnik::KOORDINACIONI_TEME as $candidate) {
                if (str_contains(mb_strtoupper($hay), $candidate)) {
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

    private function timeValue(?string $value): string
    {
        $value = trim((string) $value);

        return $value !== '' ? substr($value, 0, 5) : '—';
    }
}
