<?php

namespace App\Services\AI\Gateway;

use App\Models\Project;
use App\Services\AI\Agents\AiAgentInterface;
use App\Services\AI\Agents\RiskAgent;
use App\Services\AI\Chat\AvansPlanBuilder;
use App\Services\AI\Chat\ChatContextResolver;
use App\Services\AI\Chat\OllamaChatService;
use App\Services\AI\Chat\ProjectRagRetriever;
use App\Services\AI\Chat\ProjectSiteContextBuilder;
use App\Services\AI\Weather\ProjectWeatherService;
use App\Services\AI\Weather\WeatherDirectAnswer;

/**
 * Birа agenta prema pitanju (Risk prvi), inače opšti RAG chat.
 */
class AiGateway
{
    /** @var list<AiAgentInterface> */
    private array $agents;

    public function __construct(
        private readonly ProjectRagRetriever $retriever,
        private readonly OllamaChatService $ollama,
        private readonly AvansPlanBuilder $avansPlan,
        private readonly ProjectWeatherService $weather,
        private readonly WeatherDirectAnswer $weatherDirect,
        private readonly ChatContextResolver $contextResolver,
        RiskAgent $riskAgent,
    ) {
        // Risk je prvi agent u lancu.
        $this->agents = [$riskAgent];
    }

    /**
     * @param  list<array{role: string, content: string, agent?: string|null}>  $history
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string, risks?: list<array<string, mixed>>}
     */
    public function chat(Project $project, string $question, ?string $forceAgent = null, array $history = []): array
    {
        $question = trim($question);
        if ($question === '') {
            throw new \InvalidArgumentException('Pitanje je prazno.');
        }

        $question = $this->contextResolver->expandQuestion($question, $history);

        if ($forceAgent === 'risk' || ($forceAgent === null && $this->agents[0]->canHandle($question))) {
            return $this->agents[0]->handle($project, $question);
        }

        foreach ($this->agents as $agent) {
            if ($forceAgent && $agent->name() !== $forceAgent) {
                continue;
            }
            if ($forceAgent === $agent->name() || $agent->canHandle($question)) {
                return $agent->handle($project, $question);
            }
        }

        // Avans plan (postojeći hibrid)
        $intent = $this->retriever->detectIntent($question);
        if ($intent === 'avans_plan') {
            return $this->avansPlanFallback($project, $question);
        }

        if ($intent === 'weather') {
            return $this->weatherChat($project, $question);
        }

        return $this->generalRag($project, $question, $intent);
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string}
     */
    private function avansPlanFallback(Project $project, string $question): array
    {
        $plan = $this->avansPlan->build($project);
        if ($plan['count'] === 0) {
            return [
                'answer' => 'Nema ugovora podizvođača za avansni plan.',
                'sources' => [],
                'context_used' => false,
                'agent' => 'avans',
            ];
        }

        $system = 'Ti si finansijski asistent. Predloži avansni plan na srpskom samo iz datih MySQL podataka.';
        $answer = $this->ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $plan['text']."\n\n".$question],
        ]);

        return [
            'answer' => $answer,
            'sources' => [],
            'context_used' => true,
            'agent' => 'avans',
        ];
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string}
     */
    private function weatherChat(Project $project, string $question): array
    {
        $siteContext = $this->weather->siteContextText($project);
        $forecast = $this->weather->fetchForProject($project);

        if (! $forecast['success']) {
            return [
                'answer' => ($forecast['error'] ?? 'Prognoza trenutno nije dostupna.')
                    .' Prognoza se učitava uživo iz MET Norway API-ja (ne iz web indeksa).',
                'sources' => [[
                    'id' => 'met_norway:error',
                    'text' => (string) ($forecast['error'] ?? ''),
                    'score' => 0.0,
                    'metadata' => [
                        'source' => 'met_norway_api',
                        'location_query' => $this->weather->buildGeocodeQuery($project),
                    ],
                ]],
                'context_used' => false,
                'agent' => 'weather',
            ];
        }

        $payload = is_array($forecast['payload'] ?? null) ? $forecast['payload'] : [];
        $direct = $payload !== []
            ? $this->weatherDirect->tryAnswer($question, $payload, (string) $forecast['location_label'])
            : null;

        if ($direct !== null) {
            return [
                'answer' => $direct,
                'sources' => [[
                    'id' => 'met_norway:forecast',
                    'text' => mb_substr((string) $forecast['forecast_text'], 0, 1200),
                    'score' => 1.0,
                    'metadata' => [
                        'source' => 'met_norway_api',
                        'document_type' => 'weather_forecast',
                        'title' => 'MET Norway Locationforecast',
                        'source_url' => $forecast['source_url'],
                        'location' => $forecast['location_label'],
                        'lat' => $forecast['lat'],
                        'lon' => $forecast['lon'],
                    ],
                ]],
                'context_used' => true,
                'agent' => 'weather',
            ];
        }

        $system = <<<SYS
Ti si asistent projekta "{$project->name}" u građevinskoj aplikaciji Structura.
Korisnik pita o vremenskoj prognozi za gradilište.

Lokacija iz portala (projekat/tender):
{$siteContext}

Pravila:
- Koristi ISKLJUČIVO podatke iz MET Norway prognoze ispod (Locationforecast API, isti izvor kao yr.no).
- NE spominji AI panel, web indeks, Qdrant ni osvežavanje URL-ova — podaci dolaze direktno iz MET Norway API-ja.
- Odgovori na srpskom: da li pada kiša / sneg, temperatura, vetar, oblačnost — sa datumom i satima gde je moguće.
- Za gradilište naglasi rizike (kiša, jak vetar, ekstremne temperature) u narednih 24–48h.
- NE izmišljaj podatke. Ako nešto nije u prognozi, reci da nije dostupno.
- Na kraju navedi izvor: MET Norway / yr.no i koordinate lokacije.
SYS;

        $userContent = "Prognoza (MET Norway API):\n{$forecast['forecast_text']}\n\nPitanje:\n{$question}";

        $answer = $this->ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $userContent],
        ]);

        $sourceText = mb_substr($forecast['forecast_text'], 0, 1200);

        return [
            'answer' => $answer,
            'sources' => [[
                'id' => 'met_norway:forecast',
                'text' => $sourceText,
                'score' => 1.0,
                'metadata' => [
                    'source' => 'met_norway_api',
                    'document_type' => 'weather_forecast',
                    'title' => 'MET Norway Locationforecast',
                    'source_url' => $forecast['source_url'],
                    'location' => $forecast['location_label'],
                    'lat' => $forecast['lat'],
                    'lon' => $forecast['lon'],
                ],
            ]],
            'context_used' => true,
            'agent' => 'weather',
        ];
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string}
     */
    private function generalRag(Project $project, string $question, string $intent): array
    {
        $hits = $this->retriever->retrieve($project, $question, 8);
        $context = $this->retriever->buildContext($hits);
        $siteContext = app(ProjectSiteContextBuilder::class)->build($project);

        $system = <<<SYS
Ti si asistent projekta "{$project->name}" u građevinskoj aplikaciji Structura.
Odgovaraj na srpskom, jasno i konkretno.
Koristi dati kontekst (Qdrant/MySQL) kad postoji. Ako kontekst nema dovoljno podataka, reci šta fali i odgovori najbolje što možeš na osnovu pitanja (bez izmišljanja brojeva ugovora/iznosa).
Intent={$intent}.
SYS;

        $userContent = $context !== ''
            ? "Kontekst:\n{$context}\n\nLokacija projekta:\n{$siteContext}\n\nPitanje:\n{$question}"
            : "Lokacija projekta:\n{$siteContext}\n\nNema indeksiranog konteksta za ovo pitanje.\n\nPitanje:\n{$question}";

        $answer = $this->ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $userContent],
        ]);

        return [
            'answer' => $answer,
            'sources' => array_map(fn ($h) => $h->toArray(), $hits),
            'context_used' => $hits !== [],
            'agent' => 'general',
        ];
    }
}
