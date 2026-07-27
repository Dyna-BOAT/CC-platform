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
            PredmerAiEnrichmentSupport::applyBaseFields($row);
            if (empty($row['tip_angazovanja']) && ($row['row_type'] ?? 'stavka') === 'stavka') {
                $row['tip_angazovanja'] = PredmerAiEnrichmentSupport::inferTipAngazovanja($row);
            }
        }
        unset($row);
        $payload['meta']['ai_agent'] = 'none';
        return $payload;
    }
}
