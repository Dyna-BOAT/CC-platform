<?php

namespace App\Services\Meeting;

use App\Models\MeetingZapisnik;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;

class ZapisnikDocxExporter
{
    public function exportToTempFile(MeetingZapisnik $z): string
    {
        $phpWord = new PhpWord();
        $phpWord->setDefaultFontName('Arial');
        $phpWord->setDefaultFontSize(11);

        $section = $phpWord->addSection([
            'marginTop' => 900,
            'marginBottom' => 900,
            'marginLeft' => 1134,
            'marginRight' => 1134,
        ]);

        $projectName = $z->project?->name ?? '—';
        $title = $z->title ?: 'Zapisnik sa sastanka';

        $section->addText('STRUCTURA CONCEPT', ['bold' => true, 'size' => 14], ['alignment' => Jc::CENTER]);
        $section->addTextBreak(1);
        $section->addText(mb_strtoupper($title), ['bold' => true, 'size' => 16], ['alignment' => Jc::CENTER]);
        $section->addTextBreak(1);

        $meta = [
            'Tip sastanka' => $z->meetingTypeLabel(),
            'Projekat' => $projectName,
            'Datum' => $z->meeting_date?->format('d.m.Y') ?? '—',
            'Mesto' => $z->location ?: '—',
            'Učesnici' => $z->participants ?: '—',
        ];
        foreach ($meta as $label => $value) {
            $run = $section->addTextRun();
            $run->addText($label.': ', ['bold' => true]);
            $run->addText((string) $value);
        }

        $section->addTextBreak(1);
        $this->addHeading($section, '1. Dnevni red / agenda');
        $this->addBody($section, $z->agenda ?: '—');

        $section->addTextBreak(1);
        $this->addHeading($section, '2. Transkript sastanka');
        $this->addBody($section, $z->transcript ?: '—');

        $section->addTextBreak(1);
        $this->addHeading($section, '3. Zaključci');
        $this->addBody($section, $z->conclusions ?: '—');

        $section->addTextBreak(1);
        $this->addHeading($section, '4. Aktivnosti / zadaci');
        $this->addBody($section, $z->action_items ?: '—');

        $attachments = is_array($z->attachments) ? $z->attachments : [];
        if ($attachments !== []) {
            $section->addPageBreak();
            $this->addHeading($section, '5. Prilozi (slike)');
            foreach ($attachments as $i => $att) {
                $path = (string) ($att['path'] ?? '');
                $name = (string) ($att['name'] ?? ('Prilog '.($i + 1)));
                $section->addText(($i + 1).'. '.$name, ['italic' => true, 'size' => 10]);
                if ($path !== '' && is_readable($path)) {
                    try {
                        $section->addImage($path, [
                            'width' => 450,
                            'wrappingStyle' => 'inline',
                        ]);
                    } catch (\Throwable) {
                        $section->addText('[Slika nije učitana: '.$name.']', ['color' => '990000', 'size' => 9]);
                    }
                }
                $section->addTextBreak(1);
            }
        }

        $section->addTextBreak(2);
        $section->addText(
            'Generisano: '.now()->format('d.m.Y H:i').' | eSastanakZapisnik',
            ['size' => 8, 'color' => '666666']
        );

        $tmp = tempnam(sys_get_temp_dir(), 'zapisnik_');
        $path = $tmp.'.docx';
        @unlink($tmp);

        $writer = \PhpOffice\PhpWord\IOFactory::createWriter($phpWord, 'Word2007');
        $writer->save($path);

        return $path;
    }

    private function addHeading($section, string $text): void
    {
        $section->addText($text, ['bold' => true, 'size' => 12, 'underline' => 'single']);
        $section->addTextBreak(0);
    }

    private function addBody($section, string $text): void
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        foreach (explode("\n", $text) as $line) {
            $section->addText($line !== '' ? $line : ' ', ['size' => 11]);
        }
    }
}
