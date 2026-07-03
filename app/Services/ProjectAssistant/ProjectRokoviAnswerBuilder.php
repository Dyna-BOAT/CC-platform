<?php

namespace App\Services\ProjectAssistant;

class ProjectRokoviAnswerBuilder
{
    public function matches(string $question): bool
    {
        $q = mb_strtolower($question);
        return str_contains($q, 'rok') || str_contains($q, 'kasni') || str_contains($q, 'datum');
    }

    public function build(string $question, array $context): ?string
    {
        $rokovi = (array) data_get($context, 'rokovi', []);
        if ($rokovi === []) {
            return null;
        }

        return sprintf(
            'Verzija dinamike: %s, broj stavki: %s, označeno kao odloženo: %s.',
            (string) ($rokovi['verzija_dinamike'] ?? 'n/a'),
            (string) ($rokovi['broj_stavki'] ?? '0'),
            (string) ($rokovi['kasnjenja'] ?? '0')
        );
    }
}
