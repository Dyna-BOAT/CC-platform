<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\AI\Weather\ProjectWeatherService;
use App\Services\AI\Weather\WeatherDirectAnswer;
use Illuminate\Console\Command;

class AiWeatherTestCommand extends Command
{
    protected $signature = 'ai:weather-test {project : ID projekta} {--question=Da li pada kiša danas na gradilištu?}';

    protected $description = 'Test MET Norway prognoze za lokaciju projekta (geokod + API)';

    public function handle(ProjectWeatherService $weather, WeatherDirectAnswer $direct): int
    {
        $project = Project::query()->find((int) $this->argument('project'));
        if (! $project) {
            $this->error('Projekat nije pronađen.');

            return self::FAILURE;
        }

        $this->line('Projekat: '.$project->name.' (#'.$project->id.')');
        $this->line('Geokod upit: '.$weather->buildGeocodeQuery($project));
        $this->newLine();

        $result = $weather->fetchForProject($project);
        if (! $result['success']) {
            $this->error($result['error'] ?? 'Nepoznata greška');

            return self::FAILURE;
        }

        $this->info('Lokacija: '.$result['location_label']);
        $this->line('Koordinate: '.$result['lat'].', '.$result['lon']);
        $this->line('API: '.$result['source_url']);
        $this->newLine();

        $question = (string) $this->option('question');
        $payload = is_array($result['payload'] ?? null) ? $result['payload'] : [];
        $answer = $payload !== []
            ? $direct->tryAnswer($question, $payload, (string) $result['location_label'])
            : null;

        if ($answer !== null) {
            $this->info('Direktan odgovor: '.$answer);
        } else {
            $this->warn('Direktan odgovor nije generisan za ovo pitanje.');
        }

        $this->newLine();
        $this->line($result['forecast_text']);

        return self::SUCCESS;
    }
}
