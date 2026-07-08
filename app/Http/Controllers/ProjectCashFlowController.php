<?php

namespace App\Http\Controllers;

use App\Models\CashFlow;
use App\Models\CashFlowItem;
use App\Models\Project;
use App\Services\Finance\ManualCashFlowItemProvider;
use App\Services\Finance\ProjectCashFlowPivotBuilder;
use App\Support\CommunicationMatrixAccess;
use App\Support\TechnicalDirectorRoles;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProjectCashFlowController extends Controller
{
    /** @var list<string> */
    private const CASH_FLOW_MATRIX_ROLES = [
        'Koordinator projekta',
        'Project Manager',
        'PM',
        'Menadžer projekta',
        'Menadzer projekta',
    ];

    public function __construct(
        private readonly ProjectCashFlowPivotBuilder $pivotBuilder,
        private readonly ManualCashFlowItemProvider $manualProvider,
    ) {
    }

    public function show(Request $request, Project $project): View
    {
        $this->authorizeCashFlow($project, $request->user());

        $periodDate = $this->resolvePeriodDate($request->query('period_date'));
        $cashFlow = CashFlow::query()->firstOrCreate(
            [
                'project_id' => $project->id,
                'period_date' => $periodDate->toDateString(),
            ],
            [
                'created_by' => $request->user()?->id,
            ]
        );

        $entries = CashFlow::query()
            ->where('project_id', $project->id)
            ->orderByDesc('period_date')
            ->get();

        $items = $this->manualProvider->itemsFor($cashFlow);
        $pivot = $this->pivotBuilder->build($cashFlow, $items);

        return view('projects.cash-flow', [
            'project' => $project,
            'cashFlow' => $cashFlow,
            'entries' => $entries,
            'items' => $items,
            'pivot' => $pivot,
            'periodDate' => $periodDate,
            'typeOptions' => CashFlowItem::TYPES,
            'statusOptions' => CashFlowItem::STATUSES,
        ]);
    }

    public function storeItem(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeCashFlow($project, $request->user());
        $cashFlow = $this->cashFlowForProject($project, (int) $request->input('cash_flow_id'));

        $data = $this->validateItem($request);
        $cashFlow->items()->create($data);

        return redirect()
            ->route('projects.cash-flow', ['project' => $project, 'period_date' => $cashFlow->period_date?->toDateString()])
            ->with('success', 'Cash flow stavka je dodata.');
    }

    public function updateItem(Request $request, Project $project, CashFlowItem $item): RedirectResponse
    {
        $this->authorizeCashFlow($project, $request->user());
        $this->ensureItemBelongsToProject($project, $item);

        $data = $this->validateItem($request);
        $item->update($data);

        return redirect()
            ->route('projects.cash-flow', ['project' => $project, 'period_date' => optional($item->cashFlow->period_date)->toDateString()])
            ->with('success', 'Cash flow stavka je ažurirana.');
    }

    public function destroyItem(Request $request, Project $project, CashFlowItem $item): RedirectResponse
    {
        $this->authorizeCashFlow($project, $request->user());
        $this->ensureItemBelongsToProject($project, $item);

        $periodDate = optional($item->cashFlow->period_date)->toDateString();
        $item->delete();

        return redirect()
            ->route('projects.cash-flow', ['project' => $project, 'period_date' => $periodDate])
            ->with('success', 'Cash flow stavka je obrisana.');
    }

    public function refreshPeriod(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeCashFlow($project, $request->user());

        $validated = $request->validate([
            'period_date' => ['required', 'date'],
        ]);

        $periodDate = $this->resolvePeriodDate($validated['period_date']);

        CashFlow::query()->firstOrCreate(
            [
                'project_id' => $project->id,
                'period_date' => $periodDate->toDateString(),
            ],
            [
                'created_by' => $request->user()?->id,
            ]
        );

        return redirect()->route('projects.cash-flow', [
            'project' => $project,
            'period_date' => $periodDate->toDateString(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateItem(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', 'in:' . implode(',', CashFlowItem::TYPES)],
            'konto' => ['required', 'string', 'max:20'],
            'description' => ['required', 'string', 'max:2000'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'due_date' => ['nullable', 'date'],
            'planned_week' => ['nullable', 'integer', 'min:-1', 'max:12'],
            'status' => ['required', 'in:' . implode(',', CashFlowItem::STATUSES)],
        ]);

        $allowedKonta = CashFlowItem::kontaForType((string) $data['type']);
        if (! in_array((string) $data['konto'], $allowedKonta, true)) {
            throw ValidationException::withMessages([
                'konto' => 'Izabrano konto nije dozvoljeno za ovaj tip stavke.',
            ]);
        }

        return [
            ...$data,
            'source_type' => 'manual',
            'source_id' => null,
        ];
    }

    private function cashFlowForProject(Project $project, int $cashFlowId): CashFlow
    {
        return CashFlow::query()
            ->where('project_id', $project->id)
            ->findOrFail($cashFlowId);
    }

    private function ensureItemBelongsToProject(Project $project, CashFlowItem $item): void
    {
        $item->loadMissing('cashFlow');
        abort_unless((int) optional($item->cashFlow)->project_id === (int) $project->id, 404);
    }

    private function resolvePeriodDate(?string $periodDate): Carbon
    {
        if (is_string($periodDate) && trim($periodDate) !== '') {
            return Carbon::parse($periodDate)->startOfWeek(Carbon::MONDAY);
        }

        return now()->startOfWeek(Carbon::MONDAY);
    }

    private function authorizeCashFlow(Project $project, $user): void
    {
        abort_unless($this->canAccessCashFlow($project, $user), 403, 'Nemate pristup cash flow pregledu za ovaj projekat.');
    }

    private function canAccessCashFlow(Project $project, $user): bool
    {
        if (! $user) {
            return false;
        }

        if (! $this->canAccessProject($project, $user)) {
            return false;
        }

        $financeRoles = (array) config('finance_sensitive_roles.roles', []);
        $allowedRoles = array_values(array_unique(array_merge($financeRoles, self::CASH_FLOW_MATRIX_ROLES)));

        return method_exists($user, 'hasAnyRole') && $user->hasAnyRole($allowedRoles);
    }

    private function canAccessProject(Project $project, $user): bool
    {
        if (! $user) {
            return false;
        }
        if (TechnicalDirectorRoles::seesAllTendersAndProjects($user)) {
            return true;
        }

        $rolesWithFullAccess = array_values(array_unique(array_merge([
            'admin', 'superadmin',
            'izvrsni direktor', 'tehnicki direktor', 'direktor',
            'Direktor', 'Izvršni direktor', 'Izvrsni direktor',
            'Istraživanje i razvoj', 'Istrazivanje i razvoj',
            'Rukovodilac projektnog biroa',
            'Rukovodilac službe nabavke',
            'Rukovodilac sluzbe nabavke',
            'Referent službe nabavke',
            'Referent sluzbe nabavke',
        ], TechnicalDirectorRoles::NAMES)));
        if ($user->hasAnyRole($rolesWithFullAccess)) {
            return true;
        }

        if (CommunicationMatrixAccess::canAccessProjectMatrix($user, $project)) {
            return true;
        }

        return $project->communicationPlan()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('email', $user->email);
            })
            ->exists();
    }
}
