<?php

namespace App\Services\ProjectAssistant;

class ProjectUgovaranjeAnswerBuilder
{
    public static function matchesNeUgovoreno(string $question): bool
    {
        $q = mb_strtolower(trim($question));

        $patterns = [
            'ne ugovoreno',
            'nije ugovoreno',
            'nije ugovoren',
            'neugovoreno',
            'nije potpisan',
            'nije zaključen',
            'nije zakljucen',
            'ostalo ne ugovoreno',
            'šta nije ugovoreno',
            'sta nije ugovoreno',
            'koji nisu ugovoreni',
            'koje nisu ugovorene',
            'šta još nije',
            'sta jos nije',
        ];

        foreach ($patterns as $needle) {
            if (str_contains($q, $needle)) {
                return true;
            }
        }

        if (preg_match('/\bostalo\b.*\bne\b/u', $q) && str_contains($q, 'ugovor')) {
            return true;
        }

        return false;
    }

    public static function matches(string $question): bool
    {
        if (self::matchesNeUgovoreno($question)) {
            return false;
        }

        $q = mb_strtolower(trim($question));

        $patterns = [
            'šta je ugovoreno',
            'sta je ugovoreno',
            'ugovoreno sa',
            'ugovoreni kooperant',
            'potpisani ugovor',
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

        if (str_contains($q, 'ugovoreno') && ! str_contains($q, 'ne ugovoreno') && ! str_contains($q, 'nije ugovoreno')) {
            return true;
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

    public static function buildNeUgovoreno(array $context): string
    {
        $planStavke = $context['plan_podugovaranja'] ?? $context['plan_ugovaranja'] ?? [];

        $neUgovoreno = array_values(array_filter(
            $planStavke,
            fn ($p) => ! in_array($p['status_ugovaranja_efektivan'] ?? '', [
                'ima_ugovor_podizvodjaca',
                'ugovoreno',
            ], true)
        ));

        usort($neUgovoreno, fn ($a, $b) => strcmp(
            (string) ($a['sifra_ugovaranja'] ?? ''),
            (string) ($b['sifra_ugovaranja'] ?? '')
        ));

        if ($neUgovoreno === []) {
            return 'Sve stavke plana podugovaranja imaju potpisan ugovor sa podizvođačem ili su označene kao ugovorene.';
        }

        $bezKooperanta = [];
        $uToku = [];

        foreach ($neUgovoreno as $plan) {
            $status = (string) ($plan['status_ugovaranja_efektivan'] ?? 'nije_ugovoreno');
            $kooperant = trim((string) ($plan['izvodjac_kooperant'] ?? ''));

            if ($status === 'nije_ugovoreno' && $kooperant === '') {
                $bezKooperanta[] = $plan;
            } else {
                $uToku[] = $plan;
            }
        }

        $lines = [
            'Stavke koje još nisu potpuno ugovorene (nema potpisanog ugovora podizvođača):',
            'Ukupno: '.count($neUgovoreno),
            '',
        ];

        if ($bezKooperanta !== []) {
            $lines[] = '**Bez kooperanta i bez ugovora ('.count($bezKooperanta).'):**';
            foreach ($bezKooperanta as $plan) {
                $lines[] = self::formatPlanLine($plan);
            }
            $lines[] = '';
        }

        if ($uToku !== []) {
            $lines[] = '**U toku ugovaranja — kooperant ili ponuda postoji, ugovor još nije potpisan ('.count($uToku).'):**';
            foreach ($uToku as $plan) {
                $lines[] = self::formatPlanLine($plan, true);
            }
            $lines[] = '';
        }

        $fin = $context['finansijska_rekapitulacija'] ?? null;
        if (is_array($fin)) {
            $poValuti = [];
            foreach ($neUgovoreno as $plan) {
                $valuta = (string) ($plan['valuta'] ?? 'NEPOZNATA');
                $iznos = self::parseAmount($plan['vrednost_plana'] ?? null);
                if ($iznos > 0) {
                    $poValuti[$valuta] = ($poValuti[$valuta] ?? 0) + $iznos;
                }
            }
            if ($poValuti !== []) {
                $lines[] = 'Planirana vrednost neugovorenih stavki:';
                foreach ($poValuti as $valuta => $iznos) {
                    $lines[] = '- '.number_format($iznos, 2, ',', '.').' '.$valuta;
                }
            }
        }

        return trim(implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private static function formatPlanLine(array $plan, bool $showKooperant = false): string
    {
        $sifra = (string) ($plan['sifra_ugovaranja'] ?? '');
        $opis = (string) ($plan['opis'] ?? '');
        $status = (string) ($plan['status_ugovaranja_efektivan'] ?? '');
        $statusPlana = (string) ($plan['status_plana'] ?? '');
        $vrednost = (string) ($plan['vrednost_plana'] ?? '');
        $valuta = (string) ($plan['valuta'] ?? '');
        $pocetak = (string) ($plan['pocetak_ir'] ?? '');
        $kraj = (string) ($plan['kraj_ir'] ?? '');

        $line = '- ';
        if ($sifra !== '') {
            $line .= $sifra.' — ';
        }
        $line .= $opis !== '' ? $opis : 'Stavka plana';
        $line .= ' (status: '.$status;
        if ($statusPlana !== '' && $statusPlana !== $status) {
            $line .= ', u bazi: '.$statusPlana;
        }
        $line .= ')';

        if ($showKooperant) {
            $kooperant = trim((string) ($plan['izvodjac_kooperant'] ?? ''));
            if ($kooperant !== '') {
                $line .= ' — kooperant: '.$kooperant;
            }
        }

        if ($vrednost !== '') {
            $line .= ' — vrednost plana: '.$vrednost.($valuta !== '' ? ' '.$valuta : '');
        }

        if ($pocetak !== '' || $kraj !== '') {
            $line .= ' — IR: '.($pocetak !== '' ? $pocetak : '?').' – '.($kraj !== '' ? $kraj : '?');
        }

        $dinamika = $plan['povezane_dinamike_stavke'] ?? [];
        if ($dinamika !== []) {
            $line .= ' — '.count($dinamika).' stavki dinamike';
        }

        return $line;
    }

    private static function parseAmount(?string $formatted): float
    {
        if ($formatted === null || $formatted === '') {
            return 0.0;
        }

        $parts = preg_split('/\s+/', trim($formatted));
        $number = $parts[0] ?? '0';
        $number = str_replace('.', '', $number);
        $number = str_replace(',', '.', $number);

        return (float) $number;
    }

    /**
     * @return array<string, mixed>
     */
    public static function buildPregledNeUgovoreno(array $context): array
    {
        $planStavke = $context['plan_podugovaranja'] ?? $context['plan_ugovaranja'] ?? [];
        $stavke = array_values(array_filter(
            $planStavke,
            fn ($p) => ! in_array($p['status_ugovaranja_efektivan'] ?? '', [
                'ima_ugovor_podizvodjaca',
                'ugovoreno',
            ], true)
        ));

        return [
            'broj_stavki' => count($stavke),
            'stavke' => array_map(fn ($plan) => [
                'sifra' => $plan['sifra_ugovaranja'] ?? null,
                'opis' => $plan['opis'] ?? null,
                'kooperant' => $plan['izvodjac_kooperant'] ?? null,
                'status_efektivan' => $plan['status_ugovaranja_efektivan'] ?? null,
                'status_plana_u_bazi' => $plan['status_plana'] ?? null,
                'vrednost' => $plan['vrednost_plana'] ?? null,
                'valuta' => $plan['valuta'] ?? null,
            ], $stavke),
        ];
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
