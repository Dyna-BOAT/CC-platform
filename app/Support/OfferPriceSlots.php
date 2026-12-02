<?php

namespace App\Support;

use App\Models\OfferComparison;
use App\Models\OfferComparisonLine;

/**
 * Više izabranih ponuda po ulozi (puna / rad / materijal) u meta price_slot_picks.
 * DB selected_* ostaju „primarni“ (prvi) radi kompatibilnosti.
 */
final class OfferPriceSlots
{
    public const SLOT_PUNA = 'puna';

    public const SLOT_RAD = 'rad';

    public const SLOT_MATERIJAL = 'materijal';

    /**
     * @return array{puna: list<int>, rad: list<int>, materijal: list<int>}
     */
    public static function forLine(OfferComparison $comparison, OfferComparisonLine $line): array
    {
        $key = (string) $line->id;
        $raw = is_array($comparison->meta['price_slot_picks'][$key] ?? null)
            ? $comparison->meta['price_slot_picks'][$key]
            : null;

        $puna = self::normalizeIds($raw['puna'] ?? null);
        $rad = self::normalizeIds($raw['rad'] ?? null);
        $mat = self::normalizeIds($raw['materijal'] ?? null);

        // Fallback na DB kolone kad meta još nije popunjena.
        if ($puna === [] && $rad === [] && $mat === []) {
            if ((int) ($line->selected_bid_id ?? 0) > 0) {
                $puna = [(int) $line->selected_bid_id];
            }
            if ((int) ($line->selected_rad_bid_id ?? 0) > 0) {
                $rad = [(int) $line->selected_rad_bid_id];
            }
            if ((int) ($line->selected_materijal_bid_id ?? 0) > 0) {
                $mat = [(int) $line->selected_materijal_bid_id];
            }
        }

        return [
            self::SLOT_PUNA => $puna,
            self::SLOT_RAD => $rad,
            self::SLOT_MATERIJAL => $mat,
        ];
    }

    /**
     * @param  array{puna?: list<int>|mixed, rad?: list<int>|mixed, materijal?: list<int>|mixed}  $slots
     * @return array{puna: list<int>, rad: list<int>, materijal: list<int>}
     */
    public static function clean(array $slots): array
    {
        return [
            self::SLOT_PUNA => self::normalizeIds($slots[self::SLOT_PUNA] ?? null),
            self::SLOT_RAD => self::normalizeIds($slots[self::SLOT_RAD] ?? null),
            self::SLOT_MATERIJAL => self::normalizeIds($slots[self::SLOT_MATERIJAL] ?? null),
        ];
    }

    /**
     * Toggle bid u slotu. Dodavanje u puna briše rad/mat; dodavanje u rad/mat briše puna.
     *
     * @return array{puna: list<int>, rad: list<int>, materijal: list<int>}
     */
    public static function toggle(
        array $slots,
        string $slot,
        ?int $bidId
    ): array {
        return self::apply($slots, $slot, $bidId, true);
    }

    /**
     * Premesti / zadrži bid u slotu (bez uklanjanja ako je već tu).
     * Koristi se pri promeni R/M/RM tipa na već izabranoj ćeliji.
     *
     * @return array{puna: list<int>, rad: list<int>, materijal: list<int>}
     */
    public static function assign(
        array $slots,
        string $slot,
        int $bidId
    ): array {
        return self::apply($slots, $slot, $bidId, false);
    }

    /**
     * Remove one bid from its current slot without changing other selections.
     *
     * @return array{puna: list<int>, rad: list<int>, materijal: list<int>}
     */
    public static function remove(array $slots, string $slot, int $bidId): array
    {
        $slots = self::clean($slots);
        if (! in_array($slot, [self::SLOT_PUNA, self::SLOT_RAD, self::SLOT_MATERIJAL], true)) {
            return $slots;
        }

        $slots[$slot] = array_values(array_filter(
            $slots[$slot],
            static fn (int $id) => $id !== $bidId
        ));

        return $slots;
    }

    /**
     * @return array{puna: list<int>, rad: list<int>, materijal: list<int>}
     */
    private static function apply(
        array $slots,
        string $slot,
        ?int $bidId,
        bool $toggle
    ): array {
        $slots = self::clean($slots);

        if ($slot === 'all' || $bidId === null || $bidId <= 0) {
            return [
                self::SLOT_PUNA => [],
                self::SLOT_RAD => [],
                self::SLOT_MATERIJAL => [],
            ];
        }

        if ($slot === self::SLOT_PUNA) {
            $fromSplit = $slots[self::SLOT_RAD] !== [] || $slots[self::SLOT_MATERIJAL] !== [];
            if ($toggle) {
                // Ako bid dolazi iz R/M, prvo ga skini odatle pa ga stavi u puna (ne „toggle off”).
                if ($fromSplit && (
                    in_array($bidId, $slots[self::SLOT_RAD], true)
                    || in_array($bidId, $slots[self::SLOT_MATERIJAL], true)
                )) {
                    $slots[self::SLOT_PUNA] = [$bidId];
                } else {
                    $slots[self::SLOT_PUNA] = self::toggleInList($slots[self::SLOT_PUNA], $bidId);
                }
            } else {
                $slots[self::SLOT_PUNA] = self::ensureInList(
                    array_values(array_filter(
                        $slots[self::SLOT_PUNA],
                        static fn (int $id) => $id !== $bidId
                    )),
                    $bidId
                );
            }
            $slots[self::SLOT_RAD] = [];
            $slots[self::SLOT_MATERIJAL] = [];

            return $slots;
        }

        if ($slot === self::SLOT_RAD || $slot === self::SLOT_MATERIJAL) {
            $slots[self::SLOT_PUNA] = [];
            $other = $slot === self::SLOT_RAD ? self::SLOT_MATERIJAL : self::SLOT_RAD;
            // Isti bid ne može biti u oba R i M.
            $slots[$other] = array_values(array_filter(
                $slots[$other],
                static fn (int $id) => $id !== $bidId
            ));
            $slots[$slot] = $toggle
                ? self::toggleInList($slots[$slot], $bidId)
                : self::ensureInList($slots[$slot], $bidId);

            return $slots;
        }

        return $slots;
    }

    /**
     * @param  list<int>  $list
     * @return list<int>
     */
    private static function ensureInList(array $list, int $bidId): array
    {
        if (! in_array($bidId, $list, true)) {
            $list[] = $bidId;
        }

        return array_values($list);
    }

    /**
     * @param  array{puna: list<int>, rad: list<int>, materijal: list<int>}  $slots
     */
    public static function persist(OfferComparison $comparison, OfferComparisonLine $line, array $slots): void
    {
        $slots = self::clean($slots);
        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $map = is_array($meta['price_slot_picks'] ?? null) ? $meta['price_slot_picks'] : [];
        $key = (string) $line->id;

        if ($slots[self::SLOT_PUNA] === [] && $slots[self::SLOT_RAD] === [] && $slots[self::SLOT_MATERIJAL] === []) {
            unset($map[$key]);
        } else {
            $map[$key] = $slots;
        }
        $meta['price_slot_picks'] = $map;
        $comparison->meta = $meta;
        $comparison->save();

        $line->update([
            'selected_bid_id' => $slots[self::SLOT_PUNA][0] ?? null,
            'selected_rad_bid_id' => $slots[self::SLOT_RAD][0] ?? null,
            'selected_materijal_bid_id' => $slots[self::SLOT_MATERIJAL][0] ?? null,
        ]);
    }

    /**
     * @return list<int>
     */
    public static function allBidIds(array $slots): array
    {
        $slots = self::clean($slots);

        return array_values(array_unique(array_merge(
            $slots[self::SLOT_PUNA],
            $slots[self::SLOT_RAD],
            $slots[self::SLOT_MATERIJAL]
        )));
    }

    /**
     * @param  mixed  $raw
     * @return list<int>
     */
    private static function normalizeIds(mixed $raw): array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return [];
        }
        if (! is_array($raw)) {
            $id = (int) $raw;

            return $id > 0 ? [$id] : [];
        }
        $out = [];
        foreach ($raw as $v) {
            $id = (int) $v;
            if ($id > 0 && ! in_array($id, $out, true)) {
                $out[] = $id;
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $list
     * @return list<int>
     */
    private static function toggleInList(array $list, int $bidId): array
    {
        if (in_array($bidId, $list, true)) {
            return array_values(array_filter($list, static fn (int $id) => $id !== $bidId));
        }
        $list[] = $bidId;

        return array_values($list);
    }
}
