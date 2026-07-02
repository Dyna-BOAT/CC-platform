<?php

namespace App\Services\ProjectAssistant;

use App\Models\CommunicationPlan;
use App\Models\DinamikaIzvodjenja;
use App\Models\PlanUgovaranja;
use App\Models\Project;
use App\Models\ProjectLicnaKarta;
use App\Models\ProjectMesecnoPracenje;
use App\Models\UgovorInvestitor;
use App\Models\UgovorPodizvodjac;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class ProjectDeadlineContextBuilder
{
    public function build(Project $project): array
    {
        $cacheKey = 'project_deadline_context_'.$project->id;
        $seconds = (int) config('assistant.context_cache_seconds', 300);

        if ($seconds > 0) {
            return Cache::remember($cacheKey, $seconds, fn () => $this->buildFresh($project));
        }

        return $this->buildFresh($project);
    }

    public function buildFresh(Project $project): array
    {
        $today = Carbon::today();
        $rokovi = [];

        $ugovor = UgovorInvestitor::query()
            ->where('project_id', $project->id)
            ->with('poslovniPartner')
            ->first();

        if ($ugovor) {
            $this->addRok($rokovi, $ugovor->pocetak, 'Ugovor sa investitorom — početak', 'ugovor_investitor', $today, [
                'partner' => $ugovor->poslovniPartner?->naziv,
            ]);
            $this->addRok($rokovi, $ugovor->kraj, 'Ugovor sa investitorom — kraj (ugovorni rok)', 'ugovor_investitor', $today, [
                'partner' => $ugovor->poslovniPartner?->naziv,
            ]);
            $this->addRok($rokovi, $ugovor->primopredaja_datum, 'Primopredaja', 'ugovor_investitor', $today);
            $this->addRok($rokovi, $ugovor->pocetak_radova, 'Početak radova (ugovor)', 'ugovor_investitor', $today);
        }

        $licnaKarta = ProjectLicnaKarta::query()->where('project_id', $project->id)->first();
        $mesecno = ProjectMesecnoPracenje::query()
            ->where('project_id', $project->id)
            ->orderByDesc('year')
            ->orderByDesc('month')
            ->first();

        $verzija = $this->resolveDinamikaVersion($project);
        $radoviIzvrsioci = [];

        if ($verzija > 0) {
            $dinamikaStavke = DinamikaIzvodjenja::query()
                ->where('project_id', $project->id)
                ->where('verzija_br', $verzija)
                ->where('opis_radova', 'not like', '(privremena stavka%')
                ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'planUgovaranja.poslovniPartner'])
                ->get();

            foreach ($dinamikaStavke as $s) {
                $label = $this->dinamikaLabel($s);
                $kooperant = $s->planUgovaranja?->poslovniPartner?->naziv
                    ?? $s->planUgovaranja?->kooperant;

                $radoviIzvrsioci[] = [
                    'opis' => $label,
                    'grupa' => $s->grupaRadova?->naziv,
                    'vrsta' => $s->vrstaRadova?->naziv,
                    'pozicija' => $s->pozicijaRadova?->naziv,
                    'izvodjac_kooperant' => $kooperant,
                    'status_aktivnosti' => $s->status_aktivnosti,
                    'planirana_vrednost' => $this->formatMoney($s->planirana_vrednost_radova, null),
                    'planirani_pocetak' => $s->pocetak_ir?->format('d.m.Y'),
                    'planirani_kraj' => $s->kraj_ir?->format('d.m.Y'),
                    'realni_pocetak' => $s->realni_pocetak?->format('d.m.Y'),
                    'realni_kraj' => $s->realni_kraj?->format('d.m.Y'),
                    'izvor' => 'dinamika',
                ];

                $meta = [
                    'grupa' => $s->grupaRadova?->naziv,
                    'vrsta' => $s->vrstaRadova?->naziv,
                    'pozicija' => $s->pozicijaRadova?->naziv,
                    'kooperant' => $kooperant,
                    'status_aktivnosti' => $s->status_aktivnosti,
                    'verzija_dinamike' => $verzija,
                ];

                $this->addRok($rokovi, $s->pocetak_ir, $label.' — planirani početak IR', 'dinamika', $today, $meta);
                $this->addRok($rokovi, $s->kraj_ir, $label.' — planirani kraj IR', 'dinamika', $today, $meta);
                $this->addRok($rokovi, $s->potpisivanje_ugovora, $label.' — potpisivanje ugovora', 'dinamika', $today, $meta);
                $this->addRok($rokovi, $s->realni_pocetak, $label.' — realni početak', 'dinamika', $today, $meta);
                $this->addRok($rokovi, $s->realni_kraj, $label.' — realni kraj', 'dinamika', $today, $meta);
            }
        }

        $planUgovaranjaStavke = [];
        $planovi = PlanUgovaranja::query()
            ->where('project_id', $project->id)
            ->with(['grupaRadova', 'poslovniPartner', 'poslednjiUgovorPodizvodjac.partner'])
            ->get();

        foreach ($planovi as $plan) {
            $label = $this->planLabel($plan);
            $kooperant = $plan->poslovniPartner?->naziv ?? $plan->kooperant;
            $ugovorPod = $plan->poslednjiUgovorPodizvodjac;
            $valuta = $this->normalizeValuta(
                $ugovorPod?->valuta ?? $plan->valuta
            );

            $planUgovaranjaStavke[] = [
                'opis' => $label,
                'grupa' => $plan->grupaRadova?->naziv,
                'izvodjac_kooperant' => $kooperant,
                'status' => $plan->status,
                'vrednost_plana' => $this->formatMoney($plan->vrednost_radova, $plan->valuta),
                'vrednost_ugovora' => $ugovorPod
                    ? $this->formatMoney($ugovorPod->vrednost, $ugovorPod->valuta)
                    : null,
                'valuta' => $valuta,
                'ima_ugovor_podizvodjac' => $ugovorPod !== null,
                'pocetak_ir' => $this->formatDate($plan->pocetak_ir),
                'kraj_ir' => $this->formatDate($plan->kraj_ir),
                'izvor' => 'plan_ugovaranja',
            ];

            $meta = [
                'grupa' => $plan->grupaRadova?->naziv,
                'kooperant' => $kooperant,
                'status_plana' => $plan->status,
            ];

            $this->addRok($rokovi, $plan->pocetak_ir, $label.' — početak IR (plan ugovaranja)', 'plan_ugovaranja', $today, $meta);
            $this->addRok($rokovi, $plan->kraj_ir, $label.' — kraj IR (plan ugovaranja)', 'plan_ugovaranja', $today, $meta);
            $this->addRok($rokovi, $plan->krajnji_datum_odobrenje_podizvodjaca, $label.' — krajnji rok odobrenja podizvođača', 'plan_ugovaranja', $today, $meta);
            $this->addRok($rokovi, $plan->potpisivanje_ugovora, $label.' — potpisivanje ugovora (plan)', 'plan_ugovaranja', $today, $meta);
        }

        usort($rokovi, fn (array $a, array $b) => ($a['dana_do'] ?? PHP_INT_MAX) <=> ($b['dana_do'] ?? PHP_INT_MAX));

        $ugovoriPodizvodjaca = $this->buildUgovoriPodizvodjaca($project);
        $finansijskaRekapitulacija = $this->buildFinansijskaRekapitulacija(
            $planUgovaranjaStavke,
            $ugovoriPodizvodjaca,
            $ugovor
        );

        $tim = CommunicationPlan::query()
            ->where('project_id', $project->id)
            ->where('inactive', false)
            ->orderBy('position')
            ->orderBy('name')
            ->get(['name', 'position', 'company_name', 'email', 'contributor_role'])
            ->map(fn ($m) => [
                'ime' => $m->name,
                'uloga' => $m->position,
                'kompanija' => $m->company_name,
                'email' => $m->email,
                'contributor_role' => $m->contributor_role,
            ])
            ->values()
            ->all();

        return [
            'projekat' => [
                'id' => $project->id,
                'naziv' => $project->name,
                'status' => $project->status,
                'investitor' => $project->investitor,
                'lokacija' => collect([$project->adresa, $project->grad, $project->drzava])->filter()->implode(', '),
            ],
            'generisano' => now()->timezone(config('app.timezone'))->format('d.m.Y H:i'),
            'verzija_dinamike' => $verzija > 0 ? $verzija : null,
            'ugovor_investitor' => $ugovor ? [
                'period' => ($ugovor->pocetak?->format('d.m.Y') ?? '—').' – '.($ugovor->kraj?->format('d.m.Y') ?? '—'),
                'partner' => $ugovor->poslovniPartner?->naziv,
                'garantni_rok' => $ugovor->garantni_rok,
                'vrednost_ugovora' => $this->formatMoney($ugovor->vrednost_ugovora, $ugovor->valutaKod()),
            ] : null,
            'licna_karta_tekst' => [
                'ud_rok' => $licnaKarta?->ud_rok,
                'dinamika_i_rokovi' => $licnaKarta?->kor_dinamika_i_rokovi,
                'medjurokovi' => $licnaKarta?->kor_medjurokovi,
            ],
            'mesecno_pracenje' => $mesecno ? [
                'period' => sprintf('%02d/%d', $mesecno->month, $mesecno->year),
                'kasnjenje_dana' => $mesecno->kasnjenje_dana,
                'kriticne_pozicije' => $mesecno->kriticne_pozicije,
                'medjurokovi' => $mesecno->medjurokovi,
                'dinamika_status' => $mesecno->d_dinamika_status_kriticne,
            ] : null,
            'tim' => $tim,
            'radovi_i_izvrsioci' => $radoviIzvrsioci,
            'plan_ugovaranja' => $planUgovaranjaStavke,
            'ugovori_podizvodjaca' => $ugovoriPodizvodjaca,
            'finansijska_rekapitulacija' => $finansijskaRekapitulacija,
            'rokovi' => $rokovi,
            'grupe' => [
                'isteklo' => array_values(array_filter($rokovi, fn ($r) => ($r['status'] ?? '') === 'isteklo')),
                'uskoro_7' => array_values(array_filter($rokovi, fn ($r) => ($r['status'] ?? '') === 'uskoro_7')),
                'uskoro_30' => array_values(array_filter($rokovi, fn ($r) => ($r['status'] ?? '') === 'uskoro_30')),
            ],
        ];
    }

    private function resolveDinamikaVersion(Project $project): int
    {
        $confirmed = DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->where('status_verzije', 'confirmed')
            ->max('verzija_br');

        if ($confirmed) {
            return (int) $confirmed;
        }

        return (int) (DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->max('verzija_br') ?? 0);
    }

    /**
     * @param  list<array<string, mixed>>  $rokovi
     * @param  array<string, mixed>  $meta
     */
    private function addRok(
        array &$rokovi,
        mixed $datum,
        string $naziv,
        string $izvor,
        Carbon $today,
        array $meta = []
    ): void {
        if ($datum === null || $datum === '') {
            return;
        }

        try {
            $date = $datum instanceof Carbon ? $datum->copy()->startOfDay() : Carbon::parse($datum)->startOfDay();
        } catch (\Throwable) {
            return;
        }

        $danaDo = $today->diffInDays($date, false);
        $status = match (true) {
            $danaDo < 0 => 'isteklo',
            $danaDo <= 7 => 'uskoro_7',
            $danaDo <= 30 => 'uskoro_30',
            default => 'u_roku',
        };

        $rokovi[] = array_merge([
            'naziv' => $naziv,
            'datum' => $date->format('d.m.Y'),
            'dana_do' => $danaDo,
            'status' => $status,
            'izvor' => $izvor,
        ], $meta);
    }

    private function dinamikaLabel(DinamikaIzvodjenja $s): string
    {
        $parts = array_filter([
            $s->grupaRadova?->naziv,
            $s->vrstaRadova?->naziv,
            $s->pozicijaRadova?->naziv,
            $s->opis_radova,
        ]);

        $label = implode(' / ', $parts);

        return $label !== '' ? $label : ('Stavka dinamike #'.$s->id);
    }

    private function formatDate(mixed $datum): ?string
    {
        if ($datum === null || $datum === '') {
            return null;
        }

        try {
            return ($datum instanceof Carbon ? $datum : Carbon::parse($datum))->format('d.m.Y');
        } catch (\Throwable) {
            return null;
        }
    }

    private function planLabel(PlanUgovaranja $plan): string
    {
        $parts = array_filter([
            $plan->grupaRadova?->naziv,
            $plan->opis,
            $plan->sifra_ugovaranja,
        ]);

        $label = implode(' / ', $parts);

        return $label !== '' ? $label : ('Plan ugovaranja #'.$plan->id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildUgovoriPodizvodjaca(Project $project): array
    {
        return UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->with(['partner', 'planUgovaranja.grupaRadova'])
            ->orderByDesc('created_at')
            ->get()
            ->map(function (UgovorPodizvodjac $u) {
                $plan = $u->planUgovaranja;
                $valuta = $this->normalizeValuta($u->valuta ?? $plan?->valuta);

                return [
                    'kooperant' => $u->partner?->naziv ?? $plan?->kooperant,
                    'grupa' => $plan?->grupaRadova?->naziv,
                    'opis_plana' => $plan ? $this->planLabel($plan) : null,
                    'status_plana' => $plan?->status,
                    'vrednost' => $this->formatMoney($u->vrednost, $valuta),
                    'valuta' => $valuta,
                    'period' => ($u->pocetak?->format('d.m.Y') ?? '—').' – '.($u->kraj?->format('d.m.Y') ?? '—'),
                    'uslovi_placanja' => $u->uslovi_placanja,
                    'izvor' => 'ugovor_podizvodjac',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $planStavke
     * @param  list<array<string, mixed>>  $ugovoriPodizvodjaca
     * @return array<string, mixed>
     */
    private function buildFinansijskaRekapitulacija(
        array $planStavke,
        array $ugovoriPodizvodjaca,
        ?UgovorInvestitor $ugovorInvestitor
    ): array {
        $ukupnoPlanPoValuti = [];
        $ukupnoUgovorPoValuti = [];
        $poKooperantu = [];

        foreach ($planStavke as $stavka) {
            $this->addToValutaSum(
                $ukupnoPlanPoValuti,
                $stavka['valuta'] ?? null,
                $this->parseMoneyAmount($stavka['vrednost_plana'] ?? null)
            );

            $kooperant = trim((string) ($stavka['izvodjac_kooperant'] ?? ''));
            if ($kooperant === '') {
                $kooperant = 'Nije dodeljen kooperant';
            }

            if (! isset($poKooperantu[$kooperant])) {
                $poKooperantu[$kooperant] = [
                    'broj_stavki_plana' => 0,
                    'vrednost_plana_po_valuti' => [],
                    'vrednost_ugovora_po_valuti' => [],
                ];
            }

            $poKooperantu[$kooperant]['broj_stavki_plana']++;
            $this->addToValutaSum(
                $poKooperantu[$kooperant]['vrednost_plana_po_valuti'],
                $stavka['valuta'] ?? null,
                $this->parseMoneyAmount($stavka['vrednost_plana'] ?? null)
            );
            $this->addToValutaSum(
                $poKooperantu[$kooperant]['vrednost_ugovora_po_valuti'],
                $stavka['valuta'] ?? null,
                $this->parseMoneyAmount($stavka['vrednost_ugovora'] ?? null)
            );
        }

        foreach ($ugovoriPodizvodjaca as $ugovor) {
            $this->addToValutaSum(
                $ukupnoUgovorPoValuti,
                $ugovor['valuta'] ?? null,
                $this->parseMoneyAmount($ugovor['vrednost'] ?? null)
            );
        }

        $saKooperantom = count(array_filter(
            $planStavke,
            fn ($s) => trim((string) ($s['izvodjac_kooperant'] ?? '')) !== ''
        ));

        return [
            'broj_stavki_plana' => count($planStavke),
            'broj_stavki_sa_kooperantom' => $saKooperantom,
            'broj_ugovora_podizvodjaca' => count($ugovoriPodizvodjaca),
            'ukupno_vrednost_plana_po_valuti' => $this->formatValutaSums($ukupnoPlanPoValuti),
            'ukupno_vrednost_ugovora_podizvodjaca_po_valuti' => $this->formatValutaSums($ukupnoUgovorPoValuti),
            'ugovor_investitor_vrednost' => $ugovorInvestitor
                ? $this->formatMoney($ugovorInvestitor->vrednost_ugovora, $ugovorInvestitor->valutaKod())
                : null,
            'po_kooperantu' => collect($poKooperantu)
                ->map(function (array $row, string $ime) {
                    return [
                        'kooperant' => $ime,
                        'broj_stavki_plana' => $row['broj_stavki_plana'],
                        'vrednost_plana' => $this->formatValutaSums($row['vrednost_plana_po_valuti']),
                        'vrednost_ugovora' => $this->formatValutaSums($row['vrednost_ugovora_po_valuti']),
                    ];
                })
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  array<string, float>  $bucket
     */
    private function addToValutaSum(array &$bucket, ?string $valuta, float $amount): void
    {
        if ($amount <= 0) {
            return;
        }

        $code = $this->normalizeValuta($valuta) ?? 'NEPOZNATA';
        $bucket[$code] = ($bucket[$code] ?? 0) + $amount;
    }

    /**
     * @param  array<string, float>  $sums
     * @return array<string, string>
     */
    private function formatValutaSums(array $sums): array
    {
        $out = [];
        foreach ($sums as $valuta => $iznos) {
            $out[$valuta] = number_format($iznos, 2, ',', '.');
        }

        return $out;
    }

    private function formatMoney(mixed $amount, ?string $valuta): ?string
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        $num = is_numeric($amount) ? (float) $amount : 0.0;
        if ($num <= 0) {
            return null;
        }

        $code = $this->normalizeValuta($valuta) ?? '';

        return trim(number_format($num, 2, ',', '.').($code !== '' ? ' '.$code : ''));
    }

    private function parseMoneyAmount(?string $formatted): float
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

    private function normalizeValuta(?string $valuta): ?string
    {
        $v = strtoupper(trim((string) $valuta));
        if ($v === '') {
            return null;
        }

        if (in_array($v, ['RSD', 'EUR', 'USD', 'CHF', 'GBP'], true)) {
            return $v;
        }

        if (str_contains($v, 'DIN') || $v === 'DIN') {
            return 'RSD';
        }

        return $v;
    }
}
