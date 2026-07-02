<?php

namespace App\Services\ProjectAssistant;

use App\Models\Project;
use App\Services\ProjectAssistant\Contracts\LlmChatClient;
use Illuminate\Support\Facades\Cache;

class ProjectDeadlineAssistantService
{
    public function __construct(
        private readonly ProjectDeadlineContextBuilder $contextBuilder,
        private readonly ?LlmChatClient $llm = null,
    ) {}

    public function context(Project $project): array
    {
        return $this->contextBuilder->build($project);
    }

    public function answer(Project $project, string $question): string
    {
        $question = trim($question);
        if ($question === '') {
            throw new \InvalidArgumentException('Unesite pitanje.');
        }

        $lock = Cache::lock('assistant_chat_project_'.$project->id, 180);
        abort_unless($lock->get(), 429, 'Asistent je zauzet — pokušajte za nekoliko sekundi.');

        try {
            $context = $this->context($project);
            $contextJson = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

            $system = <<<'PROMPT'
Ti si asistent za projekte u Structura portalu (rokovi, izvođači radova, tim). Odgovaraj na srpskom, jasno i koncizno.

Pravila:
- Koristi ISKLJUČIVO podatke iz priloženog JSON konteksta.
- Ako podatak ne postoji u kontekstu, reci da nije unet u portalu — ne izmišljaj datume ni imena.
- Za pitanja tipa "ko je radio X" pretraži sekcije "radovi_i_izvrsioci" i "plan_ugovaranja" po opisu, grupi, vrsti i poziciji; izvodjač je u polju "izvodjac_kooperant".
- Za novac i valute koristi "finansijska_rekapitulacija", "ugovori_podizvodjaca" i "plan_ugovaranja" (polja vrednost_plana, vrednost_ugovora, valuta). Uvek navedi valutu (RSD, EUR, ...). Ne sabiraj različite valute u jedan iznos.
- Za rokove koristi sekciju "rokovi".
- Za pitanja o timu koristi sekciju "tim".
PROMPT;

            $userMessage = "Kontekst projekta (JSON):\n\n".$contextJson."\n\nPitanje korisnika: ".$question;

            return $this->llm()->chat([
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $userMessage],
            ]);
        } finally {
            $lock->release();
        }
    }

    private function llm(): LlmChatClient
    {
        return $this->llm ?? LlmChatClientFactory::make();
    }
}
