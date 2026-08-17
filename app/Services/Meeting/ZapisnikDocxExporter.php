<?php

namespace App\Services\Meeting;

use App\Models\MeetingZapisnik;
use PhpOffice\PhpWord\TemplateProcessor;
use RuntimeException;

class ZapisnikDocxExporter
{
    public function exportToTempFile(MeetingZapisnik $z): string
    {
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

    /**
     * @return list<array{tema:string, konstatacije:string, akcija:string, odgovoran:string, rok:string}>
     */
    private function contentRows(MeetingZapisnik $z): array
    {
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
