<?php

namespace App\Services\ProjectAssistant;

class ProjectUgovaranjeAnswerBuilder
{
    public static function matches(string $question): bool
    {
        $q = mb_strtolower(trim($question));

        foreach (['ugovoreno', 'ugovor', 'kooperant', 'podizvo', 'izvođač', 'izvodjac', 'izvođači', 'izvodjaci', 'ko je radio', 'ko radi', 'dodeljen', 'angazovan', 'angažovan'] as $needle) {
            if (str_contains($q, $needle)) {
                return true;
            }
        }

        return false;
    }

    public static function matchesNeUgovoreno(string $question): bool
    {
        $q = mb_strtolower(trim($question));

        return str_contains($q, 'nije ugovoreno')
            || str_contains($q, 'neugovoreno')
            || str_contains($q, 'šta nije')
            || str_contains($q, 'sta nije');
    }

    public static function build(array $context): string
    {
        $pregled = $context['ugovaranje_pregled'] ?? self::buildPregled($context);
        $stavke = $pregled['stavke'] ?? [];
        $ugovori = $pregled['potpisani_ugovori'] ?? ($context['ugovori_podizvodjaca'] ?? []);

        if ($stavke === [] && $ugovori === []) {
            return 'U podacima portala za ovaj projekat nema stavki plana podugovaranja sa dodeljenim kooperantom, '
                .'niti potpisanih ugovora sa podizvođačima.';
        }

        $lines = ['Pregled ugovaranja sa kooperantima:', ''];
        $byKooperant = [];

        foreach ($stavke as $stavka) {
            $kooperant = trim((string) ($stavka['kooperant'] ?? ''));
            if ($kooperant === '') {
                $kooperant = 'Kooperant nije eksplicitno dodeljen';
            }
            $byKooperant[$kooperant] ??= [];
            $byKooperant[$kooperant][] = $stavka;
        }

        foreach ($byKooperant as $kooperant => $items) {
            $lines[] = '**'.$kooperant.'**';
            foreach ($items as $item) {
                $sifra = (string) ($item['sifra'] ?? '');
                $opis = (string) ($item['opis'] ?? '');
                $status = (string) ($item['status_efektivan'] ?? '');
                $line = '- '.($sifra !== '' ? $sifra.' — ' : '').($opis !== '' ? $opis : 'Stavka plana');
                $line .= ' (status: '.$status.')';
                $lines[] = $line;
            }
            $lines[] = '';
        }

        if ($ugovori !== []) {
            $lines[] = 'Potpisani ugovori sa podizvođačima:';
            foreach ($ugovori as $ugovor) {
                $lines[] = '- '.($ugovor['kooperant'] ?? 'Nepoznat').' — '.($ugovor['opis_plana'] ?? '').' — '.($ugovor['vrednost'] ?? '');
            }
        }

        return trim(implode("\n", $lines));
    }

  /**
     * @return array<string, mixed>
     */
    public static function buildPregled(array $context): array
    {
        $planStavke = $context['plan_podugovaranja'] ?? $context['plan_ugovaranja'] ?? [];
        $stavke = [];

        foreach ($planStavke as $plan) {
            $statusEfektivan = (string) ($plan['status_ugovaranja_efektivan'] ?? '');
            $kooperant = trim((string) ($plan['izvodjac_kooperant'] ?? ''));
            $imaDinamiku = (int) ($plan['broj_povezanih_dinamika_stavki'] ?? 0) > 0;
            $imaUgovor = (bool) ($plan['ima_ugovor_podizvodjac'] ?? false);

            $relevantna = $kooperant !== ''
                || $imaUgovor
                || $imaDinamiku
                || in_array($statusEfektivan, ['ima_ugovor_podizvodjaca', 'ugovoreno', 'u_toku_ugovaranja', 'dodeljen_kooperant', 'povezano_sa_dinamikom'], true);

            if (! $relevantna) {
                continue;
            }

            $stavke[] = [
                'sifra' => $plan['sifra_ugovaranja'] ?? null,
                'opis' => $plan['opis'] ?? null,
                'kooperant' => $kooperant !== '' ? $kooperant : null,
                'status_efektivan' => $statusEfektivan,
                'status_plana_u_bazi' => $plan['status_plana'] ?? null,
                'vrednost' => $plan['vrednost_ugovora'] ?? $plan['vrednost_plana'] ?? null,
                'valuta' => $plan['valuta'] ?? null,
                'povezane_dinamike' => $plan['povezane_dinamike_stavke'] ?? [],
            ];
        }

        return [
            'broj_stavki' => count($stavke),
            'stavke' => $stavke,
            'potpisani_ugovori' => $context['ugovori_podizvodjaca'] ?? [],
        ];
    }
}
