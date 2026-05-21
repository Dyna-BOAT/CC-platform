<?php

namespace App\Services\Predmer;

use ZipArchive;

class PredmerZipExtractor
{
    public function extractExcelFiles(string $zipPath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('Ne mogu da otvorim ZIP.');
        }
        $dest = sys_get_temp_dir() . '/predmer_zip_' . uniqid('', true);
        mkdir($dest, 0700, true);
        $out = [];
        for ($i = 0; $i < $zip->numFiles && count($out) < 30; $i++) {
            $name = $zip->statIndex($i)['name'] ?? '';
            if (str_contains($name, '..')) {
                continue;
            }
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
                continue;
            }
            if ($zip->extractTo($dest, [$name])) {
                $target = $dest . '/' . basename($name);
                if (is_file($dest . '/' . $name)) {
                    rename($dest . '/' . $name, $target);
                    $out[] = $target;
                }
            }
        }
        $zip->close();
        return $out;
    }
}
