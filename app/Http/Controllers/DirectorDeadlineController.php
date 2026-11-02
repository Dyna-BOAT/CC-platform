<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Tender;
use App\Services\DirectorDeadlineOverviewService;
use App\Support\ProjectDeadlinesAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class DirectorDeadlineController extends Controller
{
    public function index(Request $request, DirectorDeadlineOverviewService $overview)
    {
        abort_unless(
            ProjectDeadlinesAccess::canViewDirectorCalendar($request->user()),
            403,
            'Pregled rokova je za direktora.'
        );

        return $this->renderCalendar($request, $overview, null);
    }

    public function forProject(Request $request, Project $project, DirectorDeadlineOverviewService $overview)
    {
        abort_unless(
            ProjectDeadlinesAccess::canViewProjectCalendar($request->user(), $project),
            403,
            'Nemate pristup kalendaru rokova ovog projekta.'
        );

        return $this->renderCalendar($request, $overview, $project);
    }

    private function renderCalendar(
        Request $request,
        DirectorDeadlineOverviewService $overview,
        ?Project $scopedProject,
    ) {
        $monthRaw = (string) $request->query('mesec', now()->format('Y-m'));
        $month = now()->startOfMonth();
        try {
            $parsed = Carbon::createFromFormat('!Y-m', $monthRaw);
            if ($parsed instanceof Carbon && $parsed->format('Y-m') === $monthRaw) {
                $month = $parsed->startOfMonth();
            }
        } catch (\Throwable) {
            $month = now()->startOfMonth();
        }
        $month->locale('sr');

        $source = (string) $request->query('izvor', '');
        $allowedSources = $scopedProject
            ? ['nabavka', 'ugovaranje']
            : ['nabavka', 'ugovaranje', 'tender'];
        if (! in_array($source, $allowedSources, true)) {
            $source = '';
        }
        $tone = (string) $request->query('ton', '');
        if (! in_array($tone, ['planiran', 'istice', 'kasni'], true)) {
            $tone = '';
        }

        $projectId = $scopedProject?->id;
        $tenderId = null;
        if ($scopedProject === null) {
            $projectId = (int) $request->query('projekat', 0) ?: null;
            $tenderId = (int) $request->query('tender', 0) ?: null;
            if ($projectId) {
                $tenderId = null;
            }
        }

        $from = $month->copy()->startOfMonth()->min(now()->subDays(90)->startOfDay());
        $to = $month->copy()->endOfMonth()->max(now()->addDays(120)->endOfDay());
        // Po projektu: "Sve" = nabavka + ugovaranje (bez rokova tendera).
        $data = ($scopedProject !== null && $source === '')
            ? $this->mergeDeadlineCollections(
                $overview->collect($from, $to, 'nabavka', $projectId, null),
                $overview->collect($from, $to, 'ugovaranje', $projectId, null),
            )
            : $overview->collect($from, $to, $source, $projectId, $tenderId);
        $showAll = $request->boolean('sve');
        $monthPrefix = $month->format('Y-m');
        $counts = ['kasni' => 0, 'istice' => 0, 'planiran' => 0];
        $monthItems = [];
        foreach ($data['items'] as $item) {
            if (! str_starts_with((string) $item['date_key'], $monthPrefix)) {
                continue;
            }
            $itemTone = (string) $item['tone'];
            if (isset($counts[$itemTone])) {
                $counts[$itemTone]++;
            }
            $monthItems[] = $item;
        }
        $visible = $tone === ''
            ? $data['items']
            : array_values(array_filter($monthItems, fn (array $item) => (string) $item['tone'] === $tone));
        $list = array_slice($visible, 0, $showAll ? 300 : 12);
        $dayTones = $data['days'];
        if ($tone !== '') {
            $dayTones = [];
            foreach ($visible as $item) {
                $dayTones[(string) $item['date_key']] = $tone;
            }
        }

        $gridStart = $month->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $weeks = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $key = $cursor->toDateString();
                $week[] = [
                    'day' => $cursor->day,
                    'key' => $key,
                    'in_month' => $cursor->month === $month->month,
                    'today' => $cursor->isToday(),
                    'tone' => $dayTones[$key] ?? null,
                ];
                $cursor->addDay();
            }
            $weeks[] = $week;
        }

        $filterProjects = collect();
        $filterTenders = collect();
        if ($scopedProject === null) {
            if (Schema::hasTable('projects')) {
                $filterProjects = Project::query()
                    ->orderBy('name')
                    ->get(['id', 'name', 'tender_id']);
            }
            if (Schema::hasTable('tenders')) {
                $filterTenders = Tender::query()
                    ->orderBy('name')
                    ->limit(500)
                    ->get(['id', 'name']);
            }
        }

        return view('director.deadlines', [
            'month' => $month,
            'weeks' => $weeks,
            'list' => $list,
            'counts' => $counts,
            'total' => count($visible),
            'showAll' => $showAll,
            'source' => $source,
            'tone' => $tone,
            'prevMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->copy()->addMonth()->format('Y-m'),
            'scopedProject' => $scopedProject,
            'selectedProjectId' => $projectId,
            'selectedTenderId' => $tenderId,
            'filterProjects' => $filterProjects,
            'filterTenders' => $filterTenders,
        ]);
    }

    /**
     * @param  array{items: list<array<string, mixed>>, days: array<string, string>, counts: array{kasni: int, istice: int, planiran: int}, truncated: bool}  $a
     * @param  array{items: list<array<string, mixed>>, days: array<string, string>, counts: array{kasni: int, istice: int, planiran: int}, truncated: bool}  $b
     * @return array{items: list<array<string, mixed>>, days: array<string, string>, counts: array{kasni: int, istice: int, planiran: int}, truncated: bool}
     */
    private function mergeDeadlineCollections(array $a, array $b): array
    {
        $items = array_merge($a['items'], $b['items']);
        usort($items, function (array $x, array $y): int {
            $toneOrder = ['kasni' => 0, 'istice' => 1, 'planiran' => 2];
            $byTone = ($toneOrder[$x['tone']] ?? 9) <=> ($toneOrder[$y['tone']] ?? 9);
            if ($byTone !== 0) {
                return $byTone;
            }

            return strcmp((string) $x['date_key'], (string) $y['date_key']);
        });

        $days = [];
        $counts = ['kasni' => 0, 'istice' => 0, 'planiran' => 0];
        $rank = ['kasni' => 0, 'istice' => 1, 'planiran' => 2];
        foreach ($items as $item) {
            $tone = (string) $item['tone'];
            $counts[$tone] = ($counts[$tone] ?? 0) + 1;
            $key = (string) $item['date_key'];
            $current = $days[$key] ?? null;
            if ($current === null || ($rank[$tone] ?? 9) < ($rank[$current] ?? 9)) {
                $days[$key] = $tone;
            }
        }

        return [
            'items' => $items,
            'days' => $days,
            'counts' => $counts,
            'truncated' => (bool) (($a['truncated'] ?? false) || ($b['truncated'] ?? false)),
        ];
    }
}
