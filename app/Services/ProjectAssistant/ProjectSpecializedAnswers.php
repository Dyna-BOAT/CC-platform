<?php

namespace App\Services\ProjectAssistant;

class ProjectSpecializedAnswers
{
    public static function rokovi(array $context): string
    {
        $lines = ['Pregled rokova:', ''];
        foreach (['isteklo' => 'Isteklo', 'uskoro_7' => 'U narednih 7 dana', 'uskoro_30' => 'U narednih 30 dana'] as $key => $label) {
            $items = $context['grupe'][$key] ?? [];
            $lines[] = $label.' ('.count($items).'):';
            foreach (array_slice($items, 0, 10) as $r) {
                $lines[] = '- '.$r['naziv'].' — '.$r['datum'];
            }
            $lines[] = '';
        }

        return trim(implode("\n", $lines));
    }

    public static function tim(array $context): string
    {
        $tim = $context['tim'] ?? [];
        if ($tim === []) {
            return 'Matrica komunikacije je prazna za ovaj projekat.';
        }

        $lines = ['Tim na projektu (matrica komunikacije):', ''];
        foreach ($tim as $m) {
            $lines[] = '- '.($m['ime'] ?? '').' — '.($m['uloga'] ?? '').' ('.($m['kompanija'] ?? '').')';
        }

        return trim(implode("\n", $lines));
    }

    public static function finansije(array $context): string
    {
        $fin = $context['finansijska_rekapitulacija'] ?? [];
        if ($fin === []) {
            return 'Nema finansijskog pregleda u kontekstu projekta.';
        }

        $lines = ['Finansijski pregled:', ''];
        if (! empty($fin['vrednost_ugovora_investitora'])) {
            $lines[] = 'Ugovor investitora: '.$fin['vrednost_ugovora_investitora'];
        }
        $lines[] = 'Broj ugovora sa podizvođačima: '.($fin['broj_ugovora_podizvodjaca'] ?? 0);

        return trim(implode("\n", $lines));
    }

    public static function dinamika(array $context): string
    {
        $verzija = $context['verzija_dinamike'] ?? null;
        $broj = (int) ($context['broj_stavki_dinamike'] ?? 0);

        if (! $verzija) {
            return 'Ne — dinamika izvođenja nije uneta ili nema potvrđene verzije u portalu.';
        }

        return 'Da — dinamika postoji. Potvrđena verzija: '.$verzija.'. Broj stavki: '.$broj.'.';
    }
}
