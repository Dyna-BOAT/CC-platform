<?php

namespace App\Services\Finance;

use App\Models\SituacijaUlazna;
use App\Models\UgovorPodizvodjac;
use App\Support\SrAmountFormat;
use Illuminate\Support\Collection;

class UlaznaFakturaStavkeLista
{
    /**
     * Jedna hronološka lista: avans → privremene (1, 2, …) → konačna.
     *
     * @param  Collection<int, SituacijaUlazna|array<string,mixed>>  $situacije
     * @return array<int, array<string, mixed>>
     */
    public static function build(UgovorPodizvodjac $ugovor, Collection $situacije): array
    {
        $normalize = fn ($s) => is_array($s)
            ? strtolower(trim((string) ($s['tip'] ?? '')))
            : self::normalizeTip($s->tip ?? null);

        $avansRows = $situacije->filter(fn ($s) => $normalize($s) === 'avans')->values();
        $privremene = $situacije->filter(fn ($s) => $normalize($s) === 'privremena')->values();
        $konacne = $situacije->filter(fn ($s) => $normalize($s) === 'konacna')->values();
        $ostalo = $situacije->filter(fn ($s) => $normalize($s) === 'ostalo')->values();

        $avansProcenat = $ugovor->avansProcenat();
        $avansOcekivan = $ugovor->imaAvans();
        $avansIznosUgovor = $ugovor->izracunatiAvansIznos();
        $valuta = $ugovor->valuta ?: 'RSD';

        $list = [];
        $rb = 0;

        if ($avansOcekivan && $avansRows->isEmpty()) {
            $avansNaziv = 'Predviđen avans po ugovoru';
            if ($ugovor->avansJeProcenat() && $avansProcenat > 0) {
                $avansNaziv .= ' (' . rtrim(rtrim(number_format($avansProcenat, 2, ',', '.'), '0'), ',') . '%)';
            } elseif (! $ugovor->avansJeProcenat() && $avansIznosUgovor > 0) {
                $avansNaziv .= ' (' . number_format($avansIznosUgovor, 2, ',', '.') . ' ' . $valuta . ')';
            }
            $list[] = self::placeholderRow(++$rb, 'Avans', 'avans', 'nije_evidentirano', $avansIznosUgovor, $valuta, $avansNaziv);
        } elseif ($avansRows->isNotEmpty()) {
            foreach ($avansRows as $s) {
                $list[] = self::rowFromSituacija(++$rb, 'Avans', 'avans', 'evidentirano', $s);
            }
        }

        foreach ($privremene as $index => $s) {
            $list[] = self::rowFromSituacija(++$rb, ($index + 1) . '. privremena', 'privremena', 'evidentirano', $s);
        }

        if ($konacne->isEmpty()) {
            $list[] = self::placeholderRow(++$rb, 'Konačna', 'konacna', 'nije_evidentirano', null, $valuta, 'Konačna faktura — nije evidentirano');
        } else {
            foreach ($konacne as $s) {
                $list[] = self::rowFromSituacija(++$rb, 'Konačna', 'konacna', 'evidentirano', $s);
            }
        }

        foreach ($ostalo as $s) {
            $summary = self::toSummary($s);
            $list[] = [
                'rb' => ++$rb,
                'tip' => $summary['tip'] ?? 'ostalo',
                'tip_label' => $summary['tip'] ?: 'Ostalo',
                'status' => 'evidentirano',
                'bar' => $summary['bar'],
                'naziv' => $summary['naziv'],
                'datum' => $summary['datum'],
                'vrednost' => $summary['vrednost'],
                'vrednost_fmt' => SrAmountFormat::format($summary['vrednost']),
                'valuta' => $summary['valuta'],
                'procenat' => $summary['procenat'],
            ];
        }

        return $list;
    }

    /**
     * @return array<string, mixed>
     */
    private static function placeholderRow(
        int $rb,
        string $tipLabel,
        string $tip,
        string $status,
        ?float $vrednost,
        string $valuta,
        string $naziv
    ): array {
        return [
            'rb' => $rb,
            'tip' => $tip,
            'tip_label' => $tipLabel,
            'status' => $status,
            'bar' => null,
            'naziv' => $naziv,
            'datum' => null,
            'vrednost' => $vrednost,
            'vrednost_fmt' => $vrednost !== null ? SrAmountFormat::format($vrednost) : '—',
            'valuta' => $valuta,
            'procenat' => null,
        ];
    }

    /**
     * @param  SituacijaUlazna|array<string,mixed>  $s
     * @return array<string, mixed>
     */
    private static function rowFromSituacija(int $rb, string $tipLabel, string $tip, string $status, $s): array
    {
        $summary = self::toSummary($s);

        return [
            'rb' => $rb,
            'tip' => $tip,
            'tip_label' => $tipLabel,
            'status' => $status,
            'bar' => $summary['bar'],
            'naziv' => $summary['naziv'],
            'datum' => $summary['datum'],
            'vrednost' => $summary['vrednost'],
            'vrednost_fmt' => SrAmountFormat::format($summary['vrednost']),
            'valuta' => $summary['valuta'],
            'procenat' => $summary['procenat'],
        ];
    }

    /**
     * @param  SituacijaUlazna|array<string,mixed>  $s
     * @return array<string, mixed>
     */
    private static function toSummary($s): array
    {
        if (is_array($s)) {
            $v = (float) ($s['vrednost'] ?? 0);

            return [
                'tip' => $s['tip'] ?? null,
                'naziv' => $s['naziv'] ?? '—',
                'bar' => $s['bar'] ?? null,
                'datum' => $s['datum'] ?? null,
                'vrednost' => $v,
                'valuta' => $s['valuta'] ?? 'RSD',
                'procenat' => $s['procenat'] ?? null,
            ];
        }

        $datum = $s->datum_izdavanja ?? $s->datum;

        return [
            'tip' => $s->tip,
            'naziv' => $s->naziv,
            'bar' => $s->bar,
            'datum' => $datum?->format('d.m.Y'),
            'vrednost' => (float) ($s->vrednost ?? 0),
            'valuta' => $s->valuta ?: 'RSD',
            'procenat' => $s->procenat_izvedenih_radova,
        ];
    }

    private static function normalizeTip(?string $tip): string
    {
        $t = strtolower(trim((string) $tip));

        return match ($t) {
            'avans' => 'avans',
            'privremena' => 'privremena',
            'konacna', 'končna' => 'konacna',
            default => 'ostalo',
        };
    }
}
