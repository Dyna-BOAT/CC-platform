<?php

namespace App\Services\ProjectAssistant;

use App\Models\CommunicationPlan;
use App\Models\DinamikaIzvodjenja;
use App\Models\DinamikaStavkaChange;
use App\Models\PlanUgovaranja;
use App\Models\Project;
use App\Models\ProjectLicnaKarta;
use App\Models\ProjectMesecnoPracenje;
use App\Models\UgovorInvestitor;
use App\Models\UgovorPodizvodjac;
use App\Services\Dinamika\DinamikaStavkaChangeLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class ProjectDeadlineContextBuilder
{
    public function __construct(
        private readonly ProjectAssistantKomunikacijaLoader $komunikacijaLoader,
        private readonly ProjectAssistantIzvestajiLoader $izvestajiLoader,
    ) {}

    public function build(Project $project): array
    {
        $cacheKey = 'project_deadline_context_'.$project->id;
        $seconds = (int) config('assistant.context_cache_seconds', 3600);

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
            $this->addRok($rokovi, $ugovor->kraj, 'Ugovor sa investitorom — kraj', 'ugovor_investitor', $today, [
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
        $dinamikaByPlanId = [];

        $planovi = PlanUgovaranja::query()
            ->where('project_id', $project->id)
            ->with([
                'grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'poslovniPartner',
                'poslednjiUgovorPodizvodjac.partner', 'odobrenaListaPonuda.poslovniPartner',
            ])
            ->get();

        $planById = $planovi->keyBy('id');

        if ($verzija > 0) {
            $dinamikaStavke = DinamikaIzvodjenja::query()
                ->where('project_id', $project->id)
                ->where('verzija_br', $verzija)
                ->where('opis_radova', 'not like', '(privremena stavka%')
                ->with([
                    'grupaRadova', 'vrstaRadova', 'pozicijaRadova',
                    'planUgovaranja.poslovniPartner', 'planUgovaranja.poslednjiUgovorPodizvodjac.partner',
                ])
                ->get();

            foreach ($dinamikaStavke as $s) {
                $label = $this->dinamikaLabel($s);
                $plan = $s->planUgovaranja;
                $kooperant = $plan ? $this->resolveKooperantZaPlan($plan) : null;

                if ($plan) {
                    $dinamikaByPlanId[$plan->id] ??= [];
                    $dinamikaByPlanId[$plan->id][] = [
                        'sifra' => $s->sifra ?? $s->sifra_ugovaranja,
                        'opis' => $label,
                    ];
                }

                $radoviIzvrsioci[] = [
                    'sifra' => $s->sifra ?? $s->sifra_ugovaranja,
                    'opis' => $label,
                    'grupa' => $s->grupaRadova?->naziv,
                    'vrsta' => $s->vrstaRadova?->naziv,
                    'pozicija' => $s->pozicijaRadova?->naziv,
                    'izvodjac_kooperant' => $kooperant,
                    'plan_ugovaranja_id' => $plan?->id ?? $s->plan_ugovaranja_id,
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
                    'kooperant' => $kooperant,
                    'status_aktivnosti' => $s->status_aktivnosti,
                ];
                $this->addRok($rokovi, $s->pocetak_ir, $label.' — planirani početak IR', 'dinamika', $today, $meta);
                $this->addRok($rokovi, $s->kraj_ir, $label.' — planirani kraj IR', 'dinamika', $today, $meta);
                $this->addRok($rokovi, $s->realni_kraj, $label.' — realni kraj', 'dinamika', $today, $meta);
            }
        }

        $planUgovaranjaStavke = [];
        foreach ($planovi as $plan) {
            $label = $this->planLabel($plan);
            $kooperant = $this->resolveKooperantZaPlan($plan);
            $ugovorPod = $plan->poslednjiUgovorPodizvodjac;
            $statusEfektivan = $this->resolvePlanUgovaranjeEfektivno($plan, $dinamikaByPlanId);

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
                'vrednost_ugovora' => $ugovorPod ? $this->formatMoney($ugovorPod->vrednost, $ugovorPod->valuta) : null,
                'valuta' => $ugovorPod?->valuta ?? $plan->valuta,
                'ima_ugovor_podizvodjac' => $ugovorPod !== null,
                'broj_povezanih_dinamika_stavki' => count($dinamikaByPlanId[$plan->id] ?? []),
                'povezane_dinamike_stavke' => $dinamikaByPlanId[$plan->id] ?? [],
            ];

            $meta = ['grupa' => $plan->grupaRadova?->naziv, 'kooperant' => $kooperant];
            $this->addRok($rokovi, $plan->pocetak_ir, $label.' — početak IR (plan)', 'plan_ugovaranja', $today, $meta);
            $this->addRok($rokovi, $plan->kraj_ir, $label.' — kraj IR (plan)', 'plan_ugovaranja', $today, $meta);
            $this->addRok($rokovi, $plan->krajnji_datum_odobrenje_podizvodjaca, $label.' — rok odobrenja podizvođača', 'plan_ugovaranja', $today, $meta);
        }

        usort($rokovi, fn (array $a, array $b) => ($a['dana_do'] ?? PHP_INT_MAX) <=> ($b['dana_do'] ?? PHP_INT_MAX));

        $ugovoriPodizvodjaca = $this->buildUgovoriPodizvodjaca($project, $planById);
        $finansijskaRekapitulacija = $this->buildFinansijskaRekapitulacija($planUgovaranjaStavke, $ugovoriPodizvodjaca, $ugovor);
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

        $komunikacija = $this->komunikacijaLoader->load($project);
        $izvestaji = $this->izvestajiLoader->load($project, $verzija);
        $dinamikaPregled = [
            'verzije' => DinamikaIzvodjenja::planNabavkaGenerateContext($project->id),
            'aktivna_verzija' => $verzija > 0 ? $verzija : null,
            'broj_stavki' => count($radoviIzvrsioci),
        ];

        $context = [
            'projekat' => [
                'id' => $project->id,
                'naziv' => $project->name,
                'status' => $project->status,
                'investitor' => $project->investitor,
            ],
            'generisano' => now()->timezone(config('app.timezone'))->format('d.m.Y H:i'),
            'verzija_dinamike' => $verzija > 0 ? $verzija : null,
            'ima_dinamiku' => $verzija > 0,
            'broj_stavki_dinamike' => count($radoviIzvrsioci),
            'ugovor_investitor' => $ugovor ? [
                'period' => ($ugovor->pocetak?->format('d.m.Y') ?? '—').' – '.($ugovor->kraj?->format('d.m.Y') ?? '—'),
                'partner' => $ugovor->poslovniPartner?->naziv,
                'vrednost_ugovora' => $this->formatMoney($ugovor->vrednost_ugovora, method_exists($ugovor, 'valutaKod') ? $ugovor->valutaKod() : $ugovor->valuta),
            ] : null,
            'licna_karta_tekst' => [
                'ud_rok' => $licnaKarta?->ud_rok,
                'dinamika_i_rokovi' => $licnaKarta?->kor_dinamika_i_rokovi,
            ],
            'mesecno_pracenje' => $mesecno ? ProjectMesecnoPracenjeSnapshot::fromModel($mesecno) : null,
            'tim' => $tim,
            'komunikacija' => $komunikacija,
            'izvestaji' => $izvestaji,
            'ugovaranje_pregled' => $ugovaranjePregled,
            'radovi_i_izvrsioci' => $radoviIzvrsioci,
            'dinamika_pregled' => $dinamikaPregled,
            'dinamika_promene_poslednje' => $this->loadDinamikaPromene($project->id),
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
            'drive_index_ready' => false,
        ];

        $context['brief'] = app(ProjectBriefBuilder::class)->build($context, $project);

        return $context;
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
     */
    private function addRok(array &$rokovi, mixed $datum, string $naziv, string $izvor, Carbon $today, array $meta = []): void
    {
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

    private function planLabel(PlanUgovaranja $plan): string
    {
        $parts = array_filter([$plan->grupaRadova?->naziv, $plan->opis, $plan->sifra_ugovaranja]);
        $label = implode(' / ', $parts);

        return $label !== '' ? $label : ('Plan ugovaranja #'.$plan->id);
    }

    private function resolveKooperantZaPlan(PlanUgovaranja $plan): ?string
    {
        $fromPartner = $plan->poslovniPartner?->naziv;
        if ($fromPartner) {
            return $fromPartner;
        }

        $fromUgovor = $plan->poslednjiUgovorPodizvodjac?->partner?->naziv;
        if ($fromUgovor) {
            return $fromUgovor;
        }

        $kooperant = trim((string) ($plan->kooperant ?? ''));

        return $kooperant !== '' ? $kooperant : null;
    }

    /**
     * @param  array<int, list<array<string, mixed>>>  $dinamikaByPlanId
     */
    private function resolvePlanUgovaranjeEfektivno(PlanUgovaranja $plan, array $dinamikaByPlanId): string
    {
        if ($plan->poslednjiUgovorPodizvodjac) {
            return 'ima_ugovor_podizvodjaca';
        }

        if (trim((string) ($this->resolveKooperantZaPlan($plan) ?? '')) !== '') {
            return 'dodeljen_kooperant';
        }

        if (! empty($dinamikaByPlanId[$plan->id] ?? [])) {
            return 'povezano_sa_dinamikom';
        }

        $status = mb_strtolower(trim((string) ($plan->status ?? '')));
        if (str_contains($status, 'ugovor') || str_contains($status, 'potpisan')) {
            return 'ugovoreno';
        }

        return 'nije_ugovoreno';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildUgovoriPodizvodjaca(Project $project, $planById): array
    {
        $planIds = PlanUgovaranja::query()->where('project_id', $project->id)->pluck('id');
        if ($planIds->isEmpty()) {
            return [];
        }

        return UgovorPodizvodjac::query()
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->with(['partner', 'planUgovaranja.grupaRadova'])
            ->get()
            ->map(function (UgovorPodizvodjac $u) use ($planById) {
                $plan = $planById->get($u->plan_ugovaranja_id);

                return [
                    'kooperant' => $u->partner?->naziv,
                    'opis_plana' => $plan ? $this->planLabel($plan) : null,
                    'vrednost' => $this->formatMoney($u->vrednost, $u->valuta),
                    'period' => ($u->pocetak?->format('d.m.Y') ?? '—').' – '.($u->kraj?->format('d.m.Y') ?? '—'),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFinansijskaRekapitulacija(array $planStavke, array $ugovori, ?UgovorInvestitor $ugovorInvestitor): array
    {
        $poValuti = [];

        foreach ($ugovori as $u) {
            $valuta = (string) ($u['vrednost'] ?? '');
            if (preg_match('/\s([A-Z]{3})$/', $valuta, $m)) {
                $poValuti[$m[1]] = ($poValuti[$m[1]] ?? 0) + (float) preg_replace('/[^\d.,]/', '', $valuta);
            }
        }

        return [
            'ukupno_vrednost_ugovora_podizvodjaca_po_valuti' => $poValuti,
            'broj_ugovora_podizvodjaca' => count($ugovori),
            'broj_stavki_plana' => count($planStavke),
            'vrednost_ugovora_investitora' => $ugovorInvestitor
                ? $this->formatMoney($ugovorInvestitor->vrednost_ugovora, $ugovorInvestitor->valuta)
                : null,
        ];
    }

    private function formatMoney(mixed $amount, ?string $valuta): ?string
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        $num = is_numeric($amount) ? (float) $amount : 0;

        return number_format($num, 2, ',', '.').($valuta ? ' '.$valuta : '');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function loadDinamikaPromene(int $projectId): array
    {
        if (! Schema::hasTable('dinamika_stavka_changes')) {
            return [];
        }

        $logger = app(DinamikaStavkaChangeLogger::class);

        return DinamikaStavkaChange::query()
            ->where('project_id', $projectId)
            ->with(['user', 'dinamika.grupaRadova', 'dinamika.vrstaRadova', 'dinamika.pozicijaRadova'])
            ->orderByDesc('created_at')
            ->limit(30)
            ->get()
            ->map(function (DinamikaStavkaChange $row) use ($logger) {
                $stavka = $row->dinamika;
                $labelParts = array_filter([
                    $stavka?->grupaRadova?->naziv,
                    $stavka?->vrstaRadova?->naziv,
                    $stavka?->pozicijaRadova?->naziv,
                    $stavka?->opis_radova,
                    $row->snapshot['label'] ?? null,
                ]);
                $stavkaLabel = $labelParts !== []
                    ? implode(' / ', $labelParts)
                    : ('Stavka #'.($row->dinamika_izvodjenja_id ?? '?'));

                return [
                    'id' => $row->id,
                    'verzija_br' => $row->verzija_br,
                    'action' => $row->action,
                    'action_label' => $row->actionLabel(),
                    'user' => $row->user?->name,
                    'created_at' => $row->created_at?->format('d.m.Y H:i'),
                    'stavka_label' => $stavkaLabel,
                    'changes_summary' => $logger->formatChangesForDisplay($row->changes ?? []),
                ];
            })
            ->values()
            ->all();
    }
}
