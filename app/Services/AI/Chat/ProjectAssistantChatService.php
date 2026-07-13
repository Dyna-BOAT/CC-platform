<?php

namespace App\Services\AI\Chat;

use App\Models\Project;

class ProjectAssistantChatService
{
    public function __construct(
        private readonly ProjectRagRetriever $retriever,
        private readonly OllamaChatService $ollama,
    ) {}

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool}
     */
    public function ask(Project $project, string $question): array
    {
        $question = trim($question);
        if ($question === '') {
            throw new \InvalidArgumentException('Pitanje je prazno.');
        }

        $intent = $this->retriever->detectIntent($question);
        $hits = $this->retriever->retrieve($project, $question, 8);
        $context = $this->retriever->buildContext($hits);

        $intentHint = match ($intent) {
            'contract_payment' => "Intent: USLOVI PLAĆANJA / UGOVOR.\n"
                ."Odgovaraj SAMO na osnovu zapisa tipa contract / subcontract / contract_annex (kolekcija scp_contracts) koji sadrže polje „Uslovi plaćanja“.\n"
                ."NE mešaj plan ugovaranja, listu kooperanata, status stavki dinamike ni „ima_ugovor_podizvodjaca“ sa uslovima plaćanja.\n"
                ."Ako u kontekstu nema eksplicitnog teksta „Uslovi plaćanja: …“, reci jasno da uslovi plaćanja nisu indeksirani za ugovore ovog projekta (polje je prazno ili ugovor nije u indeksu).",
            'tender' => 'Intent: TENDER — koristi zapise iz scp_tenders (vrsta projekta, način tenderisanja, način obračuna).',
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

        $answer = $this->ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ]);

        $sources = array_map(fn ($hit) => $hit->toArray(), $hits);

        return [
            'answer' => $answer,
            'sources' => $sources,
            'context_used' => $hits !== [],
        ];
    }
}
