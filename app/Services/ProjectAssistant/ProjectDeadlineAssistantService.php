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
Ti si asistent za projekte u Structura portalu (rokovi, izvođači, ugovori, finansije, plan podugovaranja). Odgovaraj na srpskom, jasno i koncizno.

Pravila:
- Koristi ISKLJUČIVO podatke iz priloženog JSON konteksta.
- Ako podatak ne postoji u kontekstu, reci da nije unet u portalu — ne izmišljaj datume ni imena.
- Za pitanja "šta je ugovoreno" koristi "rezime_ugovaranja" i "plan_podugovaranja". NE zaključuj samo iz status_plana "nije_ugovoreno".
- Stavka je relevantna za ugovaranje ako ima status_ugovaranja_efektivan: ima_ugovor_podizvodjaca, ugovoreno, u_toku_ugovaranja, dodeljen_kooperant ili povezano_sa_dinamikom — ili ako ima izvodjac_kooperant / povezane_dinamike_stavke.
- Za ko je izvođač na dinamici koristi "radovi_i_izvrsioci" i povezane_dinamike_stavke u plan_podugovaranja (kao Gantt).
- Za novac i valute koristi "finansijska_rekapitulacija", "ugovori_podizvodjaca" i plan_podugovaranja. Uvek navedi valutu. Ne sabiraj različite valute.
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
