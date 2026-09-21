<?php

namespace App\Services\Finance;

/**
 * Praćenje predmera iz odobrene ponude: zatvorene pozicije i višak količine.
 */
final class GkPredmerPozicijaProgress
{
    public const VISAK_NAPOMENA_PRAG = 0.20;

    /**
     * @param  list<array{odobreno?:float,realizovano?:float,zatvorena?:bool,sifra?:string|null,opis?:string|null}>  $positions
     * @return array{
     *     total: int,
     *     closed: int,
     *     pct: float,
     *     label: string,
     *     visak_count: int,
     *     visak_over_20: list<array{sifra:?string,opis:?string,odobreno:float,realizovano:float,pct:float,napomena:string}>
     * }
     */
    public static function summarize(array $positions): array
    {
        $total = count($positions);
        $closed = 0;
        $visakCount = 0;
        $over20 = [];

        foreach ($positions as $p) {
            if (! is_array($p)) {
                continue;
            }
            $odobreno = (float) ($p['odobreno'] ?? 0);
            $real = (float) ($p['realizovano'] ?? 0);
            if (! empty($p['zatvorena'])) {
                $closed++;
            }
            $flags = self::surplusFlags($odobreno, $real);
            if ($flags['visak']) {
                $visakCount++;
            }
            if ($flags['over_20']) {
                $over20[] = [
                    'sifra' => isset($p['sifra']) ? (string) $p['sifra'] : null,
                    'opis' => isset($p['opis']) ? (string) $p['opis'] : null,
                    'odobreno' => $odobreno,
                    'realizovano' => $real,
                    'pct' => $flags['pct'],
                    'napomena' => self::surplusNote(
                        $p['sifra'] ?? null,
                        $p['opis'] ?? null,
                        $odobreno,
                        $real,
                        $flags['pct']
                    ),
                ];
            }
        }

        return [
            'total' => $total,
            'closed' => $closed,
            'pct' => $total > 0 ? round($closed / $total * 100, 1) : 0.0,
            'label' => $closed.' / '.$total,
            'visak_count' => $visakCount,
            'visak_over_20' => $over20,
        ];
    }

    /**
     * @return array{visak: bool, over_20: bool, pct: float}
     */
    public static function surplusFlags(float $odobreno, float $realizovano): array
    {
        if ($odobreno <= 0 || $realizovano <= $odobreno + 0.0001) {
            return ['visak' => false, 'over_20' => false, 'pct' => 0.0];
        }
        $pct = round(($realizovano - $odobreno) / $odobreno * 100, 1);

        return [
            'visak' => true,
            'over_20' => ($realizovano - $odobreno) / $odobreno > self::VISAK_NAPOMENA_PRAG,
            'pct' => $pct,
        ];
    }

    public static function surplusNote(mixed $sifra, mixed $opis, float $odobreno, float $realizovano, float $pct): string
    {
        $label = trim(implode(' ', array_filter([
            $sifra !== null && $sifra !== '' ? (string) $sifra : null,
            $opis !== null && $opis !== '' ? (string) $opis : null,
        ])));
        if ($label === '') {
            $label = 'Pozicija predmera';
        }

        return sprintf(
            'Višak količine %.1f%% iznad odobrene (%s: odobreno %s, realizovano %s).',
            $pct,
            $label,
            self::fmt($odobreno),
            self::fmt($realizovano)
        );
    }

    public static function stampNapomenaIfOver20(?string $existing, float $odobreno, float $realizovano, mixed $sifra, mixed $opis): ?string
    {
        $flags = self::surplusFlags($odobreno, $realizovano);
        if (! $flags['over_20']) {
            return $existing;
        }
        $note = self::surplusNote($sifra, $opis, $odobreno, $realizovano, $flags['pct']);
        $base = trim((string) $existing);
        if ($base !== '' && str_contains($base, 'Višak količine')) {
            return $existing;
        }

        return $base === '' ? $note : ($base."\n".$note);
    }

    private static function fmt(float $n): string
    {
        $s = rtrim(rtrim(number_format($n, 3, ',', ''), '0'), ',');

        return $s !== '' ? $s : '0';
    }
}
