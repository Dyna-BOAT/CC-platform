<?php

namespace App\Services\ProjectAssistant;

use App\Models\Project;
use App\Models\ProjectMesecnoPracenje;
use App\Models\ProjectWeeklyReport;
use App\Services\ProjectWeeklyReportPercentTableService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class ProjectAssistantIzvestajiLoader
{
    /**
     * @return array<string, mixed>
     */
    public function load(Project $project, int $verzija = 0): array
    {
        $izBaze = [
            'nedeljni_poslednji' => null,
            'nedeljni_istorija' => [],
            'mesecno_poslednje' => null,
            'procenat_izvrsenja' => [],
        ];

        if (Schema::hasTable('project_weekly_reports')) {
            $reports = ProjectWeeklyReport::query()
                ->where('project_id', $project->id)
                ->orderByDesc('week_start')
                ->limit(8)
                ->get();

            if ($reports->isNotEmpty()) {
                $latest = $reports->first();
                $izBaze['nedeljni_poslednji'] = [
                    'week_label' => ($latest->week_start?->format('d.m.Y') ?? '').' – '.($latest->week_end?->format('d.m.Y') ?? ''),
                    'rezime_nedelje' => $latest->rezime_nedelje,
                    'sections' => is_array($latest->sections) ? $latest->sections : [],
                    'drive_file_path' => $latest->drive_file_path,
                ];

                $izBaze['nedeljni_istorija'] = $reports->map(fn ($r) => [
                    'week_start' => $r->week_start?->format('Y-m-d'),
                    'week_end' => $r->week_end?->format('Y-m-d'),
                    'drive_file_path' => $r->drive_file_path,
                    'sections' => is_array($r->sections) ? $r->sections : [],
                ])->values()->all();
            }
        }

        $mesecno = ProjectMesecnoPracenje::query()
            ->where('project_id', $project->id)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first();

        if ($mesecno) {
            $izBaze['mesecno_poslednje'] = [
                'period' => sprintf('%02d/%d', $mesecno->month, $mesecno->year),
                'kasnjenje_dana' => $mesecno->kasnjenje_dana,
                'kriticne_pozicije' => $mesecno->kriticne_pozicije,
                'd_dinamika_status_kriticne' => $mesecno->d_dinamika_status_kriticne,
            ];
        }

        if ($verzija > 0 && class_exists(ProjectWeeklyReportPercentTableService::class)) {
            try {
                $weekEnd = Carbon::today();
                $weekStart = $weekEnd->copy()->subDays(6);
                $table = app(ProjectWeeklyReportPercentTableService::class)->build(
                    $project,
                    $verzija,
                    $weekEnd,
                    $weekStart,
                    $weekEnd,
                    [],
                    []
                );
                $izBaze['procenat_izvrsenja'] = $table['rows'] ?? $table;
            } catch (\Throwable) {
                $izBaze['procenat_izvrsenja'] = [];
            }
        }

        return [
            'iz_baze' => $izBaze,
            'sa_drivea' => [],
        ];
    }
}
