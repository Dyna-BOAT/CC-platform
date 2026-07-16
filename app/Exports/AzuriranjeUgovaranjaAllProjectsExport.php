<?php

namespace App\Exports;

use App\Models\Project;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class AzuriranjeUgovaranjaAllProjectsExport implements WithMultipleSheets
{
    /**
     * @param array<int, array<int, mixed>> $projectRows
     * @param array<int, bool> $projectFinancialVisibility
     */
    public function __construct(
        protected array $projectRows,
        protected array $projectFinancialVisibility,
    ) {
    }

    public function sheets(): array
    {
        $sheets = [];

        foreach ($this->projectRows as $projectId => $rows) {
            $project = Project::find($projectId);
            if (! $project) {
                continue;
            }

            $sheets[] = new AzuriranjeUgovaranjaExport(
                $rows,
                (string) ($project->name ?? ''),
                null,
                (bool) ($this->projectFinancialVisibility[$projectId] ?? false),
                (string) ($project->name ?? ''),
            );
        }

        return $sheets;
    }
}
