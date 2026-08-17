<?php

namespace App\Services\AI\Chat;

use App\Models\Project;

class ProjectAssistantChatService
{
    public function __construct(
        private readonly ProjectRagRetriever $retriever,
        private readonly OllamaChatService $ollama,
        private readonly AvansPlanBuilder $avansPlan,
        private readonly ProjectTeamRoleAnswer $teamRoles,
    ) {}

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent?: string}
     */
    public function ask(Project $project, string $question): array
    {
        $question = trim($question);
        if ($question === '') {
            throw new \InvalidArgumentException('Pitanje je prazno.');
        }

        $intent = $this->retriever->detectIntent($question);

        if ($intent === 'avans_plan') {
            return $this->askAvansPlan($project, $question);
        }

        if ($intent === 'team_role') {
            return $this->teamRoles->answer($project, $question);
        }

        $isNormativi = $intent === 'normativi';
        $hits = $this->retriever->retrieve($project, $question, $isNormativi ? 4 : 8);
        $context = $this->retriever->buildContext($hits);

        $intentHint = match ($intent) {
            'project_drive' => "Intent: DOKUMENTA SA DRIVE-A PROJEKTA.\n"
                ."Koristi SAMO zapise source=drive / kolekcije scp_contracts i scp_documents za ovaj project_id.\n"
                ."Prioritet: ugovori iz 1.04 Ugovori/Podizvođači i Investitor.\n"
                ."NE citiraj globalne zakone/pravilnike (scp_legal) kao odgovor o dokumentima projekta.\n"
                ."Ako nema pogodaka sa Drive-a, reci jasno da ugovori još nisu indeksirani za ovaj projekat.",
            'contract_payment' => "Intent: USLOVI PLAĆANJA / UGOVOR.\n"
                ."Odgovaraj SAMO na osnovu zapisa tipa contract / subcontract / contract_annex (kolekcija scp_contracts) koji sadrže polje „Uslovi plaćanja“.\n"
                ."NE mešaj plan ugovaranja, listu kooperanata, status stavki dinamike ni „ima_ugovor_podizvodjaca“ sa uslovima plaćanja.\n"
                ."Ako u kontekstu nema eksplicitnog teksta „Uslovi plaćanja: …“, reci jasno da uslovi plaćanja nisu indeksirani za ugovore ovog projekta (polje je prazno ili ugovor nije u indeksu).",
            'tender' => 'Intent: TENDER — koristi zapise iz scp_tenders (vrsta projekta, način tenderisanja, način obračuna).',
            'normativi' => "Intent: GRAĐEVINSKI NORMATIVI.\n"
                ."Koristi SAMO globalnu kolekciju scp_normativi.\n"
                ."Navedi konkretne pronađene radove/norme i izvor. Ako nema pogodaka, reci da odgovarajući normativ nije pronađen.",
            default => 'Ako kontekst nije dovoljan, reci šta nedostaje — ne izmišljaj.',
        };

        $system = <<<SYS
Ti si asistent na građevinskom projektu "{$project->name}" (ID {$project->id}) u aplikaciji Collision / Structura Concept.
Odgovaraj na srpskom, jasno i sažeto.
Koristi ISKLJUČIVO kontekst ispod (indeksirani podaci projekta iz Qdrant-a). Ne izmišljaj brojke ni ugovorne klauzule.
{$intentHint}
Za tačne cifre/cene/agregacije napomeni da treba proveriti MySQL module (plan nabavke, situacije, Gantt).
SYS;

        $user = "Kontekst iz indeksa projekta:\n\n{$context}\n\n---\n\nPitanje korisnika:\n{$question}";

        $answer = $this->ollama->chat(
            [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
            options: $isNormativi
                ? ['num_predict' => 512, 'max_context_chars' => 8000]
                : []
        );

        $sources = array_map(fn ($hit) => $hit->toArray(), $hits);

        return [
            'answer' => $answer,
            'sources' => $sources,
            'context_used' => $hits !== [],
        ];
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool}
     */
    private function askAvansPlan(Project $project, string $question): array
    {
        $plan = $this->avansPlan->build($project);

        if ($plan['count'] === 0) {
            return [
                'answer' => 'Za ovaj projekat u bazi nema ugovora sa podizvođačima, pa ne mogu da predložim avansni plan. Prvo unesi ugovore u Plan podugovaranja.',
                'sources' => [],
                'context_used' => false,
            ];
        }

        $system = <<<SYS
Ti si finansijski asistent na projektu "{$project->name}".
Dobijaš STRUKTURIRANE podatke iz MySQL (ugovori podizvođača: partner, vrednost, avans %, iznos avansa, datumi, uslovi).
Zadatak: predloži AVANSNI PLAN plaćanja na srpskom.
Pravila:
- Koristi SAMO brojke iz podataka; ne izmišljaj iznose ni procente.
- Napravi preglednu listu/tabelu: partner, ugovoreno, avans %, iznos avansa, predloženi trenutak (npr. po datumu početka ugovora / potpisivanju), napomena.
- Na kraju: zbir avansa po valuti ako možeš grupisati; ako su valute mešane, navedi odvojeno i upozori.
- Za ugovore BEZ avansa: predloži da li ima smisla uvesti avans (opciono, kao preporuka) ali jasno označi da trenutno u ugovoru avans nije uključen.
- Ako fale datumi, reci da treba dopuniti početak/kraj na ugovoru.
SYS;

        $user = $plan['text']."\n\n---\n\nPitanje korisnika:\n{$question}";

        $answer = $this->ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ]);

        $sources = array_map(function (array $row) {
            return [
                'id' => 'ugovor_podizvodjac:'.$row['ugovor_id'],
                'text' => sprintf(
                    '%s | %s | ugovoreno %s %s | avans %s',
                    $row['partner'],
                    $row['stavka'],
                    number_format((float) $row['vrednost'], 2, ',', '.'),
                    $row['valuta'],
                    $row['avans']
                        ? (
                            (($row['avans_tip'] ?? 'procenat') === 'iznos')
                                ? ('fiksni iznos '.number_format((float) $row['avans_iznos'], 2, ',', '.').' '.$row['valuta'])
                                : (number_format((float) $row['avans_procenat'], 2, ',', '.').'% = '.number_format((float) $row['avans_iznos'], 2, ',', '.'))
                        )
                        : 'ne'
                ),
                'score' => 1.0,
                'metadata' => [
                    'document_type' => 'subcontract_avans',
                    'source' => 'mysql',
                    'ugovor_id' => $row['ugovor_id'],
                    'partner' => $row['partner'],
                ],
            ];
        }, $plan['rows']);

        return [
            'answer' => $answer,
            'sources' => $sources,
            'context_used' => true,
        ];
    }
}
