<?php

namespace App\Imports;

use App\Models\PlaceniMaterijalImport;
use App\Models\PlaceniMaterijalStavka;
use App\Support\PlaceniMaterijaliExcelParser;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToArray;

class PlaceniMaterijaliImport implements ToArray
{
    private int $imported = 0;

    public function __construct(
        private readonly ?int $projectId,
        private readonly ?int $userId,
        private readonly ?string $filename
    ) {}

    public function array(array $rows): void
    {
        $layout = PlaceniMaterijaliExcelParser::detectLayout($rows);
        if ($layout['columns'] === []) {
            throw new \RuntimeException('Nije pronađen red zaglavlja u Excel fajlu (očekivane kolone: šifra artikla, naziv artikla, broj dokumenta…).');
        }

        DB::transaction(function () use ($layout) {
            if ($this->projectId) {
                PlaceniMaterijalStavka::query()
                    ->where('project_id', $this->projectId)
                    ->delete();
            } else {
                PlaceniMaterijalStavka::query()->delete();
            }

            $import = PlaceniMaterijalImport::create([
                'project_id' => $this->projectId,
                'source_filename' => $this->filename,
                'row_count' => 0,
                'imported_by' => $this->userId,
            ]);

            $batch = [];
            foreach ($layout['data_rows'] as $row) {
                $payload = PlaceniMaterijaliExcelParser::rowToPayload($row, $layout['columns']);
                if ($payload === null) {
                    continue;
                }

                $batch[] = array_merge($payload, [
                    'import_id' => $import->id,
                    'project_id' => $this->projectId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->imported++;

                if (count($batch) >= 500) {
                    PlaceniMaterijalStavka::insert($batch);
                    $batch = [];
                }
            }

            if ($batch !== []) {
                PlaceniMaterijalStavka::insert($batch);
            }

            $import->update(['row_count' => $this->imported]);
        });
    }

    public function importedCount(): int
    {
        return $this->imported;
    }
}
