<?php

namespace App\Http\Controllers;

use App\Models\CommunicationPlan;
use App\Services\CompanyBrandService;
use App\Models\Project;
use App\Models\Tender;
use App\Models\User;
use App\Services\Tender\TenderTeamNotifier;
use App\Support\CommunicationMatrixAccess;
use App\Support\TenderTeamAccess;
use Illuminate\Http\Request;

class CommunicationPlanController extends Controller
{
    /** Uređivanje matrice komunikacije na projektu (dodavanje / izmena / brisanje stavki). */
    private function canManageProjectCommunicationMatrix(): bool
    {
        return CommunicationMatrixAccess::canManage(auth()->user());
    }

    private function canEditCommunicationPlanRow(CommunicationPlan $communicationPlan): bool
    {
        if ($this->canManageProjectCommunicationMatrix()) {
            return true;
        }

        return auth()->id() === $communicationPlan->user_id;
    }

    public function index(Project $project)
    {
        $project = CommunicationPlan::where('project_id', $project->id)->get();
    }

    public function tender(Tender $tender)
    {
        $team = CommunicationPlan::where('tender_id', $tender->id)->get();
    }

    public function store(Request $request)
    {
        if ($request->routeIs('projects.communication-plan.store')) {
            $routeProject = $request->route('project');
            $project = $routeProject instanceof Project
                ? $routeProject
                : Project::query()->findOrFail($routeProject);
            abort_unless(
                CommunicationMatrixAccess::canAddContact(auth()->user(), $project),
                403,
                'Nemate dozvolu da dodate kontakt na matricu komunikacije.'
            );
            $request->merge(['project_id' => $project->id]);
        }

        // Tim za tender: sync (dodaj + ukloni), ne samo create
        if ($request->routeIs('tenderski-tim.store') || $request->routeIs('tenderski-tim.update')) {
            $this->syncTenderTeam($request);

            return back()->with('success', 'Tim tendera je sačuvan.');
        }

        if ($request->has('selected_users')) {
            $selectedUsers = $request->input('selected_users', []);

            if (empty($selectedUsers)) {
                return back()->with('error', 'Niste izabrali nijednog korisnika.');
            }

            foreach ($selectedUsers as $id) {
                $user = User::with('roles')->find($id);
                if (! $user) {
                    continue;
                }

                CommunicationPlan::create($request->except('selected_users') + [
                    'user_id' => $id,
                    'company_name' => app(CompanyBrandService::class)->displayName(),
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'position' => $user->roles->pluck('name')->join(', '),
                ]);
            }
        } else {
            try {
                CommunicationPlan::create([
                    'project_id' => $request->project_id,
                    'company_name' => $request->company_name,
                    'contributor_role' => $request->contributor_role,
                    'position' => $request->position,
                    'name' => $request->name,
                    'email' => $request->email,
                    'phone' => $request->phone,
                ]);
            } catch (\Throwable $th) {
                report($th);

                return back()->with('error', 'Greška pri čuvanju.');
            }
        }

        return back()->with('success', 'Podaci su uspešno sačuvani.');
    }

    /**
     * Sync članova tima na tenderu: selected_users[] = user_id.
     * Uklonjeni se soft-delete-uju; novi se dodaju (ili restore).
     */
    private function syncTenderTeam(Request $request): void
    {
        $tenderId = (int) $request->input('tender_id');
        if ($tenderId <= 0) {
            abort(422, 'Nedostaje tender_id.');
        }

        $tender = Tender::query()->find($tenderId);
        abort_unless($tender, 404);
        abort_unless(
            TenderTeamAccess::canEditTenderTeam(auth()->user(), $tender),
            403,
            'Nemate dozvolu da menjate tim tendera.'
        );

        $selectedUserIds = collect($request->input('selected_users', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $current = CommunicationPlan::query()
            ->where('tender_id', $tenderId)
            ->whereNotNull('user_id')
            ->get();

        foreach ($current as $row) {
            if (! in_array((int) $row->user_id, $selectedUserIds, true)) {
                $row->delete();
            }
        }

        $remainingIds = CommunicationPlan::query()
            ->where('tender_id', $tenderId)
            ->whereNotNull('user_id')
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $addedUserIds = [];

        foreach ($selectedUserIds as $userId) {
            if (in_array($userId, $remainingIds, true)) {
                continue;
            }

            $trashed = CommunicationPlan::onlyTrashed()
                ->where('tender_id', $tenderId)
                ->where('user_id', $userId)
                ->first();

            if ($trashed) {
                $trashed->restore();
                $addedUserIds[] = $userId;

                continue;
            }

            $user = User::with('roles')->find($userId);
            if (! $user) {
                continue;
            }

            CommunicationPlan::create([
                'tender_id' => $tenderId,
                'user_id' => $userId,
                'company_name' => app(CompanyBrandService::class)->displayName(),
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'position' => $user->roles->pluck('name')->join(', '),
            ]);
            $addedUserIds[] = $userId;
        }

        app(TenderTeamNotifier::class)->membersAdded($tender, $addedUserIds, auth()->user());
    }

    /**
     * Update a CommunicationPlan entry.
     */
    public function update(Request $request, $project, $communication_plan)
    {
        $communicationPlan = CommunicationPlan::findOrFail($communication_plan);

        if (! $this->canEditCommunicationPlanRow($communicationPlan)) {
            abort(403, 'Nemate dozvolu za uređivanje.');
        }

        $data = $request->validate([
            'company_name' => 'nullable|string|max:255',
            'contributor_role' => 'nullable|string|max:255',
            'position' => 'nullable|string|max:255',
            'name' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'inactive' => 'nullable|boolean',
        ]);

        $data['inactive'] = (bool) ($data['inactive'] ?? false);
        $communicationPlan->update($data);

        if ($request->ajax()) {
            return response()->json(['success' => true, 'communicationPlan' => $communicationPlan]);
        }

        return back()->with('success', 'Plan komunikacije je ažuriran.');
    }

    /**
     * Soft-delete a CommunicationPlan entry.
     */
    public function destroy(Request $request, $project, $communication_plan)
    {
        $communicationPlan = CommunicationPlan::findOrFail($communication_plan);

        if (! $this->canEditCommunicationPlanRow($communicationPlan)) {
            abort(403, 'Nemate dozvolu za brisanje.');
        }

        try {
            $communicationPlan->delete();
            if ($request->ajax()) {
                return response()->json(['success' => true]);
            }

            return back()->with('success', 'Plan komunikacije obrisan.');
        } catch (\Throwable $e) {
            if ($request->ajax()) {
                return response()->json(['error' => 'Greška pri brisanju.'], 500);
            }

            return back()->with('error', 'Greška pri brisanju plana komunikacije.');
        }
    }
}
