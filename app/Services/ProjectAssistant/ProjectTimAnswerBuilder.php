<?php

namespace App\Services\ProjectAssistant;

class ProjectTimAnswerBuilder
{
    public function matches(string $question): bool
    {
        $q = mb_strtolower($question);
        return str_contains($q, 'tim') || str_contains($q, 'matrica') || str_contains($q, 'ko je');
    }

    public function build(string $question, array $context): ?string
    {
        $tim = collect((array) data_get($context, 'tim', []));
        if ($tim->isEmpty()) {
            return null;
        }

        $preview = $tim->take(8)->map(function ($m) {
            $name = (string) ($m['name'] ?? 'N/A');
            $pos = trim((string) ($m['position'] ?? $m['role'] ?? ''));
            return $pos !== '' ? "{$name} ({$pos})" : $name;
        })->implode(', ');

        return 'Članovi tima: '.$preview;
    }
}
