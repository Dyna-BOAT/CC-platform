<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class UpdatePlanDatesFromDinamika extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'update:plan-dates {project_id}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update PlanUgovaranja dates from matching DinamikaIzvodjenja rows for a project';

    public function handle()
    {
        $projectId = (int)$this->argument('project_id');

        $plans = \App\Models\PlanUgovaranja::where('project_id', $projectId)->get();
        if ($plans->isEmpty()) {
            $this->info("No plans found for project {$projectId}");
            return 0;
        }

        foreach ($plans as $plan) {
            $d = \App\Models\DinamikaIzvodjenja::where('project_id', $plan->project_id)
                ->where('sifra', $plan->sifra_ugovaranja)
                ->whereRaw('COALESCE(napomene, "") = ?', [$plan->napomene ?? ''])
                ->orderByDesc('verzija_br')
                ->first();

            if ($d) {
                $plan->pocetak_ir = $d->pocetak_ir;
                $plan->kraj_ir = $d->kraj_ir;
                $plan->verzija_dinamike_br = $d->verzija_br;
                $plan->save();
                $this->info("Updated plan {$plan->id} from dinamika {$d->id}");
            } else {
                $this->line("No matching dinamika for plan {$plan->id}");
            }
        }

        $this->info('Done');
        return 0;
    }
}
