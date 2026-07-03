<?php

namespace App\Services\ProjectAssistant;

use App\Models\Project;
use App\Services\ProjectPonudeIzvestajService;

class ProjectBriefBuilder
{
    public function __construct(
        private readonly ProjectPonudeIzvestajService $ponudeIzvestaj,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(array $context, Project $project): array
    {
        $mesecno = $context['mesecno_pracenje'] ?? null;
        $problemi = [];
        if (is_array($mesecno)) {
            if (! empty($mesecno['kasnjenje_dana'])) {
                $problemi[] = 'Kašnjenje: '.$mesecno['kasnjenje_dana'].' dana';
            }
            if (! empty($mesecno['kriticne_pozicije'])) {
                $problemi[] = 'Kritične pozicije: '.mb_substr(trim((string) $mesecno['kriticne_pozicije']), 0, 200);
            }
        }

        $isteklo = count($context['grupe']['isteklo'] ?? []);
        $uskoro7 = count($context['grupe']['uskoro_7'] ?? []);
        $dinamika = $context['dinamika_pregled'] ?? [];
        $neUgovoreno = count(array_filter(
            $context['plan_podugovaranja'] ?? [],
            fn ($p) => ($p['status_ugovaranja_efektivno'] ?? '') === 'nije_ugovoreno'
        ));

        $ponudeSažetak = null;
        try {
            $izv = $this->ponudeIzvestaj->build($project);
            foreach ($izv['metrics'] ?? [] as $m) {
                if (($m['key'] ?? '') === 'pristiglo_ponuda') {
                    $ponudeSažetak = $m['value'] ?? 0;
                }
            }
        } catch (\Throwable) {
            $ponudeSažetak = null;
        }

        $kom = $context['komunikacija']['poslednje'] ?? [];
        $nedeljni = $context['izvestaji']['iz_baze']['nedeljni_poslednji'] ?? null;

        return [
            'generisano' => $context['generisano'] ?? null,
            'projekat' => $context['projekat']['naziv'] ?? $project->name,
            'problemi' => $problemi,
            'rokovi' => [
                'isteklo' => $isteklo,
                'uskoro_7' => $uskoro7,
                'uskoro_30' => count($context['grupe']['uskoro_30'] ?? []),
            ],
            'dinamika' => [
                'aktivna_verzija' => $dinamika['aktivna_verzija'] ?? $context['verzija_dinamike'] ?? null,
                'broj_stavki' => $dinamika['broj_stavki'] ?? $context['broj_stavki_dinamike'] ?? 0,
                'broj_verzija' => count($dinamika['verzije']['versions'] ?? []),
            ],
            'ugovaranje' => [
                'nije_ugovoreno' => $neUgovoreno,
            ],
            'izvestaji' => [
                'ima_nedeljni' => is_array($nedeljni),
                'nedeljni_period' => is_array($nedeljni) ? ($nedeljni['week_label'] ?? null) : null,
                'mesecno_period' => is_array($mesecno) ? ($mesecno['period'] ?? null) : null,
            ],
            'komunikacija_poslednje' => count($kom),
            'ponude_na_projektu' => $ponudeSažetak,
        ];
    }

    /**
     * Tekstualni pregled za UI i chat tip briefing.
     */
    public function toText(array $brief): string
    {
        $lines = [
            '**Briefing projekta** — '.($brief['projekat'] ?? ''),
            'Generisano: '.($brief['generisano'] ?? '—'),
            '',
        ];

        if (($brief['problemi'] ?? []) !== []) {
            $lines[] = 'Problemi / kašnjenje:';
            foreach ($brief['problemi'] as $p) {
                $lines[] = '- '.$p;
            }
            $lines[] = '';
        }

        $rok = $brief['rokovi'] ?? [];
        $lines[] = 'Rokovi: isteklo '.($rok['isteklo'] ?? 0).', u 7 dana '.($rok['uskoro_7'] ?? 0).', u 30 dana '.($rok['uskoro_30'] ?? 0).'.';

        $din = $brief['dinamika'] ?? [];
        $lines[] = 'Dinamika: verzija '.($din['aktivna_verzija'] ?? '—').', '.$din['broj_stavki'].' stavki, '.$din['broj_verzija'].' verzija u projektu.';

        $ug = $brief['ugovaranje'] ?? [];
        if (($ug['nije_ugovoreno'] ?? 0) > 0) {
            $lines[] = 'Plan ugovaranja: '.$ug['nije_ugovoreno'].' stavki bez efektivnog ugovaranja.';
        }

        $izv = $brief['izvestaji'] ?? [];
        if (! empty($izv['nedeljni_period'])) {
            $lines[] = 'Poslednji nedeljni izveštaj: '.$izv['nedeljni_period'].'.';
        }
        if (! empty($izv['mesecno_period'])) {
            $lines[] = 'Mesečni pregled: '.$izv['mesecno_period'].'.';
        }

        $lines[] = 'Komunikacija (poslednje u kontekstu): '.($brief['komunikacija_poslednje'] ?? 0).' stavki.';

        if ($brief['ponude_na_projektu'] !== null) {
            $lines[] = 'Ponude na tenderu projekta: '.$brief['ponude_na_projektu'].' pristiglih.';
        }

        return trim(implode("\n", $lines));
    }

    public function answerFromContext(array $context, string $question): string
    {
        $brief = $context['brief'] ?? [];
        if ($brief === []) {
            return 'Briefing nije dostupan — osvežite podatke asistenta.';
        }

        return $this->toText($brief);
    }
}
