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
use App\Services\AI\Chat\ProjectTeamRoleAnswer;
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
        private readonly ProjectTeamRoleAnswer $teamRoles,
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

        if ($intent === 'team_role') {
            return $this->teamRoles->answer($project, $question);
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
        $forecast = $this->weather->fetchForQuestion($project, $question);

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
                        'location_query' => $forecast['location_query'] ?? $this->weather->resolveLocationQuery($project, $question),
                    ],
                ]],
                'context_used' => false,
                'agent' => 'weather',
            ];
        }

        $payload = is_array($forecast['payload'] ?? null) ? $forecast['payload'] : [];
        $locationLabel = (string) $forecast['location_label'];

        $multiDay = $payload !== []
            ? $this->weatherDirect->tryMultiDayAnswer($question, $payload, $locationLabel)
            : null;
        if ($multiDay !== null) {
            return $this->weatherResponse($multiDay, $forecast);
        }

        $direct = $payload !== []
            ? $this->weatherDirect->tryAnswer($question, $payload, $locationLabel)
            : null;

        if ($direct !== null) {
            return $this->weatherResponse($direct, $forecast);
        }

        // Fallback: formatirani API tekst direktno, bez LLM halucinacija
        return $this->weatherResponse(
            "Prognoza (MET Norway API):\n\n".($forecast['forecast_text'] ?? ''),
            $forecast
        );
    }

    /**
     * @param  array<string, mixed>  $forecast
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string}
     */
    private function weatherResponse(string $answer, array $forecast): array
    {
        return [
            'answer' => $answer,
            'sources' => [[
                'id' => 'met_norway:forecast',
                'text' => mb_substr((string) ($forecast['forecast_text'] ?? ''), 0, 1200),
                'score' => 1.0,
                'metadata' => [
                    'source' => 'met_norway_api',
                    'document_type' => 'weather_forecast',
                    'title' => 'MET Norway Locationforecast',
                    'source_url' => $forecast['source_url'] ?? null,
                    'location' => $forecast['location_label'] ?? '',
                    'lat' => $forecast['lat'] ?? null,
                    'lon' => $forecast['lon'] ?? null,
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
        if ($intent === 'project_drive') {
            $system .= "\nZa pitanja o dokumentima sa Drive-a koristi SAMO source=drive / scp_contracts / scp_documents ovog projekta. "
                .'Ne odgovaraj pravilnicima iz scp_legal. Ako nema ugovora u kontekstu, reci da nisu indeksirani.';
        }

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
