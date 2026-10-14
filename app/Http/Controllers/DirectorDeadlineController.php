<?php

namespace App\Http\Controllers;

use App\Services\DirectorDeadlineOverviewService;
use App\Support\UserRoleAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DirectorDeadlineController extends Controller
{
    public function index(Request $request, DirectorDeadlineOverviewService $overview)
    {
        $user = $request->user();
        abort_unless(
            $user && ($user->hasAnyRole(['admin', 'superadmin']) || $user->hasAnyRole(UserRoleAccess::DIRECTOR_ROLES)),
            403,
            'Pregled rokova je za direktora.'
        );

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
        if (! in_array($source, ['nabavka', 'ugovaranje', 'tender'], true)) {
            $source = '';
        }

        $from = $month->copy()->startOfMonth()->min(now()->subDays(90)->startOfDay());
        $to = $month->copy()->endOfMonth()->max(now()->addDays(120)->endOfDay());
        $data = $overview->collect($from, $to, $source);
        $showAll = $request->boolean('sve');
        $list = array_slice($data['items'], 0, $showAll ? 300 : 12);
        $monthPrefix = $month->format('Y-m');
        $counts = ['kasni' => 0, 'istice' => 0, 'planiran' => 0];
        foreach ($data['items'] as $item) {
            if (! str_starts_with((string) $item['date_key'], $monthPrefix)) {
                continue;
            }
            $tone = (string) $item['tone'];
            if (isset($counts[$tone])) {
                $counts[$tone]++;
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
                    'tone' => $data['days'][$key] ?? null,
                ];
                $cursor->addDay();
            }
            $weeks[] = $week;
        }

        return view('director.deadlines', [
            'month' => $month,
            'weeks' => $weeks,
            'list' => $list,
            'counts' => $counts,
            'total' => count($data['items']),
            'showAll' => $showAll,
            'source' => $source,
            'prevMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->copy()->addMonth()->format('Y-m'),
        ]);
    }
}
