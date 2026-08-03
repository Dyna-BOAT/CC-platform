<?php

namespace App\Services\Tender;

use App\Http\Adapter\TenderStorage;
use App\Models\Tender;
use App\Models\TenderDokumentacijaAnaliza;
use App\Models\TenderDokumentacijaAnalizaChecklistItem;
use App\Models\User;
use App\Services\Predmer\PredmerExcelReader;

class TenderDokumentacijaAnalizaService
{
    /** @var list<string> */
    public const ALLOWED_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xlsx', 'xls', 'csv', 'txt', 'rtf', 'odt',
    ];

    /** @var list<array{code: string, label: string}> */
    public const DEFAULT_CHECKLIST = [
        ['code' => 'rokovi', 'label' => 'Svi rokovi iz poziva / JU unešeni i provereni'],
        ['code' => 'obavezna_dokumentacija', 'label' => 'Obavezna dokumentacija kompletirana'],
        ['code' => 'predmer_tu', 'label' => 'Predmer usklađen sa tehničkim opisom / opštim uslovima'],
        ['code' => 'garancije_penali', 'label' => 'Garancije, penali, avans i retencija uračunati u predračun'],
        ['code' => 'reference', 'label' => 'Reference / kvalifikacije proverene'],
        ['code' => 'sporno_reseno', 'label' => 'Sporne stavke rešene ili označene kao prihvaćen rizik'],
        ['code' => 'predracun_rezerve', 'label' => 'Predračun: privremeni radovi, rezerve i troškovi gradilišta provereni'],
    ];

    public function __construct(
        private readonly TenderStorage $storage,
        private readonly PredmerExcelReader $excelReader,
    ) {}

    public function tenderRootPath(Tender $tender): string
    {
        return 'Tenderi/'.$tender->name;
    }

    /**
     * @return list<array{path: string, name: string, extension: string, is_spreadsheet: bool}>
     */
    public function listDriveDocuments(Tender $tender): array
    {
        $root = $this->tenderRootPath($tender);
        $files = [];
        $this->walk($root, $files);

        usort($files, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $files;
    }

    /**
     * @return list<string>
     */
    public function listExcelSheets(string $drivePath): array
    {
        $ext = strtolower(pathinfo($drivePath, PATHINFO_EXTENSION));
        if (! in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            return [];
        }

        $local = $this->storage->downloadToTempFile($drivePath);
        try {
            return $this->excelReader->listSheetNames($local);
        } finally {
            if (is_string($local) && is_file($local)) {
                @unlink($local);
            }
        }
    }

    /**
     * @param  list<array{path: string, name?: string, sheets?: list<string>|null}>  $selectedSources
     */
    public function createAnaliza(Tender $tender, User $user, array $selectedSources): TenderDokumentacijaAnaliza
    {
        $normalized = [];
        foreach ($selectedSources as $source) {
            $path = trim((string) ($source['path'] ?? ''));
            if ($path === '') {
                continue;
            }
            $name = (string) ($source['name'] ?? basename($path));
            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $sheets = $source['sheets'] ?? null;
            if (is_array($sheets)) {
                $sheets = array_values(array_filter(array_map('strval', $sheets), fn ($s) => trim($s) !== ''));
            } else {
                $sheets = null;
            }

            // Spreadsheet bez izabranih sheetova — ne ulazi
            if (in_array($ext, ['xlsx', 'xls', 'csv'], true) && ($sheets === null || $sheets === [])) {
                continue;
            }

            $entry = [
                'path' => $path,
                'name' => $name,
                'extension' => $ext,
            ];
            if ($sheets !== null) {
                $entry['sheets'] = $sheets;
            }
            $normalized[] = $entry;
        }

        if ($normalized === []) {
            throw new \InvalidArgumentException('Izaberite bar jedan dokument (za Excel: bar jedan sheet).');
        }

        $analiza = TenderDokumentacijaAnaliza::query()->create([
            'tender_id' => $tender->id,
            'created_by' => $user->id,
            'status' => TenderDokumentacijaAnaliza::STATUS_QUEUED,
            'selected_sources' => $normalized,
        ]);

        $this->seedDefaultChecklist($analiza);

        return $analiza;
    }

    public function seedDefaultChecklist(TenderDokumentacijaAnaliza $analiza): void
    {
        foreach (self::DEFAULT_CHECKLIST as $i => $item) {
            TenderDokumentacijaAnalizaChecklistItem::query()->create([
                'analiza_id' => $analiza->id,
                'code' => $item['code'],
                'label' => $item['label'],
                'is_checked' => false,
                'is_ai_suggested' => false,
                'sort_order' => $i + 1,
            ]);
        }
    }

    /**
     * @param  list<array{path: string, name: string, extension: string, is_spreadsheet: bool}>  $files
     */
    private function walk(string $folderPath, array &$files): void
    {
        try {
            $items = $this->storage->listContentsReliable($folderPath, false);
        } catch (\Throwable) {
            return;
        }

        foreach ($items as $item) {
            if (! method_exists($item, 'type')) {
                continue;
            }

            if ($item->type() === 'dir') {
                $this->walk($item->path(), $files);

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
            if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                continue;
            }

            $files[] = [
                'path' => $path,
                'name' => $name,
                'extension' => $ext,
                'is_spreadsheet' => in_array($ext, ['xlsx', 'xls', 'csv'], true),
            ];
        }
    }
}
