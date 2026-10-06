<?php

namespace App\Services\Dinamika;

use App\Models\CommunicationPlan;
use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use App\Models\UgovorInvestitor;
use App\Models\User;
use App\Notifications\DinamikaRealizacijaKasnjenjeNotification;
use App\Support\DinamikaCascadeShiftNotice;
use App\Support\DinamikaRealizacijaSlip;
use App\Support\NotificationSubscriptions;
use App\Support\PodizvodjacKontaktDirectoryAccess;
use App\Support\TechnicalDirectorRoles;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Spatie\Permission\Models\Role;

class DinamikaRealizacijaKasnjenjeNotifier
{
    /**
     * @param  array<string, mixed>  $delayImpact
     */
    public function notifyStavka(DinamikaIzvodjenja $stavka, ?string $cascadePlanEnd = null, array $delayImpact = []): int
    {
        $project = $stavka->project ?: Project::find($stavka->project_id);
        if (! $project) {
            return 0;
        }

        $sent = $this->notifyProject($project, $cascadePlanEnd);
        if ($sent > 0) {
            return $sent;
        }

        return $this->notifyCascade($stavka, $project, $delayImpact);
    }

    public function notifyAllProjects(): int
    {
        $sent = 0;
        $projectIds = UgovorInvestitor::query()
            ->whereNotNull('kraj')
            ->whereNotNull('project_id')
            ->pluck('project_id')
            ->unique();

        foreach ($projectIds as $projectId) {
            $project = Project::find($projectId);
            if (! $project) {
                continue;
            }
            $sent += $this->notifyProject($project);
        }

        return $sent;
    }

    public function notifyProject(Project $project, ?string $cascadePlanEnd = null): int
    {
        $contractEnd = $this->ugovoreniRokZavrsetka($project);
        if ($contractEnd === null) {
            return 0;
        }

        $ver = (int) (DinamikaIzvodjenja::query()->where('project_id', $project->id)->max('verzija_br') ?? 0);
        $realEnd = null;
        $planEnd = null;
        $anchorId = null;
        if ($ver > 0) {
            $q = DinamikaIzvodjenja::query()
                ->where('project_id', $project->id)
                ->where('verzija_br', $ver);
            $realEnd = (clone $q)->whereNotNull('realni_kraj')->max('realni_kraj');
            $planEnd = (clone $q)->whereNotNull('kraj_ir')->max('kraj_ir');
            $anchor = (clone $q)
                ->whereNotNull('realni_kraj')
                ->orderByDesc('realni_kraj')
                ->orderByDesc('id')
                ->first(['id']);
            if (! $anchor) {
                $anchor = (clone $q)
                    ->whereNotNull('kraj_ir')
                    ->orderByDesc('kraj_ir')
                    ->orderByDesc('id')
                    ->first(['id']);
            }
            $anchorId = $anchor?->id;
        }
        if ($cascadePlanEnd) {
            try {
                $cascade = Carbon::parse($cascadePlanEnd)->startOfDay();
                $plan = $planEnd ? Carbon::parse($planEnd)->startOfDay() : null;
                if ($plan === null || $cascade->gt($plan)) {
                    $planEnd = $cascade->toDateString();
                }
            } catch (\Throwable) {
            }
        }

        $slip = DinamikaRealizacijaSlip::evaluateContractEnd($contractEnd, $realEnd, $planEnd);
        if ($slip === null) {
            return 0;
        }

        $fp = DinamikaRealizacijaSlip::fingerprint((int) $project->id, $slip);

        $izmene = [[
            'dinamika_id' => $anchorId,
            'sifra' => null,
            'opis' => $project->name,
            'izmena' => $this->slipLine($slip),
        ]];

        return $this->deliver($project, $izmene, [$fp], $ver > 0 ? $ver : null, 'contract_slip');
    }

    /**
     * Kad ugovoreni rok nije pomeren: obavesti šta je pomereno i koje zavisne stavke.
     *
     * @param  array<string, mixed>  $delayImpact
     */
    public function notifyCascade(DinamikaIzvodjenja $stavka, Project $project, array $delayImpact): int
    {
        if (! DinamikaCascadeShiftNotice::shouldNotify($delayImpact)) {
            return 0;
        }

        $izmene = DinamikaCascadeShiftNotice::withGanttUrls(DinamikaCascadeShiftNotice::izmene([
            'id' => $stavka->id,
            'sifra' => $stavka->sifra,
            'opis' => $stavka->opis_radova,
            'plan_ugovaranja_id' => $stavka->plan_ugovaranja_id,
            'realni_pocetak' => $stavka->realni_pocetak,
            'realni_kraj' => $stavka->realni_kraj,
        ], $delayImpact), (int) $project->id);
        if ($izmene === []) {
            return 0;
        }

        $fp = DinamikaCascadeShiftNotice::fingerprint((int) $project->id, (int) $stavka->id, $delayImpact);

        $ver = (int) ($stavka->verzija_br ?? 0);

        return $this->deliver($project, $izmene, [$fp], $ver > 0 ? $ver : null, 'cascade');
    }

    /**
     * @param  list<array{opis?:string,sifra?:string,izmena:string,dinamika_id?:int|null}>  $izmene
     * @param  list<string>  $fingerprints
     * @param  'contract_slip'|'cascade'  $kind
     */
    private function deliver(Project $project, array $izmene, array $fingerprints, ?int $ver, string $kind): int
    {
        $recipients = $kind === 'cascade'
            ? $this->cascadeRecipients((int) $project->id)
            : $this->recipients((int) $project->id);
        if ($recipients->isEmpty()) {
            Log::warning('Dinamika pomeranje: nema primalaca', [
                'project_id' => $project->id,
                'kind' => $kind,
            ]);

            return 0;
        }

        $sent = 0;
        foreach ($recipients as $user) {
            if ($this->userAlreadyReceived((int) $user->id, (int) $project->id, $fingerprints)) {
                continue;
            }
            try {
                $user->notify(new DinamikaRealizacijaKasnjenjeNotification(
                    $project,
                    $izmene,
                    $fingerprints,
                    $ver,
                    $kind
                ));
                $sent++;
            } catch (\Throwable $e) {
                Log::warning('Dinamika pomeranje: slanje nije uspelo', [
                    'project_id' => $project->id,
                    'user_id' => $user->id,
                    'kind' => $kind,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $sent;
    }

    /**
     * Koordinator projekta sa matrice tog projekta, plus Direktor, Izvršni direktor i Tehnički direktor.
     *
     * @return Collection<int, User>
     */
    public function recipients(int $projectId): Collection
    {
        $users = collect();

        $koordinatori = CommunicationPlan::query()
            ->where('project_id', $projectId)
            ->where(function ($q) {
                $q->whereNull('inactive')->orWhere('inactive', 0)->orWhere('inactive', false);
            })
            ->where(function ($q) {
                $q->where('position', 'like', '%Koordinator projekta%')
                    ->orWhere('contributor_role', 'like', '%Koordinator projekta%')
                    ->orWhereHas('user', function ($user) {
                        $user->whereHas('roles', function ($role) {
                            $role->where('name', 'Koordinator projekta');
                        });
                    });
            })
            ->whereHas('user')
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter();
        $users = $users->concat($koordinatori);

        $directorRoleNames = Role::query()
            ->whereIn('name', $this->directorRoleNames())
            ->pluck('name')
            ->all();
        if ($directorRoleNames !== []) {
            $users = $users->concat(User::role($directorRoleNames)->get());
        }

        $users = $users->unique('id')->filter()->values();

        return NotificationSubscriptions::filterUsers(
            $users,
            DinamikaRealizacijaKasnjenjeNotification::class
        );
    }

    /**
     * Pomerene stavke: koordinator tog projekta, Plan i analiza i rukovodioci radova na projektu.
     *
     * @return Collection<int, User>
     */
    public function cascadeRecipients(int $projectId): Collection
    {
        $planRoles = ['Plan i analiza', 'Plan i anlaiza'];
        $siteRoles = PodizvodjacKontaktDirectoryAccess::AG_SITE_LEAD_ROLES;
        $matrixRoles = array_values(array_unique(array_merge(
            ['Koordinator projekta'],
            $planRoles,
            $siteRoles
        )));

        $fromMatrix = CommunicationPlan::query()
            ->where('project_id', $projectId)
            ->where(function ($q) {
                $q->whereNull('inactive')->orWhere('inactive', 0)->orWhere('inactive', false);
            })
            ->where(function ($q) use ($matrixRoles) {
                $q->where('position', 'like', '%Koordinator projekta%')
                    ->orWhere('contributor_role', 'like', '%Koordinator projekta%')
                    ->orWhere('position', 'like', '%Plan i analiza%')
                    ->orWhere('contributor_role', 'like', '%Plan i analiza%')
                    ->orWhere('position', 'like', '%Rukovodilac radova%')
                    ->orWhere('contributor_role', 'like', '%Rukovodilac radova%')
                    ->orWhereHas('user', function ($user) use ($matrixRoles) {
                        $user->whereHas('roles', function ($role) use ($matrixRoles) {
                            $role->whereIn('name', $matrixRoles);
                        });
                    });
            })
            ->whereHas('user')
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter();

        $users = $fromMatrix;
        $existingPlanRoles = Role::query()->whereIn('name', $planRoles)->pluck('name')->all();
        if ($existingPlanRoles !== []) {
            $users = $users->concat(User::role($existingPlanRoles)->get());
        }

        return NotificationSubscriptions::filterUsers(
            $users->unique('id')->filter()->values(),
            DinamikaRealizacijaKasnjenjeNotification::class
        );
    }

    /**
     * @return list<string>
     */
    private function directorRoleNames(): array
    {
        return [
            'Direktor',
            'direktor',
            'Izvršni direktor',
            'Izvrsni direktor',
            'izvrsni direktor',
            'izvrsni',
            ...TechnicalDirectorRoles::NAMES,
        ];
    }

    private function ugovoreniRokZavrsetka(Project $project): ?Carbon
    {
        $ugovor = $project->ugovorInvestitora()
            ->with('anexi')
            ->orderByDesc('id')
            ->first();
        if (! $ugovor || empty($ugovor->kraj)) {
            return null;
        }
        $kraj = Carbon::parse($ugovor->kraj)->startOfDay();
        foreach ($ugovor->anexi as $anex) {
            if (empty($anex->kraj)) {
                continue;
            }
            $anexKraj = Carbon::parse($anex->kraj)->startOfDay();
            if ($anexKraj->gt($kraj)) {
                $kraj = $anexKraj;
            }
        }

        return $kraj;
    }

    /**
     * @param  list<string>  $fingerprints
     */
    private function userAlreadyReceived(int $userId, int $projectId, array $fingerprints): bool
    {
        foreach ($fingerprints as $fingerprint) {
            if ($fingerprint === '') {
                continue;
            }
            $needle = '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $fingerprint).'"';
            $already = DB::table('notifications')
                ->where('type', DinamikaRealizacijaKasnjenjeNotification::class)
                ->where('notifiable_type', User::class)
                ->where('notifiable_id', $userId)
                ->where('data', 'like', '%"project_id":'.$projectId.'%')
                ->where('data', 'like', '%'.$needle.'%')
                ->exists();
            if ($already) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{field:string,label:string,days:int,plan:string,real:?string,kind:string}  $slip
     */
    private function slipLine(array $slip): string
    {
        $ugovoreni = $this->fmtDate($slip['plan']);
        if ($slip['kind'] === 'nije_uneto') {
            return 'Ugovoreni rok završetka radova '.$ugovoreni.' — radovi nisu završeni ('.$slip['days'].' dana kašnjenja)';
        }
        $real = $this->fmtDate($slip['real']);

        return 'Ugovoreni rok završetka radova '.$ugovoreni.', realizacija / planirani završetak '.$real.' (kasni '.$slip['days'].' dana)';
    }

    private function fmtDate(?string $ymd): string
    {
        if ($ymd === null || $ymd === '') {
            return '—';
        }
        try {
            return Carbon::parse($ymd)->format('d.m.Y');
        } catch (\Throwable $e) {
            return $ymd;
        }
    }
}
