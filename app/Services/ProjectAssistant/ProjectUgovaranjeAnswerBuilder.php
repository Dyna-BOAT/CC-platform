<?php

namespace App\Services\ProjectAssistant;

class ProjectUgovaranjeAnswerBuilder
{
    public static function matches(string $question): bool
    {
        $q = mb_strtolower(trim($question));

        $patterns = [
            'ugovoreno',
            'ugovor',
            'kooperant',
            'podizvo',
            'izvođač',
            'izvodjac',
            'izvođači',
            'izvodjaci',
            'ko je radio',
            'ko radi',
            'dodeljen',
            'angazovan',
            'angažovan',
        ];

        foreach ($patterns as $needle) {
            if (str_contains($q, $needle)) {
                return true;
            }
        }

        return false;
    }

    public static function build(array $context): string
    {
        $pregled = $context['ugovaranje_pregled'] ?? self::buildPregled($context);
        $stavke = $pregled['stavke'] ?? [];
        $ugovori = $pregled['potpisani_ugovori'] ?? ($context['ugovori_podizvodjaca'] ?? []);

        if ($stavke === [] && $ugovori === []) {
            return 'U podacima portala za ovaj projekat nema stavki plana podugovaranja sa dodeljenim kooperantom, '
                .'niti potpisanih ugovora sa podizvođačima. '
                .'Status „nije ugovoreno” na planu sam po sebi ne znači da nema izvođača — proverite da li je kooperant dodeljen na planu podugovaranja.';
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
                $statusPlana = (string) ($item['status_plana_u_bazi'] ?? '');
                $vrednost = (string) ($item['vrednost'] ?? '');
                $valuta = (string) ($item['valuta'] ?? '');

                $line = '- ';
                if ($sifra !== '') {
                    $line .= $sifra.' — ';
                }
                $line .= $opis !== '' ? $opis : 'Stavka plana';
                $line .= ' (status: '.$status;
                if ($statusPlana !== '' && $statusPlana !== $status) {
                    $line .= ', status u bazi: '.$statusPlana;
                }
                $line .= ')';
                if ($vrednost !== '') {
                    $line .= ' — vrednost: '.$vrednost.($valuta !== '' ? ' '.$valuta : '');
                }

                $dinamika = $item['povezane_dinamike'] ?? [];
                if ($dinamika !== []) {
                    $dinLabels = array_map(
                        fn ($d) => trim((string) (($d['sifra'] ?? '').' '.($d['opis'] ?? ''))),
                        array_slice($dinamika, 0, 5)
                    );
                    $line .= '. Dinamika: '.implode('; ', array_filter($dinLabels));
                    if (count($dinamika) > 5) {
                        $line .= ' (+'.(count($dinamika) - 5).' stavki)';
                    }
                }

                $lines[] = $line;
            }
            $lines[] = '';
        }

        if ($ugovori !== []) {
            $lines[] = 'Potpisani ugovori sa podizvođačima:';
            foreach ($ugovori as $ugovor) {
                $kooperant = (string) ($ugovor['kooperant'] ?? 'Nepoznat kooperant');
                $opis = (string) ($ugovor['opis_plana'] ?? '');
                $vrednost = (string) ($ugovor['vrednost'] ?? '');
                $period = (string) ($ugovor['period'] ?? '');
                $line = '- '.$kooperant;
                if ($opis !== '') {
                    $line .= ' — '.$opis;
                }
                if ($vrednost !== '') {
                    $line .= ' — '.$vrednost;
                }
                if ($period !== '' && $period !== '— – —') {
                    $line .= ' — period: '.$period;
                }
                $lines[] = $line;
            }
            $lines[] = '';
        }

        $fin = $context['finansijska_rekapitulacija'] ?? null;
        if (is_array($fin)) {
            $poValuti = $fin['ukupno_vrednost_ugovora_podizvodjaca_po_valuti'] ?? [];
            if ($poValuti !== []) {
                $lines[] = 'Ukupno po ugovorima podizvođača:';
                foreach ($poValuti as $valuta => $iznos) {
                    $lines[] = '- '.$iznos.' '.$valuta;
                }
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
                || in_array($statusEfektivan, [
                    'ima_ugovor_podizvodjaca',
                    'ugovoreno',
                    'u_toku_ugovaranja',
                    'dodeljen_kooperant',
                    'povezano_sa_dinamikom',
                ], true);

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
