<?php

namespace App\Services\Predmer;

use App\Services\Predmer\Contracts\PredmerAiEnrichmentAgent;

class NullPredmerAiEnrichmentAgent implements PredmerAiEnrichmentAgent
{
    public function enrich(array $payload): array
    {
        foreach ($payload['rows'] ?? [] as &$row) {
            if (($row['ai_status'] ?? '') === 'pending') {
                $row['ai_status'] = 'skipped_no_agent';
            }
            if (!empty($row['planirani_pocetak'])) {
                $row['pocetak_ir'] = $row['planirani_pocetak'];
            }
            if (!empty($row['planirani_kraj'])) {
                $row['kraj_ir'] = $row['planirani_kraj'];
            }
            if (isset($row['kolicina_final']) && $row['kolicina_final'] !== null) {
                $row['kolicina'] = $row['kolicina_final'];
            }
        }
        unset($row);
        $payload['meta']['ai_agent'] = 'none';
        return $payload;
    }
}
