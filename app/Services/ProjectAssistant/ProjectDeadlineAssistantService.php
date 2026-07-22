<?php

namespace App\Services\ProjectAssistant;

use App\Models\Project;
use App\Services\ProjectAssistant\Contracts\LlmChatClient;
use Illuminate\Support\Facades\Cache;

class ProjectDeadlineAssistantService
{
    public function __construct(
        private readonly ProjectAssistantContextSessionStore $sessions,
        private readonly ProjectAssistantQuestionRouter $router,
        private readonly ProjectAssistantCompositeSearch $compositeSearch,
        private readonly ProjectCompositeAnswerBuilder $compositeAnswer,
        private readonly ProjectKooperantPonudeAnswerBuilder $kooperantPonudeAnswer,
        private readonly ProjectBriefBuilder $briefBuilder,
        private readonly ?LlmChatClient $llm = null,
    ) {}

    /**
     * @return array{context: array, token: string}
     */
    public function openSession(Project $project): array
    {
        $session = $this->sessions->create($project);

        return ['context' => $session['context'], 'token' => $session['token']];
    }

    public function refreshSession(Project $project): array
    {
        $this->sessions->invalidateProject($project->id);

        return $this->openSession($project);
    }

    public function answer(Project $project, string $question, string $contextToken): string
    {
        $question = trim($question);
        if ($question === '') {
            throw new \InvalidArgumentException('Unesite pitanje.');
        }

        $payload = $this->sessions->get($project, $contextToken);
        if (! $payload) {
            throw new \RuntimeException('Sesija asistenta je istekla. Osvežite stranicu.');
        }

        $context = $payload['context'];

        $lock = Cache::lock('assistant_chat_project_'.$project->id, 180);
        if (! $lock->get()) {
            throw new \RuntimeException('Asistent je zauzet — pokušajte za nekoliko sekundi.');
        }

        try {
            $route = $this->router->classify($question);

            $deterministic = $this->tryDeterministic($route['type'], $question, $context, $project);
            if ($deterministic !== null) {
                return $deterministic;
            }

            if ($route['composite']) {
                $search = $this->compositeSearch->search($question, $context);

                return $this->compositeAnswer->build($question, $search);
            }

            return $this->askLlm($question, $this->slimContext($route['type'], $context));
        } finally {
            $lock->release();
        }
    }

    private function tryDeterministic(string $type, string $question, array $context, Project $project): ?string
    {
        return match ($type) {
            'ugovaranje' => ProjectUgovaranjeAnswerBuilder::build($context),
            'ne_ugovoreno' => $this->buildNeUgovoreno($context),
            'rokovi' => ProjectSpecializedAnswers::rokovi($context),
            'tim' => ProjectSpecializedAnswers::tim($context),
            'finansije' => ProjectSpecializedAnswers::finansije($context),
            'dinamika' => ProjectDinamikaAnswerBuilder::pregled($context, $question),
            'dinamika_promene' => ProjectDinamikaAnswerBuilder::promene($context),
            'problemi' => ProjectSpecializedAnswers::problemi($context, $question),
            'kooperant_ponude' => $this->kooperantPonudeAnswer->build($question),
            'briefing' => $this->briefBuilder->answerFromContext($context, $question),
            'dokumentacija' => $this->askDriveDocs($project, $question),
            default => null,
        };
    }

    private function askDriveDocs(Project $project, string $question): string
    {
        /** @var \App\Services\AI\Chat\ProjectAssistantChatService $chat */
        $chat = app(\App\Services\AI\Chat\ProjectAssistantChatService::class);
        // Forsiraj Drive kontekst u pitanju ako korisnik nije eksplicitno rekao „drive“
        $q = $question;
        if (! preg_match('/\bdrive\b/iu', $q)) {
            $q = $question.' (iz dokumenata sa Drive-a projekta, ugovori podizvođača/investitora)';
        }

        $result = $chat->ask($project, $q);

        return (string) ($result['answer'] ?? 'Nema odgovora iz indeksiranih Drive dokumenata.');
    }

    private function buildNeUgovoreno(array $context): string
    {
        $plan = $context['plan_podugovaranja'] ?? [];
        $ne = array_values(array_filter($plan, fn ($p) => ($p['status_ugovaranja_efektivan'] ?? '') === 'nije_ugovoreno'));

        if ($ne === []) {
            return 'Sve stavke plana imaju dodeljenog kooperanta, ugovor ili vezu sa dinamikom.';
        }

        $lines = ['Stavke bez efektivnog ugovaranja:', ''];
        foreach (array_slice($ne, 0, 20) as $p) {
            $lines[] = '- '.($p['opis'] ?? '').' ('.($p['status_plana'] ?? '').')';
        }

        return trim(implode("\n", $lines));
    }

    private function slimContext(string $type, array $context): array
    {
        $keys = match ($type) {
            'tim' => ['projekat', 'tim'],
            'finansije' => ['projekat', 'finansijska_rekapitulacija', 'ugovor_investitor'],
            'rokovi' => ['projekat', 'grupe', 'rokovi'],
            default => ['projekat', 'verzija_dinamike', 'grupe', 'tim', 'mesecno_pracenje', 'dinamika_pregled', 'dinamika_promene_poslednje', 'brief'],
        };

        return array_intersect_key($context, array_flip($keys));
    }

    private function askLlm(string $question, array $context): string
    {
        $contextJson = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $system = <<<'PROMPT'
Ti si asistent za projekte u Structura portalu. Odgovaraj na srpskom, jasno i koncizno.
Koristi ISKLJUČIVO podatke iz JSON konteksta. Ako podatak ne postoji, reci da nije u evidenciji.
PROMPT;

        return $this->llm()->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => "Kontekst:\n\n".$contextJson."\n\nPitanje: ".$question],
        ]);
    }

    private function llm(): LlmChatClient
    {
        return $this->llm ?? LlmChatClientFactory::make();
    }
}
