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

            if (ProjectUgovaranjeAnswerBuilder::matchesNeUgovoreno($question)) {
                return ProjectUgovaranjeAnswerBuilder::buildNeUgovoreno($context);
            }

            if (ProjectUgovaranjeAnswerBuilder::matches($question)) {
                return ProjectUgovaranjeAnswerBuilder::build($context);
            }

            $llmContext = $this->buildLlmContext($context);
            $contextJson = json_encode($llmContext, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

            $system = <<<'PROMPT'
Ti si asistent za projekte u Structura portalu (rokovi, izvođači, ugovori, finansije, plan podugovaranja). Odgovaraj na srpskom, jasno i koncizno.

Pravila:
- Koristi ISKLJUČIVO podatke iz priloženog JSON konteksta.
- Ako podatak ne postoji u kontekstu, reci da nije unet u portalu — ne izmišljaj datume ni imena.
- Za pitanja "šta je ugovoreno" koristi "ugovaranje_pregled" i "rezime_ugovaranja". NE zaključuj samo iz status_plana "nije_ugovoreno".
- Stavka je relevantna za ugovaranje ako ima status_ugovaranja_efektivan: ima_ugovor_podizvodjaca, ugovoreno, u_toku_ugovaranja, dodeljen_kooperant ili povezano_sa_dinamikom — ili ako ima izvodjac_kooperant / povezane_dinamike_stavke.
- Za ko je izvođač na dinamici koristi "radovi_i_izvrsioci" i povezane_dinamike_stavke u plan_podugovaranja (kao Gantt).
- Za novac i valute koristi "finansijska_rekapitulacija", "ugovori_podizvodjaca" i plan_podugovaranja. Uvek navedi valutu. Ne sabiraj različite valute.
- Za rokove koristi sekciju "rokovi_hitni".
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

    /**
     * Skraćen kontekst za LLM — bez hiljada rokova koji guše mali model.
     *
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function buildLlmContext(array $context): array
    {
        $planStavke = $context['plan_podugovaranja'] ?? $context['plan_ugovaranja'] ?? [];
        $relevantniPlanovi = array_values(array_filter(
            $planStavke,
            fn ($p) => trim((string) ($p['izvodjac_kooperant'] ?? '')) !== ''
                || ($p['status_ugovaranja_efektivan'] ?? 'nije_ugovoreno') !== 'nije_ugovoreno'
                || (int) ($p['broj_povezanih_dinamika_stavki'] ?? 0) > 0
        ));

        $radovi = array_values(array_filter(
            $context['radovi_i_izvrsioci'] ?? [],
            fn ($r) => trim((string) ($r['izvodjac_kooperant'] ?? '')) !== ''
                || ($r['povezano_na_plan'] ?? false)
        ));

        $rokoviHitni = array_merge(
            array_slice($context['grupe']['isteklo'] ?? [], 0, 15),
            array_slice($context['grupe']['uskoro_7'] ?? [], 0, 10),
            array_slice($context['grupe']['uskoro_30'] ?? [], 0, 10),
        );

        return [
            'projekat' => $context['projekat'] ?? null,
            'generisano' => $context['generisano'] ?? null,
            'verzija_dinamike' => $context['verzija_dinamike'] ?? null,
            'ugovaranje_pregled' => $context['ugovaranje_pregled'] ?? ProjectUgovaranjeAnswerBuilder::buildPregled($context),
            'rezime_ugovaranja' => $context['rezime_ugovaranja'] ?? null,
            'plan_podugovaranja' => $relevantniPlanovi,
            'ugovori_podizvodjaca' => $context['ugovori_podizvodjaca'] ?? [],
            'finansijska_rekapitulacija' => $context['finansijska_rekapitulacija'] ?? null,
            'radovi_i_izvrsioci' => array_slice($radovi, 0, 100),
            'rokovi_hitni' => $rokoviHitni,
            'tim' => $context['tim'] ?? [],
            'ugovor_investitor' => $context['ugovor_investitor'] ?? null,
        ];
    }

    private function llm(): LlmChatClient
    {
        return $this->llm ?? LlmChatClientFactory::make();
    }
}
