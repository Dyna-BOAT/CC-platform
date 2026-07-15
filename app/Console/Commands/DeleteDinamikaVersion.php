<?php

namespace App\Console\Commands;

use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DeleteDinamikaVersion extends Command
{
    protected $signature = 'dinamika:delete-version
                            {project_id : ID projekta}
                            {verzija=1 : Broj verzije dinamike}
                            {--force : Izvrši brisanje bez potvrde}
                            {--dry-run : Samo prikaži šta bi bilo obrisano}';

    protected $description = 'Obriši sve stavke jedne verzije dinamike izvođenja za projekat';

    public function handle(): int
    {
        $projectId = (int) $this->argument('project_id');
        $verzija = (int) $this->argument('verzija');
        $dryRun = (bool) $this->option('dry-run');

        $project = Project::query()->find($projectId);
        if (! $project) {
            $this->error("Projekat #{$projectId} nije pronađen.");

            return self::FAILURE;
        }

        $this->info("Projekat: #{$project->id} — {$project->name}");
        $this->info("Verzija: {$verzija}");

        $ids = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->pluck('id');

        if ($ids->isEmpty()) {
            $this->warn('Nema stavki za ovu verziju — nema šta da se briše.');

            return self::SUCCESS;
        }

        $statusCounts = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->selectRaw('status_verzije, count(*) as c')
            ->groupBy('status_verzije')
            ->pluck('c', 'status_verzije')
            ->all();

        $otherVersions = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', '!=', $verzija)
            ->distinct()
            ->orderBy('verzija_br')
            ->pluck('verzija_br')
            ->all();

        $this->table(['Stavki', 'Statusi', 'Ostale verzije'], [[
            $ids->count(),
            json_encode($statusCounts, JSON_UNESCAPED_UNICODE),
            $otherVersions === [] ? '—' : implode(', ', $otherVersions),
        ]]);

        if ($dryRun) {
            $this->comment('Dry-run: ništa nije obrisano.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm("Obrisati verziju {$verzija} (#{$ids->count()} stavki) za projekat {$project->name}?")) {
            $this->warn('Otkazano.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($projectId, $verzija, $ids) {
            // Bezbednosno očisti FK-ove koji nisu nullOnDelete / cascade
            if (Schema::hasColumn('dinamika_izvodjenjas', 'nadlezni_dinamika_id')) {
                DinamikaIzvodjenja::query()
                    ->whereIn('nadlezni_dinamika_id', $ids)
                    ->update(['nadlezni_dinamika_id' => null]);
            }

            if (Schema::hasColumn('dinamika_izvodjenjas', 'copied_from_id')) {
                DinamikaIzvodjenja::query()
                    ->whereIn('copied_from_id', $ids)
                    ->update(['copied_from_id' => null]);
            }

            if (Schema::hasTable('dinamika_plan_links')) {
                if (Schema::hasColumn('dinamika_plan_links', 'dinamika_id')) {
                    DB::table('dinamika_plan_links')->whereIn('dinamika_id', $ids)->delete();
                } elseif (Schema::hasColumn('dinamika_plan_links', 'dinamika_izvodjenja_id')) {
                    DB::table('dinamika_plan_links')->whereIn('dinamika_izvodjenja_id', $ids)->delete();
                }
            }

            // cascade: dinamika_stavka_changes, podugovaranja_dinamika, odobrena_ponuda_dinamika
            // nullOnDelete: plan_nabavkas, situacija_izlazna, copied_from_id
            DinamikaIzvodjenja::query()
                ->where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->delete();
        });

        $remaining = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->count();

        if ($remaining > 0) {
            $this->error("Brisanje nije potpuno — još uvek postoji {$remaining} stavki.");

            return self::FAILURE;
        }

        $this->info("Uspešno obrisana verzija {$verzija} dinamike za projekat #{$projectId} ({$project->name}).");

        return self::SUCCESS;
    }
}
