<?php

namespace App\Services\ProjectAssistant;

class ProjectDinamikaAnswerBuilder
{
    public static function pregled(array $context, string $question): string
    {
        $pregled = $context['dinamika_pregled'] ?? [];
        $verzija = $pregled['aktivna_verzija'] ?? $context['verzija_dinamike'] ?? null;
        $brojStavki = (int) ($pregled['broj_stavki'] ?? $context['broj_stavki_dinamike'] ?? 0);
        $verzije = $pregled['verzije']['versions'] ?? [];
        $poslednjaPotvrdjena = $pregled['verzije']['poslednja_potvrdjena'] ?? null;

        if (! $verzija) {
            return 'Dinamika izvođenja nije u evidenciji za ovaj projekat — nema unetih ili potvrđenih verzija u portalu.';
        }

        $q = mb_strtolower($question);
        if (preg_match('/\b(imamo li|da li imamo|postoji li)\b.*\bdinamik/u', $q)) {
            $ukupnoVerzija = count($verzije);

            return 'Da — dinamika izvođenja postoji u bazi. Aktivna verzija: '.$verzija
                .($poslednjaPotvrdjena ? ' (poslednja potvrđena: '.$poslednjaPotvrdjena.')' : '')
                .'. Stavki u aktivnoj verziji: '.$brojStavki
                .($ukupnoVerzija > 0 ? '. Ukupno verzija u projektu: '.$ukupnoVerzija.'.' : '.');
        }

        $lines = [
            'Dinamika izvođenja je u evidenciji (podaci iz portala).',
            'Aktivna verzija: '.$verzija.($poslednjaPotvrdjena && (int) $poslednjaPotvrdjena === (int) $verzija ? ' (potvrđena)' : '').'.',
        ];

        if ($verzije !== []) {
            $statusi = array_map(
                fn ($v) => 'v'.($v['verzija_br'] ?? '?').' ['.($v['status_verzije'] ?? 'draft').']',
                array_slice($verzije, 0, 12)
            );
            $lines[] = 'Verzije u projektu ('.count($verzije).'): '.implode(', ', $statusi)
                .(count($verzije) > 12 ? '…' : '').'.';
        }

        $lines[] = 'Stavki u aktivnoj verziji: '.$brojStavki.'.';
        $lines[] = '';

        $stavke = $context['radovi_i_izvrsioci'] ?? [];
        if ($stavke === []) {
            $lines[] = 'Nema stavki u aktivnoj verziji (proverite da li je verzija popunjena).';
        } else {
            $lines[] = 'Primer stavki iz baze:';
            foreach (array_slice($stavke, 0, 10) as $r) {
                $line = '- '.($r['opis'] ?? 'stavka');
                $meta = array_filter([
                    ! empty($r['planirani_pocetak']) ? 'početak '.$r['planirani_pocetak'] : null,
                    ! empty($r['planirani_kraj']) ? 'kraj '.$r['planirani_kraj'] : null,
                    $r['status_aktivnosti'] ?? null,
                    $r['izvodjac_kooperant'] ?? null,
                ]);
                if ($meta !== []) {
                    $line .= ' — '.implode(', ', $meta);
                }
                $lines[] = $line;
            }
            if (count($stavke) > 10) {
                $lines[] = '… i još '.(count($stavke) - 10).' stavki.';
            }
        }

        return trim(implode("\n", $lines));
    }

    public static function promene(array $context): string
    {
        $pregled = $context['dinamika_pregled'] ?? [];
        $verzija = $pregled['aktivna_verzija'] ?? $context['verzija_dinamike'] ?? null;
        $verzije = $pregled['verzije']['versions'] ?? [];
        $promene = $context['dinamika_promene_poslednje'] ?? [];

        if (! $verzija && $verzije === []) {
            return 'Nema dinamike izvođenja u evidenciji — nema ni istorije promena.';
        }

        $lines = [];
        if ($verzije !== []) {
            $poslednjaPotvrdjena = $pregled['verzije']['poslednja_potvrdjena'] ?? null;
            $lines[] = 'Verzije dinamike u projektu: '.count($verzije)
                .($poslednjaPotvrdjena ? ' (poslednja potvrđena: '.$poslednjaPotvrdjena.')' : '').'.';
        }

        if ($promene === []) {
            $lines[] = 'Istorija promena (audit log) još nije zabeležena za ovaj projekat ili tabela nije dostupna.';

            return trim(implode("\n", $lines));
        }

        $lines[] = '';
        $lines[] = 'Poslednje promene dinamike:';

        foreach (array_slice($promene, 0, 15) as $p) {
            $datum = $p['created_at'] ?? '';
            $akcija = $p['action_label'] ?? $p['action'] ?? 'izmena';
            $stavka = $p['stavka_label'] ?? 'Stavka';
            $korisnik = $p['user'] ?? null;
            $verzijaBr = $p['verzija_br'] ?? null;

            $line = '- '.$datum.' — '.$akcija.' — '.$stavka;
            if ($verzijaBr) {
                $line .= ' (verzija '.$verzijaBr.')';
            }

            $summary = self::summarizeChanges($p['changes_summary'] ?? []);
            if ($summary !== '') {
                $line .= ': '.$summary;
            }
            if ($korisnik) {
                $line .= ' ('.$korisnik.')';
            }
            $lines[] = $line;
        }

        if (count($promene) > 15) {
            $lines[] = '… i još '.(count($promene) - 15).' zapisa u istoriji.';
        }

        return trim(implode("\n", $lines));
    }

    /**
     * @param  list<array<string, mixed>>  $changes
     */
    private static function summarizeChanges(array $changes): string
    {
        $parts = [];
        foreach (array_slice($changes, 0, 3) as $c) {
            $label = $c['label'] ?? $c['field'] ?? 'polje';
            $old = $c['old'] ?? '—';
            $new = $c['new'] ?? '—';
            if (is_array($old)) {
                $old = json_encode($old, JSON_UNESCAPED_UNICODE);
            }
            if (is_array($new)) {
                $new = json_encode($new, JSON_UNESCAPED_UNICODE);
            }
            $parts[] = $label.' '.$old.' → '.$new;
        }

        return implode('; ', $parts);
    }
}
