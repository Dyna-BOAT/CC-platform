<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\AI\Agents\RiskAgent;
use Illuminate\Console\Command;

class AiRiskAnalyzeCommand extends Command
{
    protected $signature = 'ai:risk-analyze
                            {project : Project ID}
                            {--mode=analyze : analyze|delay|weekly|action}
                            {--question= : Opcioni prompt (override)}';

    protected $description = 'Risk Agent iz konzole (bez Docker queue / bez nginx timeout)';

    public function handle(RiskAgent $agent): int
    {
        $project = Project::query()->findOrFail((int) $this->argument('project'));
        $mode = strtolower((string) $this->option('mode'));
        $question = trim((string) ($this->option('question') ?: ''));

        $this->info("Risk Agent — projekat #{$project->id} {$project->name} [{$mode}]");

        $result = match ($mode) {
            'delay', 'kasnjenje', 'kašnjenje' => $agent->predictDelay(
                $project,
                $question !== '' ? $question : 'Predvidi kašnjenja na projektu'
            ),
            'weekly', 'nedeljni', 'report' => $agent->generateWeeklyReport(
                $project,
                $question !== '' ? $question : 'Napravi nedeljni risk izveštaj'
            ),
            'action', 'akcija' => $agent->recommendAction(
                $project,
                $question !== '' ? $question : 'Preporuči akcije za otvorene rizike'
            ),
            default => $agent->analyzeProject(
                $project,
                $question !== '' ? $question : 'Analiziraj rizike projekta'
            ),
        };

        $this->line($result['answer'] ?? '');
        $this->newLine();
        $this->info('Detektovano rizika (JSON persist): '.count($result['risks'] ?? []));
        foreach ($result['risks'] ?? [] as $risk) {
            $this->line(sprintf(
                ' - [%s] P%d/I%d %s',
                $risk['risk_type'] ?? '?',
                $risk['probability'] ?? 0,
                $risk['impact'] ?? 0,
                $risk['title'] ?? ''
            ));
        }

        return self::SUCCESS;
    }
}
