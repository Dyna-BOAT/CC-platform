<?php

namespace App\Services\Predmer;

use App\Http\Adapter\TenderStorage;

class TenderPredmerFileCollector
{
    public function __construct(private readonly TenderStorage $storage) {}

    /**
     * @param  list<string>  $excludeDirNames
     * @return list<array{path: string, name: string, extension: string, source_label?: string}>
     */
    public function collect(string $folderPath, array $excludeDirNames = [], ?string $sourceLabel = null): array
    {
        $exclude = array_map(fn ($n) => mb_strtolower(trim($n)), $excludeDirNames);
        $files = [];
        $this->walk(trim($folderPath, '/'), $exclude, $files, $sourceLabel);

        return $files;
    }

    /**
     * @param  list<array{path: string, label: string, exclude_dirs?: list<string>}>  $scanPaths
     * @return list<array{path: string, name: string, extension: string, source_label: string}>
     */
    public function collectFromSources(array $scanPaths): array
    {
        $merged = [];
        $seen = [];

        foreach ($scanPaths as $source) {
            $path = (string) ($source['path'] ?? '');
            if ($path === '') {
                continue;
            }
            $label = (string) ($source['label'] ?? 'izvor');
            $exclude = $source['exclude_dirs'] ?? [];
            foreach ($this->collect($path, $exclude, $label) as $file) {
                $key = $file['path'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $merged[] = $file;
            }
        }

        return $merged;
    }

    /**
     * @param  list<string>  $excludeDirNames
     * @param  list<array{path: string, name: string, extension: string, source_label?: string}>  $files
     */
    private function walk(string $folderPath, array $excludeDirNames, array &$files, ?string $sourceLabel): void
    {
        try {
            $items = $this->storage->listContents($folderPath, false);
        } catch (\Throwable) {
            return;
        }

        foreach ($items as $item) {
            if (! method_exists($item, 'type')) {
                continue;
            }

            if ($item->type() === 'dir') {
                $dirName = mb_strtolower(basename($item->path()));
                if (in_array($dirName, $excludeDirNames, true)) {
                    continue;
                }
                $this->walk($item->path(), $excludeDirNames, $files, $sourceLabel);

                continue;
            }

            if ($item->type() !== 'file') {
                continue;
            }

            $path = $item->path();
            $name = basename($path);
            if (str_starts_with($name, '~$')) {
                continue;
            }

            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            if (! in_array($ext, ['xlsx', 'xls', 'csv', 'zip', 'pdf'], true)) {
                continue;
            }

            $entry = [
                'path' => $path,
                'name' => $name,
                'extension' => $ext,
            ];
            if ($sourceLabel !== null) {
                $entry['source_label'] = $sourceLabel;
            }
            $files[] = $entry;
        }
    }
}
