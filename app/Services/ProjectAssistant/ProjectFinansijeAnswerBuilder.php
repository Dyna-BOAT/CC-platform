<?php

namespace App\Services\ProjectAssistant;

class ProjectFinansijeAnswerBuilder
{
    public function matches(string $question): bool
    {
        $q = mb_strtolower($question);
        return str_contains($q, 'finans') || str_contains($q, 'vrednost') || str_contains($q, 'valuta');
    }

    public function build(string $question, array $context): ?string
    {
        $rekap = (array) data_get($context, 'finansijska_rekapitulacija', []);
        if ($rekap === []) {
            return null;
        }

        $parts = [];
        foreach ($rekap as $valuta => $sum) {
            $parts[] = $valuta.': '.number_format((float) $sum, 2, ',', '.');
        }

        return 'Finansijska rekapitulacija po valuti: '.implode('; ', $parts).'.';
    }
}
