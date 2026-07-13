<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\AI\Agents\RiskAgent;
use Illuminate\Console\Command;

class AiRiskAnalyzeCommand extends Command
{
    protected $signature = 'ai:risk-analyze
                            {project : Project ID}
                            {--question=Analiziraj rizike projekta : Pitanje / fokus}';

    protected $description = 'Pokreni Risk Agent analizu projekta (Ollama + Qdrant + MySQL signali)';

    public function handle(RiskAgent $agent): int
    {
        $project = Project::query()->findOrFail((int) $this->argument('project'));
        $question = (string) $this->option('question');

        $this->info("Risk Agent — projekat #{$project->id} {$project->name}");
        $result = $agent->analyzeProject($project, $question);

        $this->line($result['answer']);
        $this->newLine();
        $this->info('Detektovano rizika (JSON persist): '.count($result['risks'] ?? []));
        foreach ($result['risks'] ?? [] as $risk) {
            $this->line(sprintf(
                ' - [%s] P%d/I%d %s',
                $risk['risk_type'],
                $risk['probability'],
                $risk['impact'],
                $risk['title']
            ));
        }

        return self::SUCCESS;
    }
}
