<?php

namespace App\Services\ProjectAssistant;

class ProjectDriveDocumentAnswerBuilder
{
    public function matches(string $question): bool
    {
        $q = mb_strtolower($question);
        return str_contains($q, 'drive') || str_contains($q, 'dokument') || str_contains($q, 'fajl') || str_contains($q, 'izvestaj');
    }

    /**
     * @param  list<array<string, mixed>>  $docs
     */
    public function build(string $question, array $docs): ?string
    {
        if ($docs === []) {
            return null;
        }

        $lines = [];
        foreach (array_slice($docs, 0, 12) as $doc) {
            $name = (string) ($doc['name'] ?? 'Dokument');
            $path = (string) ($doc['path'] ?? '');
            $lines[] = $path !== '' ? "{$name} ({$path})" : $name;
        }

        return 'Pronađeni dokumenti: '.implode('; ', $lines).'.';
    }
}
