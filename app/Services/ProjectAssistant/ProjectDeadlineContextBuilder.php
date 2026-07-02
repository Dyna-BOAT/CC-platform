<?php

namespace App\Services\ProjectAssistant;

use App\Models\CommunicationPlan;
use App\Models\DinamikaIzvodjenja;
use App\Models\DinamikaPlanLink;
use App\Models\PlanUgovaranja;
use App\Models\Project;
use App\Models\ProjectLicnaKarta;
use App\Models\ProjectMesecnoPracenje;
use App\Models\UgovorInvestitor;
use App\Models\UgovorPodizvodjac;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        $dinamikaStavke = collect();
        $tipsByDinamika = $this->loadTipsByDinamika((int) $project->id);
        $planIdsByDinamika = $this->loadPlanIdsByDinamika((int) $project->id);

        $planovi = PlanUgovaranja::query()
            ->where('project_id', $project->id)
            ->with([
                'grupaRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'poslovniPartner',
                'poslednjiUgovorPodizvodjac.partner',
                'odobrenaListaPonuda.poslovniPartner',
            ])
            ->get();

        $planById = $planovi->keyBy('id');
        $dinamikaByPlanId = [];

        if ($verzija > 0) {
            $dinamikaStavke = DinamikaIzvodjenja::query()
                ->where('project_id', $project->id)
                ->where('verzija_br', $verzija)
                ->where('opis_radova', 'not like', '(privremena stavka%')
                ->with([
                    'grupaRadova',
                    'vrstaRadova',
                    'pozicijaRadova',
                    'planUgovaranja.poslovniPartner',
                    'planUgovaranja.poslednjiUgovorPodizvodjac.partner',
                    'planUgovaranja.odobrenaListaPonuda.poslovniPartner',
                ])
                ->get();

            $dinamikaByPlanId = $this->groupDinamikaByPlan($dinamikaStavke, (int) $project->id, $verzija);

            foreach ($dinamikaStavke as $s) {
                $label = $this->dinamikaLabel($s);
                $plan = $s->planUgovaranja;
                if (! $plan) {
                    foreach ($planIdsByDinamika[(int) $s->id] ?? [] as $linkedPlanId) {
                        $plan = $planById->get($linkedPlanId);
                        if ($plan) {
                            break;
                        }
                    }
                }
                $kooperant = $plan ? $this->resolveKooperantZaPlan($plan) : null;
                $linkedPlanIds = array_values(array_unique(array_filter(array_merge(
                    $s->plan_ugovaranja_id ? [(int) $s->plan_ugovaranja_id] : [],
                    $planIdsByDinamika[(int) $s->id] ?? []
                ))));

                $radoviIzvrsioci[] = [
                    'sifra' => $s->sifra ?? $s->sifra_ugovaranja,
                    'opis' => $label,
                    'grupa' => $s->grupaRadova?->naziv,
                    'vrsta' => $s->vrstaRadova?->naziv,
                    'pozicija' => $s->pozicijaRadova?->naziv,
                    'izvodjac_kooperant' => $kooperant,
                    'plan_ugovaranja_id' => $plan?->id ?? $s->plan_ugovaranja_id,
                    'povezani_planovi_ids' => $linkedPlanIds,
                    'sifra_plana' => $plan?->sifra_ugovaranja,
                    'status_plana' => $plan?->status,
                    'status_ugovaranja_efektivan' => $plan ? $this->resolvePlanUgovaranjeEfektivno($plan, $dinamikaByPlanId) : null,
                    'tip_angazovanja' => $tipsByDinamika[(int) $s->id] ?? [],
                    'povezano_na_plan' => ! empty($linkedPlanIds),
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
        foreach ($planovi as $plan) {
            $label = $this->planLabel($plan);
            $kooperant = $this->resolveKooperantZaPlan($plan);
            $ugovorPod = $plan->poslednjiUgovorPodizvodjac;
            $valuta = $this->normalizeValuta(
                $ugovorPod?->valuta ?? $plan->valuta
            );
            $statusEfektivan = $this->resolvePlanUgovaranjeEfektivno($plan, $dinamikaByPlanId);
            $povezaneDinamike = $dinamikaByPlanId[$plan->id] ?? [];

            $planUgovaranjaStavke[] = [
                'sifra_ugovaranja' => $plan->sifra_ugovaranja,
                'opis' => $label,
                'grupa' => $plan->grupaRadova?->naziv,
                'vrsta' => $plan->vrstaRadova?->naziv,
                'pozicija' => $plan->pozicijaRadova?->naziv,
                'izvodjac_kooperant' => $kooperant,
                'status_plana' => $plan->status,
                'status_ugovaranja_efektivan' => $statusEfektivan,
                'vrednost_plana' => $this->formatMoney($plan->vrednost_radova, $plan->valuta),
                'vrednost_ugovora' => $ugovorPod
                    ? $this->formatMoney($ugovorPod->vrednost, $ugovorPod->valuta)
                    : null,
                'valuta' => $valuta,
                'ima_ugovor_podizvodjac' => $ugovorPod !== null,
                'ima_odobrenu_ponudu' => ! empty($plan->odobrena_lista_ponuda_id) || ! empty($plan->odobrena_document_id),
                'broj_povezanih_dinamika_stavki' => count($povezaneDinamike),
                'povezane_dinamike_stavke' => $povezaneDinamike,
                'pocetak_ir' => $this->formatDate($plan->pocetak_ir),
                'kraj_ir' => $this->formatDate($plan->kraj_ir),
                'izvor' => 'plan_podugovaranja',
            ];

            $meta = [
                'grupa' => $plan->grupaRadova?->naziv,
                'kooperant' => $kooperant,
                'status_plana' => $plan->status,
                'status_ugovaranja_efektivan' => $statusEfektivan,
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
        $rezimeUgovaranja = $this->buildRezimeUgovaranja($planUgovaranjaStavke, $radoviIzvrsioci);
        $ugovaranjePregled = ProjectUgovaranjeAnswerBuilder::buildPregled([
            'plan_podugovaranja' => $planUgovaranjaStavke,
            'ugovori_podizvodjaca' => $ugovoriPodizvodjaca,
            'finansijska_rekapitulacija' => $finansijskaRekapitulacija,
        ]);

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
            'ugovaranje_pregled' => $ugovaranjePregled,
            'rezime_ugovaranja' => $rezimeUgovaranja,
            'radovi_i_izvrsioci' => $radoviIzvrsioci,
            'plan_ugovaranja' => $planUgovaranjaStavke,
            'plan_podugovaranja' => $planUgovaranjaStavke,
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
     * @return array<int, list<string>>
     */
    private function loadTipsByDinamika(int $projectId): array
    {
        if (! Schema::hasTable('dinamika_plan_links')) {
            return [];
        }

        $tipsByDinamika = [];
        $links = DB::table('dinamika_plan_links')
            ->where('project_id', $projectId)
            ->get(['dinamika_id', 'tip_angazovanja']);

        foreach ($links as $lnk) {
            $did = (int) ($lnk->dinamika_id ?? 0);
            $tip = trim((string) ($lnk->tip_angazovanja ?? ''));
            if ($did <= 0 || $tip === '') {
                continue;
            }
            $tipsByDinamika[$did] ??= [];
            if (! in_array($tip, $tipsByDinamika[$did], true)) {
                $tipsByDinamika[$did][] = $tip;
            }
        }

        return $tipsByDinamika;
    }

    /**
     * @return array<int, list<int>>
     */
    private function loadPlanIdsByDinamika(int $projectId): array
    {
        if (! Schema::hasTable('dinamika_plan_links')) {
            return [];
        }

        $map = [];
        $links = DB::table('dinamika_plan_links')
            ->where('project_id', $projectId)
            ->get(['dinamika_id', 'plan_id']);

        foreach ($links as $lnk) {
            $did = (int) ($lnk->dinamika_id ?? 0);
            $pid = (int) ($lnk->plan_id ?? 0);
            if ($did <= 0 || $pid <= 0) {
                continue;
            }
            $map[$did] ??= [];
            if (! in_array($pid, $map[$did], true)) {
                $map[$did][] = $pid;
            }
        }

        return $map;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, DinamikaIzvodjenja>  $dinamikaStavke
     * @return array<int, list<array<string, mixed>>>
     */
    private function groupDinamikaByPlan($dinamikaStavke, int $projectId, int $verzija): array
    {
        $byPlan = [];

        foreach ($dinamikaStavke as $s) {
            if (! empty($s->plan_ugovaranja_id)) {
                $pid = (int) $s->plan_ugovaranja_id;
                $byPlan[$pid] ??= [];
                $byPlan[$pid][] = $this->dinamikaStavkaSnapshot($s);
            }
        }

        if (Schema::hasTable('dinamika_plan_links') && $verzija > 0) {
            $links = DinamikaPlanLink::query()
                ->where('project_id', $projectId)
                ->get(['dinamika_id', 'plan_id', 'tip_angazovanja']);

            $dinamikaIds = $links->pluck('dinamika_id')->unique()->filter()->map(fn ($v) => (int) $v)->all();
            $extra = DinamikaIzvodjenja::query()
                ->where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->whereIn('id', $dinamikaIds)
                ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
                ->get()
                ->keyBy('id');

            foreach ($links as $lnk) {
                $pid = (int) $lnk->plan_id;
                $did = (int) $lnk->dinamika_id;
                $stavka = $extra->get($did);
                if (! $stavka) {
                    continue;
                }
                $byPlan[$pid] ??= [];
                $snap = $this->dinamikaStavkaSnapshot($stavka, (string) ($lnk->tip_angazovanja ?? ''));
                $exists = collect($byPlan[$pid])->contains(fn ($row) => ($row['dinamika_id'] ?? null) === $did);
                if (! $exists) {
                    $byPlan[$pid][] = $snap;
                }
            }
        }

        return $byPlan;
    }

    /**
     * @return array<string, mixed>
     */
    private function dinamikaStavkaSnapshot(DinamikaIzvodjenja $s, ?string $tipAngazovanja = null): array
    {
        return [
            'dinamika_id' => $s->id,
            'sifra' => $s->sifra ?? $s->sifra_ugovaranja,
            'opis' => $this->dinamikaLabel($s),
            'grupa' => $s->grupaRadova?->naziv,
            'vrsta' => $s->vrstaRadova?->naziv,
            'pozicija' => $s->pozicijaRadova?->naziv,
            'status_aktivnosti' => $s->status_aktivnosti,
            'planirani_pocetak' => $s->pocetak_ir?->format('d.m.Y'),
            'planirani_kraj' => $s->kraj_ir?->format('d.m.Y'),
            'tip_angazovanja' => $tipAngazovanja,
        ];
    }

    private function resolveKooperantZaPlan(PlanUgovaranja $plan): ?string
    {
        $naziv = trim((string) (
            $plan->poslednjiUgovorPodizvodjac?->partner?->naziv
            ?? $plan->poslovniPartner?->naziv
            ?? $plan->kooperant
            ?? $plan->odobrenaListaPonuda?->poslovniPartner?->naziv
            ?? ''
        ));

        return $naziv !== '' ? $naziv : null;
    }

    /**
     * @param  array<int, list<array<string, mixed>>>  $dinamikaByPlanId
     */
    private function resolvePlanUgovaranjeEfektivno(PlanUgovaranja $plan, array $dinamikaByPlanId = []): string
    {
        if ($plan->poslednjiUgovorPodizvodjac) {
            return 'ima_ugovor_podizvodjaca';
        }

        if ((string) ($plan->status ?? '') === 'ugovoreno') {
            return 'ugovoreno';
        }

        if ((string) ($plan->status ?? '') === 'u toku ugovaranja') {
            return 'u_toku_ugovaranja';
        }

        if (! empty($plan->odobrena_lista_ponuda_id) || ! empty($plan->odobrena_document_id)) {
            return 'u_toku_ugovaranja';
        }

        if ($this->resolveKooperantZaPlan($plan)) {
            return 'dodeljen_kooperant';
        }

        if (! empty($dinamikaByPlanId[$plan->id] ?? [])) {
            return 'povezano_sa_dinamikom';
        }

        return 'nije_ugovoreno';
    }

    /**
     * @param  list<array<string, mixed>>  $planStavke
     * @param  list<array<string, mixed>>  $radovi
     * @return array<string, mixed>
     */
    private function buildRezimeUgovaranja(array $planStavke, array $radovi): array
    {
        $countByStatus = [];
        foreach ($planStavke as $stavka) {
            $st = (string) ($stavka['status_ugovaranja_efektivan'] ?? 'nepoznato');
            $countByStatus[$st] = ($countByStatus[$st] ?? 0) + 1;
        }

        $ugovorenoStavke = array_values(array_filter(
            $planStavke,
            fn ($s) => in_array($s['status_ugovaranja_efektivan'] ?? '', [
                'ima_ugovor_podizvodjaca',
                'ugovoreno',
                'u_toku_ugovaranja',
                'dodeljen_kooperant',
                'povezano_sa_dinamikom',
            ], true)
                || trim((string) ($s['izvodjac_kooperant'] ?? '')) !== ''
        ));

        return [
            'broj_stavki_plana' => count($planStavke),
            'broj_stavki_dinamike' => count($radovi),
            'po_statusu_efektivnom' => $countByStatus,
            'stavke_sa_kooperantom_ili_ugovorom' => array_map(fn ($s) => [
                'sifra' => $s['sifra_ugovaranja'] ?? null,
                'opis' => $s['opis'] ?? null,
                'kooperant' => $s['izvodjac_kooperant'] ?? null,
                'status_efektivan' => $s['status_ugovaranja_efektivan'] ?? null,
                'status_plana_u_bazi' => $s['status_plana'] ?? null,
                'broj_dinamika_stavki' => $s['broj_povezanih_dinamika_stavki'] ?? 0,
            ], $ugovorenoStavke),
            'napomena' => 'Polje status_plana "nije_ugovoreno" ne znači da nema izvođača — proveri status_ugovaranja_efektivan, izvodjac_kooperant, povezane_dinamike_stavke i ugovor_podizvodjaca (isto kao na Gantt dijagramu i planu podugovaranja).',
        ];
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
