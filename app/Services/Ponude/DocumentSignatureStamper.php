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
    public const ACTION_SAGLASNOST = 'saglasnost';
    public const ACTION_REVIZIJA = 'revizija';
    public const ACTION_ODBIJENA = 'odbijena';

    public static function actionTitle(string $action): string
    {
        return match ($action) {
            self::ACTION_SAGLASNOST => 'Odobrio i potpisao',
            self::ACTION_REVIZIJA => 'Vratio na reviziju',
            self::ACTION_ODBIJENA => 'Odbio ponudu',
            default => 'Potpisao',
        };
    }

    /**
     * JPEG/PNG sadržaj sa utisnutim potpisom (vraća JPEG).
     */
    public function stampRasterContents(string $binary, User $user, string $action, ?string $comment = null, string $which = 'end'): string
    {
        if (! $this->canDecodeRaster($binary) || ! function_exists('imagejpeg')) {
            return $binary;
        }
        $im = @imagecreatefromstring($binary);
        if ($im === false) {
            return $binary;
        }
        imagealphablending($im, true);
        imagesavealpha($im, true);
        $this->overlayStamp($im, $user, $action, $comment, $which);
        ob_start();
        imagejpeg($im, null, 90);
        imagedestroy($im);
        $out = (string) ob_get_clean();

        return $out !== '' ? $out : $binary;
    }

    /**
     * @param  list<string>  $pageBinaries  JPEG/PNG stranice
     */
    public function stampRasterPagesToPdf(array $pageBinaries, User $user, string $action, ?string $comment = null): string
    {
        $count = count($pageBinaries);
        $jpegs = [];
        foreach (array_values($pageBinaries) as $i => $bin) {
            $which = 'end';
            if ($count > 1) {
                $which = $i === 0 ? 'start' : ($i === $count - 1 ? 'end' : 'skip');
            }
            if ($which === 'skip') {
                if (! $this->canDecodeRaster((string) $bin) || ! function_exists('imagejpeg')) {
                    $jpegs[] = (string) $bin;
                    continue;
                }
                $page = @imagecreatefromstring((string) $bin);
                if ($page === false) {
                    continue;
                }
                ob_start();
                imagejpeg($page, null, 90);
                imagedestroy($page);
                $jpegs[] = (string) ob_get_clean();
                continue;
            }
            $jpegs[] = $this->stampRasterContents((string) $bin, $user, $action, $comment, $which);
        }

        return app(JpegPdfBuilder::class)->fromJpegBinaries($jpegs);
    }

    public function stampSpreadsheetContents(
        string $binary,
        string $extension,
        User $user,
        string $action = self::ACTION_SAGLASNOST,
        ?string $comment = null
    ): string {
        $tmp = tempnam(sys_get_temp_dir(), 'sig_src_');
        $ext = strtolower($extension);
        $src = $tmp.'.'.($ext !== '' ? $ext : 'xlsx');
        @unlink($tmp);
        file_put_contents($src, $binary);

        try {
            $spreadsheet = IOFactory::load($src);
            $this->stampSpreadsheet($spreadsheet, $user, $action, $comment);
            $this->addSignatureSheet($spreadsheet, $user, $action, $comment);
            $out = tempnam(sys_get_temp_dir(), 'sig_out_').'.xlsx';
            (new Xlsx($spreadsheet))->save($out);
            $contents = (string) file_get_contents($out);
            @unlink($out);

            return $contents;
        } finally {
            @unlink($src);
        }
    }

    public function stampSpreadsheet(
        Spreadsheet $spreadsheet,
        User $user,
        string $action = self::ACTION_SAGLASNOST,
        ?string $comment = null
    ): void {
        $sheet = $spreadsheet->getActiveSheet();
        $cfg = $this->cfg($user, $action, $comment);
        $block = $this->captionLines($cfg);
        $this->placeBlock($sheet, $user, $cfg, $block, 'start');
        $this->placeBlock($sheet, $user, $cfg, $block, 'end');
    }

    /**
     * @param  \GdImage  $im
     */
    private function overlayStamp($im, User $user, string $action, ?string $comment, string $which): void
    {
        $stamp = $this->composeStampImage($user, $action, $comment);
        if ($stamp === false) {
            return;
        }
        $pw = imagesx($im);
        $ph = imagesy($im);
        $sw = imagesx($stamp);
        $sh = imagesy($stamp);
        $maxW = (int) max(140, min((int) round($pw * 0.38), 320));
        $scale = $maxW / max(1, $sw);
        $dw = (int) max(1, round($sw * $scale));
        $dh = (int) max(1, round($sh * $scale));
        $padX = (int) max(12, round($pw * 0.025));
        $padY = (int) max(12, round($ph * 0.025));
        $x = $which === 'start' ? $padX : ($pw - $dw - $padX);
        $y = $which === 'start' ? $padY : ($ph - $dh - $padY);
        imagecopyresampled($im, $stamp, $x, $y, 0, 0, $dw, $dh, $sw, $sh);
        imagedestroy($stamp);
    }

    /**
     * @return \GdImage|false
     */
    private function composeStampImage(User $user, string $action, ?string $comment)
    {
        $lines = $this->captionLines($this->cfg($user, $action, $comment));
        $font = 5;
        $lineH = imagefontheight($font) + 4;
        $textW = 20;
        foreach ($lines as $line) {
            $textW = max($textW, imagefontwidth($font) * strlen($line) + 20);
        }
        $comment = trim((string) $comment);
        if ($comment !== '') {
            $commentLatin = $this->latin(mb_strimwidth($comment, 0, 90, '…'));
            $lines[] = $commentLatin;
            $textW = max($textW, imagefontwidth($font) * strlen($commentLatin) + 20);
        }

        $sig = $this->gdFromPath($user->hasFaksimil() ? $user->faksimilAbsolutePath() : null);
        $pecat = $this->gdFromPath($user->hasPecat() ? $user->pecatAbsolutePath() : null);
        $sigW = $sig ? imagesx($sig) : 0;
        $sigH = $sig ? imagesy($sig) : 0;
        $pecatW = $pecat ? imagesx($pecat) : 0;
        $pecatH = $pecat ? imagesy($pecat) : 0;
        $targetSigW = 240;
        if ($sigW > 0) {
            $sigScale = $targetSigW / $sigW;
            $sigW = $targetSigW;
            $sigH = (int) round($sigH * $sigScale);
        }
        $targetPecatW = 120;
        if ($pecatW > 0) {
            $pecatScale = $targetPecatW / $pecatW;
            $pecatW = $targetPecatW;
            $pecatH = (int) round($pecatH * $pecatScale);
        }

        $width = max($textW, $sigW, $pecatW) + 24;
        $height = 16 + (count($lines) * $lineH) + $pecatH + $sigH + 28;
        $im = imagecreatetruecolor($width, $height);
        if ($im === false) {
            return false;
        }
        imagealphablending($im, false);
        imagesavealpha($im, true);
        $transparent = imagecolorallocatealpha($im, 255, 255, 255, 35);
        imagefilledrectangle($im, 0, 0, $width, $height, $transparent);
        imagealphablending($im, true);
        $black = imagecolorallocate($im, 20, 20, 20);
        $accent = imagecolorallocate($im, 30, 90, 50);
        $y = 10;
        foreach ($lines as $i => $line) {
                    $color = $i === 0 ? $accent : $black;
            imagestring($im, $font, 12, $y, $this->latin($line), $color);
            $y += $lineH;
        }
        $y += 6;
        if ($pecat) {
            imagecopyresampled($im, $pecat, 12, $y, 0, 0, $pecatW, $pecatH, imagesx($pecat), imagesy($pecat));
            $y += $pecatH + 6;
            imagedestroy($pecat);
        }
        if ($sig) {
            imagecopyresampled($im, $sig, 12, $y, 0, 0, $sigW, $sigH, imagesx($sig), imagesy($sig));
            imagedestroy($sig);
        }

        return $im;
    }

    /**
     * @return \GdImage|false
     */
    private function gdFromPath(?string $path)
    {
        if (! $path || ! is_file($path)) {
            return false;
        }
        $data = @file_get_contents($path);
        if ($data === false || $data === '') {
            return false;
        }

        if (! $this->canDecodeRaster($data)) {
            return false;
        }

        return @imagecreatefromstring($data);
    }

    private function canDecodeRaster(string $data): bool
    {
        if (! function_exists('imagecreatefromstring')) {
            return false;
        }
        $info = @getimagesizefromstring($data);
        $mime = is_array($info) ? strtolower((string) ($info['mime'] ?? '')) : '';
        if ($mime !== 'image/jpeg') {
            return true;
        }
        if (function_exists('gd_info')) {
            $gd = gd_info();
            if (array_key_exists('JPEG Support', $gd)) {
                return (bool) $gd['JPEG Support'];
            }
        }

        return defined('IMG_JPG') && function_exists('imagetypes')
            && (imagetypes() & IMG_JPG) === IMG_JPG;
    }

    /**
     * @return array<string, mixed>
     */
    private function cfg(User $user, string $action, ?string $comment): array
    {
        return [
            'width' => max(80, min(420, (int) ($user->signature_width ?: 180))),
            'position' => (string) ($user->signature_default_position ?: 'start_end'),
            'showSigned' => true,
            'showDate' => $user->signature_show_date !== false,
            'showName' => true,
            'name' => (string) $user->name,
            'titula' => trim((string) ($user->signature_titula ?? '')),
            'action' => $action,
            'comment' => $comment,
        ];
    }

    private function addSignatureSheet(
        Spreadsheet $spreadsheet,
        User $user,
        string $action,
        ?string $comment
    ): void {
        $cfg = $this->cfg($user, $action, $comment);
        $title = self::actionTitle($action);
        $sheet = $spreadsheet->getSheetByName('POTPIS');
        if ($sheet) {
            $line = ((int) $sheet->getHighestRow()) + 3;
            $sheet->setCellValue('A'.$line, 'Sledeći potpis');
            $sheet->getStyle('A'.$line)->getFont()->setBold(true);
            $line += 2;
        } else {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle('POTPIS');
            $sheet->setCellValue('A1', $title);
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $line = 3;
        }
        $sheet->setCellValue('A'.$line, $title);
        $sheet->getStyle('A'.$line)->getFont()->setBold(true);
        $line++;
        foreach ($this->captionLines($cfg) as $text) {
            $sheet->setCellValue('A'.$line, $text);
            $line++;
        }
        if (filled($comment)) {
            $sheet->setCellValue('A'.$line, 'Komentar: '.trim((string) $comment));
            $line += 2;
        } else {
            $line++;
        }
        $imgRow = $line;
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
            $sheet->insertNewRowBefore(1, max(8, count($lines) + 6));
            $row = 1;
        }

        $col = $this->columnForPosition((string) $cfg['position'], $which);
        $lineRow = $row;
        foreach ($lines as $line) {
            $sheet->setCellValue($col.$lineRow, $line);
            $sheet->getStyle($col.$lineRow)->getFont()->setBold($lineRow === $row);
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
        $lines = [self::actionTitle((string) ($cfg['action'] ?? 'saglasnost'))];
        if (! empty($cfg['showDate'])) {
            $lines[] = now()->format('d.m.Y. H:i');
        }
        $name = trim((string) ($cfg['name'] ?? ''));
        $titula = trim((string) ($cfg['titula'] ?? ''));
        if ($name !== '') {
            $lines[] = $titula !== '' ? $name.' · '.$titula : $name;
        }

        return $lines;
    }

    private function latin(string $s): string
    {
        return strtr($s, [
            'č' => 'c', 'ć' => 'c', 'š' => 's', 'ž' => 'z', 'đ' => 'dj',
            'Č' => 'C', 'Ć' => 'C', 'Š' => 'S', 'Ž' => 'Z', 'Đ' => 'Dj',
        ]);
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
