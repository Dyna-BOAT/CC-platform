<?php

namespace App\Services\Finance;

use App\Models\SituacijaUlazna;
use App\Models\UgovorPodizvodjac;
use App\Support\SrAmountFormat;
use Illuminate\Support\Collection;

class UlaznaFakturaUgovorSaldo
{
    /** Avans + privremene situacije ne smeju preći ovaj procenat ugovorene vrednosti. */
    public const PRIVREMENE_LIMIT_PROCENAT = 90.0;

    /**
     * @param  Collection<int, SituacijaUlazna|array<string, mixed>>  $situacije
     * @return array<string, mixed>
     */
    public static function izracunaj(UgovorPodizvodjac $ugovor, Collection $situacije): array
    {
        $vrednostUgovora = (float) ($ugovor->vrednost ?? 0);
        $valuta = $ugovor->valuta ?: 'RSD';

        $avans = self::sumByTip($situacije, 'avans');
        $privremene = self::sumByTip($situacije, 'privremena');
        $konacna = self::sumByTip($situacije, 'konacna');

        $iskorisceno = round($avans + $privremene, 2);
        $limit90 = round($vrednostUgovora * self::PRIVREMENE_LIMIT_PROCENAT / 100, 2);
        $preostaloZaKonacnu = round(max(0, $vrednostUgovora - $iskorisceno), 2);
        $preostaloDoLimita90 = round(max(0, $limit90 - $iskorisceno), 2);
        $iskoriscenoProcenat = $vrednostUgovora > 0
            ? round($iskorisceno / $vrednostUgovora * 100, 2)
            : 0.0;
        $unutarLimita90 = $vrednostUgovora <= 0 || $iskorisceno <= $limit90 + 0.009;

        return [
            'vrednost_ugovora' => $vrednostUgovora,
            'valuta' => $valuta,
            'avans_evidentirano' => $avans,
            'privremene_evidentirano' => $privremene,
            'konacna_evidentirano' => $konacna,
            'iskorisceno_avans_i_privremene' => $iskorisceno,
            'iskorisceno_procenat' => $iskoriscenoProcenat,
            'limit_privremene_procenat' => self::PRIVREMENE_LIMIT_PROCENAT,
            'limit_privremene_iznos' => $limit90,
            'preostalo_do_limita_90' => $preostaloDoLimita90,
            'unutar_limita_90' => $unutarLimita90,
            'preostalo_za_konacnu' => $preostaloZaKonacnu,
            'preostalo_za_naplatu' => $preostaloZaKonacnu,
            'vrednost_ugovora_fmt' => SrAmountFormat::format($vrednostUgovora),
            'avans_evidentirano_fmt' => SrAmountFormat::format($avans),
            'privremene_evidentirano_fmt' => SrAmountFormat::format($privremene),
            'iskorisceno_fmt' => SrAmountFormat::format($iskorisceno),
            'preostalo_za_konacnu_fmt' => SrAmountFormat::format($preostaloZaKonacnu),
            'preostalo_do_limita_90_fmt' => SrAmountFormat::format($preostaloDoLimita90),
            'limit_privremene_iznos_fmt' => SrAmountFormat::format($limit90),
            'opis_pravilo' => 'Avans i privremene situacije ukupno do '
                . number_format(self::PRIVREMENE_LIMIT_PROCENAT, 0, ',', '.')
                . '% ugovorene vrednosti. Konačna situacija = preostalo od ugovora nakon avansa i privremenih.',
        ];
    }

    /**
     * @param  Collection<int, SituacijaUlazna|array<string, mixed>>  $situacije
     */
    private static function sumByTip(Collection $situacije, string $tip): float
    {
        return (float) $situacije
            ->filter(fn ($s) => self::normalizeTip($s) === $tip)
            ->sum(fn ($s) => self::extractVrednost($s));
    }

    /**
     * @param  SituacijaUlazna|array<string, mixed>  $s
     */
    private static function normalizeTip($s): string
    {
        $tip = is_array($s)
            ? ($s['tip'] ?? '')
            : ($s->tip ?? '');

        $t = strtolower(trim((string) $tip));

        return match ($t) {
            'avans' => 'avans',
            'privremena' => 'privremena',
            'konacna', 'končna' => 'konacna',
            default => 'ostalo',
        };
    }

    /**
     * @param  SituacijaUlazna|array<string, mixed>  $s
     */
    private static function extractVrednost($s): float
    {
        if (is_array($s)) {
            return (float) ($s['vrednost'] ?? 0);
        }

        return (float) ($s->vrednost ?? 0);
    }
}
