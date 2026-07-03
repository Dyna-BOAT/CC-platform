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

    public static function problemi(array $context, string $question = ''): string
    {
        $lines = [];
        $mesecno = $context['mesecno_pracenje'] ?? null;

        if (is_array($mesecno)) {
            $period = $mesecno['period'] ?? '';
            $lines[] = '**Mesečni pregled projekta** (koordinaciono telo) — '.$period;
            if (! empty($mesecno['period_od']) || ! empty($mesecno['period_do'])) {
                $lines[] = 'Period stanja radova: '.($mesecno['period_od'] ?? '—').' – '.($mesecno['period_do'] ?? '—');
            }

            $hasField = false;
            foreach (ProjectMesecnoPracenjeSnapshot::labeledFields() as $key => $label) {
                $value = $mesecno[$key] ?? null;
                if ($value === null || trim((string) $value) === '') {
                    continue;
                }
                $hasField = true;
                if ($key === 'kasnjenje_dana') {
                    $lines[] = '- '.$label.': '.$value;
                } else {
                    $lines[] = '- '.$label.':';
                    $lines[] = '  '.trim((string) $value);
                }
            }

            if (! $hasField) {
                $lines[] = '- Unos za ovaj mesec postoji, ali polja za probleme nisu popunjena.';
            }
            $lines[] = '';
        } else {
            $lines[] = '**Mesečni pregled:** nema unosa u portalu. Podaci sa sastanka koordinacionog tela evidentiraju se na stranici „Mesečno praćenje projekta”.';
            $lines[] = '';
        }

        $isteklo = $context['grupe']['isteklo'] ?? [];
        if ($isteklo !== []) {
            $lines[] = '**Istekli rokovi** ('.count($isteklo).'):';
            foreach (array_slice($isteklo, 0, 8) as $r) {
                $lines[] = '- '.($r['naziv'] ?? 'rok').' — '.($r['datum'] ?? '');
            }
            $lines[] = '';
        }

        $neUgovoreno = array_values(array_filter(
            $context['plan_podugovaranja'] ?? [],
            fn ($p) => ($p['status_ugovaranja_efektivan'] ?? '') === 'nije_ugovoreno'
        ));
        if ($neUgovoreno !== []) {
            $lines[] = '**Nije ugovoreno** ('.count($neUgovoreno).' stavki):';
            foreach (array_slice($neUgovoreno, 0, 5) as $p) {
                $lines[] = '- '.($p['opis'] ?? 'stavka');
            }
            $lines[] = '';
        }

        if (count($lines) <= 2 && ! is_array($mesecno)) {
            $text = 'U evidenciji nema evidentiranih problema — nema mesečnog pregleda, isteklih rokova ni stavki bez ugovaranja.';
        } elseif (is_array($mesecno) && ! ($isteklo !== [] || $neUgovoreno !== [])) {
            $onlyEmptyMesecno = true;
            foreach (ProjectMesecnoPracenjeSnapshot::labeledFields() as $key => $label) {
                $value = $mesecno[$key] ?? null;
                if ($value !== null && trim((string) $value) !== '') {
                    $onlyEmptyMesecno = false;
                    break;
                }
            }
            if ($onlyEmptyMesecno && $isteklo === [] && $neUgovoreno === []) {
                $text = 'Za poslednji mesečni pregled ('.($mesecno['period'] ?? '').') nisu uneti podaci o problemima. Popunite sekcije 2.A–2.E na stranici Mesečno praćenje projekta.';
            } else {
                $text = trim(implode("\n", $lines));
            }
        } else {
            $text = trim(implode("\n", $lines));
        }

        if (self::shouldRecommendKooperanti($context, $question)) {
            $snippet = app(ProjectKooperantPonudeAnswerBuilder::class)->buildRecommendationSnippet($question);
            if ($snippet !== '') {
                $text .= $snippet;
            }
        }

        return $text;
    }

    private static function shouldRecommendKooperanti(array $context, string $question): bool
    {
        $q = mb_strtolower(trim($question));
        if ($q === '') {
            return false;
        }

        $asksEngagement = (bool) preg_match(
            '/\b(angažov|angazov|kooperant|koga smo|preporuč|preporuc|ko da|koga da|najpovoljnij)\b/u',
            $q
        );

        $mesecno = $context['mesecno_pracenje'] ?? null;
        $hasProblems = false;
        if (is_array($mesecno)) {
            $hasProblems = ! empty($mesecno['kasnjenje_dana'])
                || ! empty(trim((string) ($mesecno['kriticne_pozicije'] ?? '')));
        }
        $hasProblems = $hasProblems || ($context['grupe']['isteklo'] ?? []) !== [];

        $hasWorkCategory = (bool) preg_match(
            '/\b(beton|radovi|izvođenj|izvodjenj|instalac|fasad|zemlj|ag\b)\w*/u',
            $q
        );

        return $asksEngagement || ($hasProblems && $hasWorkCategory);
    }
}
