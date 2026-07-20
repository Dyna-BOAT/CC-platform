<?php

namespace App\Services\AI\Gateway;

use App\Models\Project;
use App\Services\AI\Agents\AiAgentInterface;
use App\Services\AI\Agents\RiskAgent;
use App\Services\AI\Chat\AvansPlanBuilder;
use App\Services\AI\Chat\OllamaChatService;
use App\Services\AI\Chat\ProjectRagRetriever;
use App\Services\AI\Chat\ProjectSiteContextBuilder;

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
        RiskAgent $riskAgent,
    ) {
        // Risk je prvi agent u lancu.
        $this->agents = [$riskAgent];
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string, risks?: list<array<string, mixed>>}
     */
    public function chat(Project $project, string $question, ?string $forceAgent = null): array
    {
        $question = trim($question);
        if ($question === '') {
            throw new \InvalidArgumentException('Pitanje je prazno.');
        }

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
    private function generalRag(Project $project, string $question, string $intent): array
    {
        $limit = $intent === 'weather' ? 12 : 8;
        $hits = $this->retriever->retrieve($project, $question, $limit);
        $context = $this->retriever->buildContext($hits);
        $siteContext = app(ProjectSiteContextBuilder::class)->build($project);

        if ($intent === 'weather') {
            $system = <<<SYS
Ti si asistent projekta "{$project->name}" u građevinskoj aplikaciji Structura.
Korisnik pita o vremenskoj prognozi za gradilište.

Lokacija iz portala (projekat/tender):
{$siteContext}

Pravila:
- Koristi SAMO podatke iz konteksta ispod, posebno iz indeksiranih kuriranih web izvora (kolekcija scp_web, url=...).
- Ako u kontekstu piše prognoza, kiša, padavine, temperatura — navedi konkretno (datum, sat, mm, %).
- NE koristi Paragraf/legal sadržaj za vremensku prognozu (to nije prognoza).
- NE izmišljaj vreme. Ako u kontekstu nema ažurne prognoze, reci da indeks web izvora nije ažuran i predloži osvežavanje URL-a u AI panelu (/ai → Kurirani internet izvori → Osveži).
- Na kraju navedi izvor (URL) ako postoji u kontekstu.
SYS;

            $userContent = "Kontekst iz indeksa:\n{$context}\n\nPitanje:\n{$question}";

            $answer = $this->ollama->chat([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $userContent],
            ]);

            return [
                'answer' => $answer,
                'sources' => array_map(fn ($h) => $h->toArray(), $hits),
                'context_used' => $hits !== [],
                'agent' => 'weather',
            ];
        }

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
