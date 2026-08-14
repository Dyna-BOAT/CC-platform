<?php

namespace App\Services\Predmer;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;

class PredmerAiEnrichmentValidator
{
    /**
     * @param  array<string, mixed>  $aiItem  raw item from LLM (one row)
     * @param  array<string, mixed>  $row     predmer row
     * @return array{
     *   tip_angazovanja: string,
     *   napomene: string,
     *   faza_podugovaranja: ?string,
     *   grupa_radova_id: ?int,
     *   vrsta_radova_id: ?int,
     *   pozicija_radova_id: ?int,
     *   ai_predlog_nova_kategorija: ?string,
     *   ai_confidence: ?int,
     * }
     */
    public function validateRow(array $aiItem, array $row): array
    {
        $tip = strtolower(trim((string) ($aiItem['tip_angazovanja'] ?? '')));
        if (! in_array($tip, ['rad', 'materijal', 'radimaterijal'], true)) {
            $tip = PredmerAiEnrichmentSupport::inferTipAngazovanja($row);
        }

        $sheet = PredmerAiEnrichmentSupport::sheetName($row);
        $faza = $sheet !== ''
            ? $this->sanitizeFaza($sheet)
            : $this->sanitizeFaza((string) ($aiItem['faza_podugovaranja'] ?? ''));
        $dodatak = $this->sanitizeText((string) ($aiItem['napomena_dodatak'] ?? ''), 500);
        $napomene = $this->buildNapomena($faza, $dodatak);

        $grupaId = $this->intOrNull($aiItem['grupa_radova_id'] ?? null)
            ?? $this->intOrNull($row['grupa_radova_id'] ?? null);
        $vrstaId = $this->intOrNull($aiItem['vrsta_radova_id'] ?? null);
        $pozicijaId = $this->intOrNull($aiItem['pozicija_radova_id'] ?? null);

        [$grupaId, $vrstaId, $pozicijaId] = $this->validateCategoryChain($grupaId, $vrstaId, $pozicijaId);

        $predlog = null;
        $rawPredlog = $aiItem['predlog_nova_kategorija'] ?? null;
        if (is_array($rawPredlog)) {
            $nivo = strtolower(trim((string) ($rawPredlog['nivo'] ?? '')));
            $naziv = $this->sanitizeText((string) ($rawPredlog['naziv'] ?? ''), 120);
            if ($naziv !== '' && in_array($nivo, ['vrsta', 'pozicija', 'grupa'], true)) {
                $predlog = ucfirst($nivo).': '.$naziv;
            }
        } elseif (is_string($rawPredlog) && trim($rawPredlog) !== '') {
            $predlog = $this->sanitizeText($rawPredlog, 200);
        }

        $confidence = $this->intOrNull($aiItem['confidence'] ?? null);
        if ($confidence !== null) {
            $confidence = max(0, min(100, $confidence));
        }

        return [
            'tip_angazovanja' => $tip,
            'napomene' => $napomene,
            'faza_podugovaranja' => $faza !== '' ? $faza : null,
            'grupa_radova_id' => $grupaId,
            'vrsta_radova_id' => $vrstaId,
            'pozicija_radova_id' => $pozicijaId,
            'ai_predlog_nova_kategorija' => $predlog,
            'ai_confidence' => $confidence,
        ];
    }

    /**
     * @return array{0:?int,1:?int,2:?int}
     */
    private function validateCategoryChain(?int $grupaId, ?int $vrstaId, ?int $pozicijaId): array
    {
        if ($pozicijaId !== null) {
            $poz = PozicijaRadova::query()->find($pozicijaId, ['id', 'vrsta_radova_id']);
            if (! $poz) {
                $pozicijaId = null;
            } else {
                $vrstaId = (int) $poz->vrsta_radova_id;
            }
        }

        if ($vrstaId !== null) {
            $vrsta = VrstaRadova::query()->find($vrstaId, ['id', 'grupa_radova_id']);
            if (! $vrsta) {
                $vrstaId = null;
                $pozicijaId = null;
            } else {
                $grupaFromVrsta = (int) $vrsta->grupa_radova_id;
                if ($grupaId !== null && $grupaId !== $grupaFromVrsta) {
                    $pozicijaId = null;
                }
                $grupaId = $grupaFromVrsta;
            }
        }

        if ($grupaId !== null && ! GrupaRadova::query()->whereKey($grupaId)->exists()) {
            $grupaId = null;
            $vrstaId = null;
            $pozicijaId = null;
        }

        return [$grupaId, $vrstaId, $pozicijaId];
    }

    private function buildNapomena(string $faza, string $dodatak): string
    {
        if ($faza === '' && $dodatak === '') {
            return '';
        }
        if ($faza === '') {
            return mb_substr($dodatak, 0, 65000);
        }
        if ($dodatak === '') {
            return mb_substr($faza, 0, 65000);
        }

        return mb_substr($faza.', '.$dodatak, 0, 65000);
    }

    private function sanitizeFaza(string $s): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');
        if ($s === '') {
            return '';
        }
        // Bez zareza — prvi segment pre zareza = faza u planu podugovaranja
        $s = str_replace(',', ' ', $s);
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');

        return mb_substr($s, 0, 120);
    }

    private function sanitizeText(string $s, int $max): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? '');

        return mb_substr($s, 0, $max);
    }

    private function intOrNull(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v)) {
            return $v > 0 ? $v : null;
        }
        if (is_numeric($v)) {
            $i = (int) $v;

            return $i > 0 ? $i : null;
        }

        return null;
    }
}
