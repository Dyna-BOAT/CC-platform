<?php

namespace App\Services\Predmer;

use App\Http\Adapter\TenderStorage;

class TenderPredmerFileCollector
{
    public function __construct(private readonly TenderStorage $storage) {}

    public function collect(string $folderPath): array
    {
        $files = [];
        foreach ($this->storage->listContents($folderPath, true) as $item) {
            if (!method_exists($item, 'type') || $item->type() !== 'file') {
                continue;
            }
            $ext = strtolower(pathinfo($item->path(), PATHINFO_EXTENSION));
            if (!in_array($ext, ['xlsx', 'xls', 'csv', 'zip'], true)) {
                continue;
            }
            if (str_starts_with(basename($item->path()), '~$')) {
                continue;
            }
            $files[] = ['path' => $item->path(), 'name' => basename($item->path()), 'extension' => $ext];
        }
        return $files;
    }
}
