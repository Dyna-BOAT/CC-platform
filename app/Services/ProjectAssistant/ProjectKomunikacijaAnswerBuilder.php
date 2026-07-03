<?php

namespace App\Services\ProjectAssistant;

class ProjectKomunikacijaAnswerBuilder
{
    public function matches(string $question): bool
    {
        $q = mb_strtolower($question);
        return str_contains($q, 'komunik') || str_contains($q, 'mail') || str_contains($q, 'rfi') || str_contains($q, 'rfc');
    }

    public function build(string $question, array $context): ?string
    {
        $kom = (array) data_get($context, 'komunikacija', []);
        if ($kom === []) {
            return null;
        }

        $counts = [];
        foreach ($kom as $table => $rows) {
            if (! is_array($rows)) {
                continue;
            }
            $counts[] = "{$table}: ".count($rows);
        }

        if ($counts === []) {
            return null;
        }

        return 'Komunikacija (poslednjih 6 meseci): '.implode('; ', $counts).'.';
    }
}
