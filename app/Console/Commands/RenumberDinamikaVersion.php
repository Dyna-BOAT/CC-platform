<?php

namespace App\Console\Commands;

use App\Models\DinamikaIzvodjenja;
use App\Models\PlanUgovaranja;
use App\Models\Project;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RenumberDinamikaVersion extends Command
{
    protected $signature = 'dinamika:renumber-version
                            {project_id : ID projekta}
                            {from : Trenutni broj verzije (npr. 2)}
                            {to : Novi broj verzije (npr. 1)}
                            {--force : Izvrši bez potvrde}
                            {--dry-run : Samo prikaži šta bi se menjalo}';

    protected $description = 'Preimenuj broj verzije dinamike izvođenja (npr. 2 → 1)';

    public function handle(): int
    {
        $projectId = (int) $this->argument('project_id');
        $from = (int) $this->argument('from');
        $to = (int) $this->argument('to');
        $dryRun = (bool) $this->option('dry-run');

        if ($from <= 0 || $to <= 0) {
            $this->error('Brojevi verzija moraju biti > 0.');

            return self::FAILURE;
        }
        if ($from === $to) {
            $this->warn('from i to su isti — ništa za menjanje.');

            return self::SUCCESS;
        }

        $project = Project::query()->find($projectId);
        if (! $project) {
            $this->error("Projekat #{$projectId} nije pronađen.");

            return self::FAILURE;
        }

        $this->info("Projekat: #{$project->id} — {$project->name}");
        $this->info("Preimenovanje: v{$from} → v{$to}");

        $fromCount = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $from)
            ->count();

        $toCount = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $to)
            ->count();

        $allVersions = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->distinct()
            ->orderBy('verzija_br')
            ->pluck('verzija_br')
            ->all();

        $this->table(['Izvor (v'.$from.')', 'Cilj (v'.$to.')', 'Sve verzije'], [[
            $fromCount.' stavki',
            $toCount.' stavki',
            $allVersions === [] ? '—' : implode(', ', $allVersions),
        ]]);

        if ($fromCount === 0) {
            $this->warn("Nema stavki u verziji {$from}.");

            return self::SUCCESS;
        }

        if ($toCount > 0) {
            $this->error("Verzija {$to} već postoji ({$toCount} stavki). Prvo je obriši (dinamika:delete-version), pa onda preimenuj.");

            return self::FAILURE;
        }

        $planCount = 0;
        if (Schema::hasColumn('plan_ugovaranjas', 'verzija_dinamike_br')) {
            $planCount = PlanUgovaranja::query()
                ->where('project_id', $projectId)
                ->where('verzija_dinamike_br', $from)
                ->count();
        }

        $changeCount = 0;
        if (Schema::hasTable('dinamika_stavka_changes')) {
            $changeCount = DB::table('dinamika_stavka_changes')
                ->where('project_id', $projectId)
                ->where('verzija_br', $from)
                ->count();
        }

        $this->line("Plan ugovaranja (verzija_dinamike_br={$from}): {$planCount}");
        $this->line("Istorija izmena (dinamika_stavka_changes v{$from}): {$changeCount}");

        if ($dryRun) {
            $this->comment('Dry-run: ništa nije izmenjeno.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Preimenovati v{$from} → v{$to} za {$project->name}?")) {
            $this->warn('Otkazano.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($projectId, $from, $to, $planCount, $changeCount) {
            DinamikaIzvodjenja::query()
                ->where('project_id', $projectId)
                ->where('verzija_br', $from)
                ->update(['verzija_br' => $to]);

            if ($planCount > 0) {
                PlanUgovaranja::query()
                    ->where('project_id', $projectId)
                    ->where('verzija_dinamike_br', $from)
                    ->update(['verzija_dinamike_br' => $to]);
            }

            if ($changeCount > 0) {
                DB::table('dinamika_stavka_changes')
                    ->where('project_id', $projectId)
                    ->where('verzija_br', $from)
                    ->update(['verzija_br' => $to]);
            }
        });

        $leftFrom = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $from)
            ->count();
        $nowTo = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $to)
            ->count();

        if ($leftFrom > 0) {
            $this->error("Neuspešno: još uvek postoji {$leftFrom} stavki u v{$from}.");

            return self::FAILURE;
        }

        $this->info("Uspešno: v{$from} → v{$to} ({$nowTo} stavki) za projekat #{$projectId} ({$project->name}).");

        return self::SUCCESS;
    }
}
