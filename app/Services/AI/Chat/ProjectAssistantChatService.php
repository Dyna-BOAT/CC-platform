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

        $hits = $this->retriever->retrieve($project, $question, 8);
        $context = $this->retriever->buildContext($hits);

        $system = <<<SYS
Ti si asistent na građevinskom projektu "{$project->name}" (ID {$project->id}) u aplikaciji Collision / Structura Concept.
Odgovaraj na srpskom, jasno i sažeto.
Koristi ISKLJUČIVO kontekst ispod (indeksirani podaci projekta iz Qdrant-a). Ako kontekst nije dovoljan, reci šta nedostaje — ne izmišljaj brojke ni ugovorne klauzule.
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
