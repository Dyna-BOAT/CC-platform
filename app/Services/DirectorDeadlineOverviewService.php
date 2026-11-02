<?php

namespace App\Services;

use App\Models\PlanNabavka;
use App\Models\PlanUgovaranja;
use App\Models\Tender;
use App\Support\DirectorDeadlineStatus;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DirectorDeadlineOverviewService
{
    /**
     * @param  ''|'nabavka'|'ugovaranje'|'tender'  $source
     * @return array{
     *     items: list<array<string, mixed>>,
     *     days: array<string, string>,
     *     counts: array{kasni: int, istice: int, planiran: int},
     *     truncated: bool
     * }
     */
    public function collect(
        Carbon $from,
        Carbon $to,
        string $source = '',
        ?int $projectId = null,
        ?int $tenderId = null,
    ): array {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $today = Carbon::today();
        $items = [];

        if ($source === '' || $source === 'tender') {
            $this->collectTenders($items, $from, $to, $today, $projectId, $tenderId);
        }
        if ($source === '' || $source === 'nabavka') {
            $this->collectNabavka($items, $from, $to, $today, $projectId, $tenderId);
        }
        if ($source === '' || $source === 'ugovaranje') {
            $this->collectUgovaranje($items, $from, $to, $today, $projectId, $tenderId);
        }

        usort($items, function (array $a, array $b): int {
            $toneOrder = ['kasni' => 0, 'istice' => 1, 'planiran' => 2];
            $byTone = ($toneOrder[$a['tone']] ?? 9) <=> ($toneOrder[$b['tone']] ?? 9);
            if ($byTone !== 0) {
                return $byTone;
            }

            return strcmp((string) $a['date_key'], (string) $b['date_key']);
        });

        $days = [];
        $counts = ['kasni' => 0, 'istice' => 0, 'planiran' => 0];
        foreach ($items as $item) {
            $key = $item['date_key'];
            $tone = $item['tone'];
            $counts[$tone] = ($counts[$tone] ?? 0) + 1;
            $current = $days[$key] ?? null;
            if ($current === null || $this->toneRank($tone) < $this->toneRank($current)) {
                $days[$key] = $tone;
            }
        }

        return [
            'items' => $items,
            'days' => $days,
            'counts' => $counts,
            'truncated' => false,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function collectTenders(
        array &$items,
        Carbon $from,
        Carbon $to,
        Carbon $today,
        ?int $projectId = null,
        ?int $tenderId = null,
    ): void {
        if (! Schema::hasTable('tenders') || ! Schema::hasColumn('tenders', 'rok_za_predaju')) {
            return;
        }

        $query = Tender::query()
            ->whereNotNull('rok_za_predaju')
            ->whereBetween('rok_za_predaju', [$from, $to])
            ->where(function ($q) {
                $q->whereIn('status', ['Aktivan', 'Zamrznut'])
                    ->orWhereNull('status')
                    ->orWhere('status', '');
            })
            ->with('project:id,name,tender_id')
            ->orderBy('rok_za_predaju');

        if ($tenderId) {
            $query->where('id', $tenderId);
        } elseif ($projectId) {
            $query->whereHas('project', fn ($q) => $q->where('id', $projectId));
        }

        foreach ($query->limit(500)->get(['id', 'name', 'status', 'rok_za_predaju']) as $tender) {
            $date = Carbon::parse($tender->rok_za_predaju)->startOfDay();
            $project = $tender->project;
            $this->push(
                $items,
                $date,
                $today,
                'tender',
                'Tender',
                'Rok za dostavu tendera',
                (string) ($project?->name ?: $tender->name),
                (string) ($tender->name ?: 'Tender'),
                'Dostava tenderske dokumentacije',
                false,
                $project ? route('projects.overview', $project) : route('tenders.index'),
                'bi-send',
                $project?->id ? (int) $project->id : null,
                (int) $tender->id
            );
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function collectNabavka(
        array &$items,
        Carbon $from,
        Carbon $to,
        Carbon $today,
        ?int $projectId = null,
        ?int $tenderId = null,
    ): void {
        if (! Schema::hasTable('plan_nabavkas')) {
            return;
        }

        $columns = array_keys(array_filter([
            'datum_ugovaranja' => Schema::hasColumn('plan_nabavkas', 'datum_ugovaranja'),
            'datum_isporuke' => Schema::hasColumn('plan_nabavkas', 'datum_isporuke'),
            'datum_dospeca' => Schema::hasColumn('plan_nabavkas', 'datum_dospeca'),
        ]));
        if ($columns === []) {
            return;
        }

        $labels = [
            'datum_ugovaranja' => 'Rok ugovaranja',
            'datum_isporuke' => 'Rok isporuke',
            'datum_dospeca' => 'Rok dospeća',
        ];

        $query = PlanNabavka::query()->with([
            'project:id,name,tender_id',
            'partner:id,naziv',
        ]);
        if (Schema::hasColumn('plan_nabavkas', 'aktuelno')) {
            $query->where(function ($q) {
                $q->where('aktuelno', true)->orWhereNull('aktuelno');
            });
        }
        if (Schema::hasColumn('plan_nabavkas', 'verzija_br')) {
            $latest = DB::table('plan_nabavkas')
                ->select('project_id', DB::raw('MAX(verzija_br) as verzija_br'))
                ->groupBy('project_id');
            $query->joinSub($latest, 'pn_latest', function ($join) {
                $join->on('plan_nabavkas.project_id', '=', 'pn_latest.project_id')
                    ->on('plan_nabavkas.verzija_br', '=', 'pn_latest.verzija_br');
            })->select('plan_nabavkas.*');
        }
        if ($projectId) {
            $query->where('plan_nabavkas.project_id', $projectId);
        } elseif ($tenderId) {
            $query->whereHas('project', fn ($q) => $q->where('tender_id', $tenderId));
        }
        $query->where(function ($q) use ($columns, $from, $to) {
            foreach ($columns as $column) {
                $q->orWhereBetween($column, [$from->toDateString(), $to->toDateString()]);
            }
        });

        foreach ($query->limit(800)->get() as $row) {
            foreach ($columns as $column) {
                $raw = $row->{$column} ?? null;
                if ($raw === null || $raw === '') {
                    continue;
                }
                $date = Carbon::parse($raw)->startOfDay();
                if ($date->lt($from) || $date->gt($to)) {
                    continue;
                }
                $what = trim((string) ($row->naziv_materijala ?: $row->opis_materijala ?: 'Stavka nabavke'));
                $this->push(
                    $items,
                    $date,
                    $today,
                    'nabavka',
                    'Plan nabavke',
                    $labels[$column] ?? 'Rok nabavke',
                    (string) ($row->project?->name ?: 'Projekat'),
                    (string) ($row->partner?->naziv ?: 'Bez dobavljača'),
                    $what,
                    false,
                    $row->project_id ? route('plan-nabavka.project.show', $row->project_id) : route('nabavke.index'),
                    'bi-box-seam',
                    $row->project_id ? (int) $row->project_id : null,
                    $row->project?->tender_id ? (int) $row->project->tender_id : null
                );
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function collectUgovaranje(
        array &$items,
        Carbon $from,
        Carbon $to,
        Carbon $today,
        ?int $projectId = null,
        ?int $tenderId = null,
    ): void {
        if (! Schema::hasTable('plan_ugovaranjas')) {
            return;
        }

        $labels = array_filter([
            'potpisivanje_ugovora' => Schema::hasColumn('plan_ugovaranjas', 'potpisivanje_ugovora') ? 'Rok potpisivanja ugovora' : null,
            'krajnji_datum_odobrenje_podizvodjaca' => Schema::hasColumn('plan_ugovaranjas', 'krajnji_datum_odobrenje_podizvodjaca') ? 'Rok odobrenja podizvođača' : null,
            'pocetak_ir' => Schema::hasColumn('plan_ugovaranjas', 'pocetak_ir') ? 'Početak radova' : null,
        ]);
        if ($labels === []) {
            return;
        }

        $with = ['project:id,name,tender_id'];
        if (Schema::hasColumn('plan_ugovaranjas', 'poslovni_partner_id')) {
            $with[] = 'poslovniPartner:id,naziv';
        }
        $query = PlanUgovaranja::query()->with($with);
        if ($projectId) {
            $query->where('project_id', $projectId);
        } elseif ($tenderId) {
            $query->whereHas('project', fn ($q) => $q->where('tender_id', $tenderId));
        }
        $query->where(function ($q) use ($labels, $from, $to) {
            foreach (array_keys($labels) as $column) {
                $q->orWhereBetween($column, [$from->toDateString(), $to->toDateString()]);
            }
        });

        foreach ($query->limit(800)->get() as $row) {
            foreach ($labels as $column => $label) {
                $raw = $row->{$column} ?? null;
                if ($raw === null || $raw === '') {
                    continue;
                }
                $date = Carbon::parse($raw)->startOfDay();
                if ($date->lt($from) || $date->gt($to)) {
                    continue;
                }
                $who = '';
                if ($row->relationLoaded('poslovniPartner') && $row->poslovniPartner) {
                    $who = (string) $row->poslovniPartner->naziv;
                }
                $who = trim($who !== '' ? $who : (string) ($row->kooperant ?? ''));
                $what = trim((string) ($row->opis ?: $row->sifra ?: 'Stavka ugovaranja'));
                $this->push(
                    $items,
                    $date,
                    $today,
                    'ugovaranje',
                    'Plan ugovaranja',
                    $label,
                    (string) ($row->project?->name ?: 'Projekat'),
                    $who !== '' ? $who : 'Bez podizvođača',
                    $what,
                    $column === 'pocetak_ir',
                    $row->project_id ? route('plan-ugovaranja-projekta', $row->project_id) : route('projects.index'),
                    $column === 'pocetak_ir' ? 'bi-flag' : 'bi-file-earmark-text',
                    $row->project_id ? (int) $row->project_id : null,
                    $row->project?->tender_id ? (int) $row->project->tender_id : null
                );
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function push(
        array &$items,
        Carbon $date,
        Carbon $today,
        string $source,
        string $sourceLabel,
        string $kind,
        string $project,
        string $who,
        string $what,
        bool $milestone,
        string $url,
        string $icon,
        ?int $projectId = null,
        ?int $tenderId = null,
    ): void {
        $days = (int) round($today->diffInDays($date, false));
        $tone = DirectorDeadlineStatus::tone($days);
        $items[] = [
            'date_key' => $date->toDateString(),
            'date_label' => $date->format('d.m.Y'),
            'days' => $days,
            'tone' => $tone,
            'title' => DirectorDeadlineStatus::title($days, $milestone),
            'source' => $source,
            'source_label' => $sourceLabel,
            'kind' => $kind,
            'project' => $project,
            'project_id' => $projectId,
            'tender_id' => $tenderId,
            'who' => $who,
            'what' => $what,
            'milestone' => $milestone,
            'url' => $url,
            'icon' => $icon,
        ];
    }

    private function toneRank(string $tone): int
    {
        return match ($tone) {
            'kasni' => 0,
            'istice' => 1,
            default => 2,
        };
    }
}
