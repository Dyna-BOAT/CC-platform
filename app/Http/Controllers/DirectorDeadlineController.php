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
        $tone = (string) $request->query('ton', '');
        if (! in_array($tone, ['planiran', 'istice', 'kasni'], true)) {
            $tone = '';
        }

        $from = $month->copy()->startOfMonth()->min(now()->subDays(90)->startOfDay());
        $to = $month->copy()->endOfMonth()->max(now()->addDays(120)->endOfDay());
        $data = $overview->collect($from, $to, $source);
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
        ]);
    }
}
