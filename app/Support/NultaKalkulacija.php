<?php

namespace App\Support;

use App\Models\OfferComparison;
use App\Models\Project;
use App\Models\Tender;

/** Jedan FI po stavci, na nultu jediničnu. Nije na ponudi. */
final class NultaKalkulacija
{
    public static function percent(OfferComparison $comparison, int $lineId): ?float
    {
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $saved = is_array($meta['nulta_fi'] ?? null) ? $meta['nulta_fi'] : [];
        $row = $saved[(string) $lineId] ?? null;
        if (is_array($row) && isset($row['margin_percent']) && is_numeric($row['margin_percent'])) {
            return round((float) $row['margin_percent'], 4);
        }
        if (is_numeric($row)) {
            return round((float) $row, 4);
        }

        $tep = self::tep($comparison);
        if ($tep === null) {
            $raw = $meta['margin_percent'] ?? null;
            if ($raw === null || $raw === '') {
                return null;
            }

            return round((float) $raw, 4);
        }

        return $tep;
    }

    public static function tep(OfferComparison $comparison): ?float
    {
        $tenderId = (int) ($comparison->tender_id ?? 0);
        if ($tenderId <= 0 && $comparison->project_id) {
            $tenderId = (int) (Project::query()->whereKey($comparison->project_id)->value('tender_id') ?? 0);
        }
        if ($tenderId <= 0) {
            return null;
        }
        $tender = $comparison->relationLoaded('tender') ? $comparison->tender : null;
        $raw = null;
        if ($tender instanceof Tender && (int) $tender->id === $tenderId && array_key_exists('tep0_marza_percent', $tender->getAttributes())) {
            $raw = $tender->tep0_marza_percent;
        } else {
            $raw = Tender::query()->whereKey($tenderId)->value('tep0_marza_percent');
        }
        if ($raw === null || $raw === '') {
            return null;
        }

        return round((float) $raw, 4);
    }

    public static function factor(?float $percent): float
    {
        return $percent === null ? 1.0 : 1 + ($percent / 100);
    }

    public static function withFi(?float $raw, ?float $percent): ?float
    {
        if ($raw === null) {
            return null;
        }

        return round($raw * self::factor($percent), 4);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public static function remember(array $meta, int $lineId, float $percent): array
    {
        $map = is_array($meta['nulta_fi'] ?? null) ? $meta['nulta_fi'] : [];
        $map[(string) $lineId] = [
            'margin_percent' => round($percent, 4),
            'at' => now()->toIso8601String(),
        ];
        $meta['nulta_fi'] = $map;

        return $meta;
    }
}
