<?php

namespace App\Services\ProjectAssistant;

use App\Models\CommunicationPlan;
use App\Models\DinamikaIzvodjenja;
use App\Models\PlanUgovaranja;
use App\Models\Project;
use App\Models\ProjectLicnaKarta;
use App\Models\ProjectMesecnoPracenje;
use App\Models\UgovorInvestitor;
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
            ->with(['grupaRadova', 'poslovniPartner'])
            ->get();

        foreach ($planovi as $plan) {
            $label = $this->planLabel($plan);
            $kooperant = $plan->poslovniPartner?->naziv ?? $plan->kooperant;

            $planUgovaranjaStavke[] = [
                'opis' => $label,
                'grupa' => $plan->grupaRadova?->naziv,
                'izvodjac_kooperant' => $kooperant,
                'status' => $plan->status,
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
}
