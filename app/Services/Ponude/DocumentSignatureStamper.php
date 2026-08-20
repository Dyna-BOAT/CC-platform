<?php

namespace App\Services\Ponude;

use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DocumentSignatureStamper
{
    public function stampSpreadsheetContents(string $binary, string $extension, User $user): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'sig_src_');
        $ext = strtolower($extension);
        $src = $tmp.'.'.($ext !== '' ? $ext : 'xlsx');
        @unlink($tmp);
        file_put_contents($src, $binary);

        try {
            $spreadsheet = IOFactory::load($src);
            $this->stampSpreadsheet($spreadsheet, $user);
            $this->addSignatureSheet($spreadsheet, $user);
            $out = tempnam(sys_get_temp_dir(), 'sig_out_').'.xlsx';
            (new Xlsx($spreadsheet))->save($out);
            $contents = (string) file_get_contents($out);
            @unlink($out);

            return $contents;
        } finally {
            @unlink($src);
        }
    }

    public function stampSpreadsheet(Spreadsheet $spreadsheet, User $user): void
    {
        $sheet = $spreadsheet->getActiveSheet();
        $cfg = [
            'width' => max(80, min(420, (int) ($user->signature_width ?: 180))),
            'position' => (string) ($user->signature_default_position ?: 'start_end'),
            'showSigned' => $user->signature_show_signed !== false,
            'showDate' => $user->signature_show_date !== false,
            'showName' => $user->signature_show_name !== false,
            'name' => (string) $user->name,
            'titula' => trim((string) ($user->signature_titula ?? '')),
        ];
        $block = $this->captionLines($cfg);

        $this->placeBlock($sheet, $user, $cfg, $block, 'start');
        $this->placeBlock($sheet, $user, $cfg, $block, 'end');
    }

    private function addSignatureSheet(Spreadsheet $spreadsheet, User $user): void
    {
        $cfg = [
            'width' => max(120, min(420, (int) ($user->signature_width ?: 180))),
            'showSigned' => true,
            'showDate' => $user->signature_show_date !== false,
            'showName' => $user->signature_show_name !== false,
            'name' => (string) $user->name,
            'titula' => trim((string) ($user->signature_titula ?? '')),
        ];
        $sheet = $spreadsheet->getSheetByName('POTPIS');
        if ($sheet) {
            $line = ((int) $sheet->getHighestRow()) + 3;
            $sheet->setCellValue('A'.$line, 'Sledeći potpis');
            $sheet->getStyle('A'.$line)->getFont()->setBold(true);
            $line += 2;
        } else {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle('POTPIS');
            $sheet->setCellValue('A1', 'Digitalni potpis saglasnosti');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $line = 3;
        }
        foreach ($this->captionLines($cfg) as $text) {
            $sheet->setCellValue('A'.$line, $text);
            $sheet->getStyle('A'.$line)->getFont()->setSize(12);
            $line++;
        }
        $imgRow = $line + 1;
        $width = (int) $cfg['width'];
        if ($user->hasPecat()) {
            $this->addImage($sheet, (string) $user->pecatAbsolutePath(), 'A'.$imgRow, (int) round($width * 0.55));
            $imgRow += 6;
        }
        if ($user->hasFaksimil()) {
            $this->addImage($sheet, (string) $user->faksimilAbsolutePath(), 'A'.$imgRow, $width);
        }
        $spreadsheet->setActiveSheetIndex(0);
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @param  list<string>  $lines
     */
    private function placeBlock(Worksheet $sheet, User $user, array $cfg, array $lines, string $which): void
    {
        $highest = max(1, (int) $sheet->getHighestDataRow());
        $row = $which === 'start' ? 1 : ($highest + 3);

        if ($which === 'start') {
            $sheet->insertNewRowBefore(1, 6);
            $row = 1;
        }

        $col = $this->columnForPosition((string) $cfg['position'], $which);
        $lineRow = $row;
        foreach ($lines as $line) {
            $sheet->setCellValue($col.$lineRow, $line);
            $lineRow++;
        }

        $imgRow = $lineRow;
        $width = max(80, min(420, (int) ($cfg['width'] ?? 180)));

        if ($user->hasPecat()) {
            $this->addImage($sheet, (string) $user->pecatAbsolutePath(), $col.$imgRow, (int) round($width * 0.55));
            $imgRow += 4;
        }
        if ($user->hasFaksimil()) {
            $this->addImage($sheet, (string) $user->faksimilAbsolutePath(), $col.$imgRow, $width);
        }
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @return list<string>
     */
    private function captionLines(array $cfg): array
    {
        $lines = [];
        if (! empty($cfg['showSigned'])) {
            $lines[] = 'Potpisano';
        }
        if (! empty($cfg['showDate'])) {
            $lines[] = now()->format('d.m.Y.');
        }
        if (! empty($cfg['showName'])) {
            $name = trim((string) ($cfg['name'] ?? ''));
            $titula = trim((string) ($cfg['titula'] ?? ''));
            if ($name !== '') {
                $lines[] = $titula !== '' ? $name.' · '.$titula : $name;
            }
        }

        return $lines;
    }

    private function columnForPosition(string $position, string $which): string
    {
        if (in_array($position, ['bottom_left', 'top_left'], true)) {
            return 'A';
        }
        if (in_array($position, ['bottom_right', 'top_right'], true)) {
            return 'H';
        }

        return $which === 'end' ? 'A' : 'A';
    }

    private function addImage(Worksheet $sheet, string $path, string $coordinate, int $widthPx): void
    {
        if ($path === '' || ! is_file($path)) {
            return;
        }

        $drawing = new Drawing();
        $drawing->setPath($path);
        $drawing->setCoordinates($coordinate);
        $drawing->setWidth($widthPx);
        $drawing->setOffsetX(4);
        $drawing->setOffsetY(4);
        $drawing->setWorksheet($sheet);
    }
}
