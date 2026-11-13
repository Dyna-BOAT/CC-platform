<?php

namespace App\Support;

/**
 * FI po ulozi (rad / materijal) na jednoj poziciji predmera.
 * Različit procenat ostaje na bedžu dok se jedinična na predmeru ne izmeni (objedinjeno).
 */
final class PredmerFiSplit
{
    /**
     * @param  array<string, mixed>  $meta
     * @return array{rad: float, materijal: float}|null
     */
    public static function differingMargins(array $meta, int $lineId, int $radBidId, int $matBidId, ?float $tep): ?array
    {
        $both = self::margins($meta, $lineId, $radBidId, $matBidId, $tep);
        if ($both === null) {
            return null;
        }
        if (abs($both['rad'] - $both['materijal']) < 0.0001) {
            return null;
        }

        return $both;
    }

    /**
     * Percents for both roles, including when they match. Null when the line is not a live R+M split.
     *
     * @param  array<string, mixed>  $meta
     * @return array{rad: float, materijal: float}|null
     */
    public static function margins(array $meta, int $lineId, int $radBidId, int $matBidId, ?float $tep): ?array
    {
        if ($radBidId <= 0 || $matBidId <= 0 || self::isObjedinjeno($meta, $lineId)) {
            return null;
        }

        $key = (string) $lineId;
        $izbor = is_array($meta['izbor_fi'][$key] ?? null) ? $meta['izbor_fi'][$key] : [];
        $slots = is_array($izbor['slots'] ?? null) ? $izbor['slots'] : [];
        $pecat = is_array($meta['pecat_linije'][$key] ?? null) ? $meta['pecat_linije'][$key] : null;
        $pecatBid = (int) ($pecat['bid_id'] ?? 0);
        $pecatMargin = is_array($pecat) && isset($pecat['margin_percent'])
            ? round((float) $pecat['margin_percent'], 4)
            : null;
        $lineMargin = isset($izbor['margin_percent']) ? round((float) $izbor['margin_percent'], 4) : null;
        $inferTepForOther = ($izbor['source'] ?? '') === 'pecat' && $slots === [];

        $rad = self::slotMargin($slots, 'rad', $radBidId, $pecatBid, $pecatMargin, $lineMargin, $tep, $inferTepForOther);
        $mat = self::slotMargin($slots, 'materijal', $matBidId, $pecatBid, $pecatMargin, $lineMargin, $tep, $inferTepForOther);
        if ($rad === null || $mat === null) {
            return null;
        }

        return ['rad' => $rad, 'materijal' => $mat];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function isObjedinjeno(array $meta, int $lineId): bool
    {
        $key = (string) $lineId;
        $pecat = $meta['pecat_linije'][$key] ?? null;
        if (is_array($pecat) && (! empty($pecat['objedinjeno']) || ($pecat['source'] ?? '') === 'predmer_fi_objedinjeno')) {
            return true;
        }
        $izbor = $meta['izbor_fi'][$key] ?? null;
        if (is_array($izbor) && ($izbor['source'] ?? '') === 'predmer_fi_objedinjeno') {
            return true;
        }
        $jc = $meta['predmer_jc_izmena'][$key] ?? null;

        return is_array($jc) && ($jc['source'] ?? '') === 'objedinjeno';
    }

    /**
     * Izbor jedne uloge: upiši njen FI, drugi slot zadrži prethodni.
     *
     * @param  array<string, mixed>  $prev
     * @return array<string, array{bid_id: int, margin_percent: float}>
     */
    public static function recordSelection(array $prev, ?string $slot, int $bidId, float $margin, int $radBidId, int $matBidId): array
    {
        if ($slot === 'puna' || $slot === 'all') {
            return [];
        }

        $slots = is_array($prev['slots'] ?? null) ? $prev['slots'] : [];
        $seed = isset($prev['margin_percent']) ? round((float) $prev['margin_percent'], 4) : round($margin, 4);
        $slots = self::keepOrSeed($slots, 'rad', $radBidId, $seed, $slot === 'rad');
        $slots = self::keepOrSeed($slots, 'materijal', $matBidId, $seed, $slot === 'materijal');
        if (($slot === 'rad' || $slot === 'materijal') && $bidId > 0) {
            $slots[$slot] = [
                'bid_id' => $bidId,
                'margin_percent' => round($margin, 4),
            ];
        }

        return self::prune($slots, $radBidId, $matBidId);
    }

    /**
     * Pečat jedne ponude menja samo njen slot. Drugi ostaje na FI sa kojim je izabran.
     *
     * @param  array<string, mixed>  $prev
     * @return array<string, array{bid_id: int, margin_percent: float}>
     */
    public static function recordStamp(array $prev, ?string $slot, int $bidId, float $margin, int $radBidId, int $matBidId, ?float $tep): array
    {
        if ($slot === 'puna' || $slot === 'all' || $slot === null || $slot === '') {
            return [];
        }

        $slots = is_array($prev['slots'] ?? null) ? $prev['slots'] : [];
        $seed = isset($prev['margin_percent'])
            ? round((float) $prev['margin_percent'], 4)
            : ($tep !== null ? round($tep, 4) : round($margin, 4));
        $slots = self::keepOrSeed($slots, 'rad', $radBidId, $seed, false);
        $slots = self::keepOrSeed($slots, 'materijal', $matBidId, $seed, false);
        if (($slot === 'rad' || $slot === 'materijal') && $bidId > 0) {
            $slots[$slot] = [
                'bid_id' => $bidId,
                'margin_percent' => round($margin, 4),
            ];
        }

        return self::prune($slots, $radBidId, $matBidId);
    }

    /**
     * @param  array<string, mixed>  $slots
     * @return array<string, mixed>
     */
    private static function keepOrSeed(array $slots, string $name, int $bidId, float $seed, bool $willOverwrite): array
    {
        if ($bidId <= 0) {
            unset($slots[$name]);

            return $slots;
        }
        $row = $slots[$name] ?? null;
        $matches = is_array($row) && (int) ($row['bid_id'] ?? 0) === $bidId && isset($row['margin_percent']);
        if (! $matches && ! $willOverwrite) {
            $slots[$name] = [
                'bid_id' => $bidId,
                'margin_percent' => $seed,
            ];
        }

        return $slots;
    }

    /**
     * @param  array<string, mixed>  $slots
     * @return array<string, array{bid_id: int, margin_percent: float}>
     */
    private static function prune(array $slots, int $radBidId, int $matBidId): array
    {
        $out = [];
        foreach (['rad' => $radBidId, 'materijal' => $matBidId] as $name => $bidId) {
            $row = $slots[$name] ?? null;
            if ($bidId > 0 && is_array($row) && (int) ($row['bid_id'] ?? 0) === $bidId && isset($row['margin_percent'])) {
                $out[$name] = [
                    'bid_id' => $bidId,
                    'margin_percent' => round((float) $row['margin_percent'], 4),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $slots
     */
    private static function slotMargin(
        array $slots,
        string $name,
        int $bidId,
        int $pecatBid,
        ?float $pecatMargin,
        ?float $lineMargin,
        ?float $tep,
        bool $inferTepForOther
    ): ?float {
        $row = $slots[$name] ?? null;
        if (is_array($row) && (int) ($row['bid_id'] ?? 0) === $bidId && isset($row['margin_percent'])) {
            return round((float) $row['margin_percent'], 4);
        }
        if ($pecatMargin !== null && $pecatBid === $bidId) {
            return $pecatMargin;
        }
        if ($inferTepForOther && $tep !== null) {
            return round($tep, 4);
        }
        if ($lineMargin !== null) {
            return $lineMargin;
        }

        return $tep !== null ? round($tep, 4) : null;
    }
}
