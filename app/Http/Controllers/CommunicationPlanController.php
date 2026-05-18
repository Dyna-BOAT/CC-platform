<?php

namespace App\Http\Controllers;

use App\Models\CommunicationPlan;
use App\Models\Project;
use App\Models\Tender;
use App\Models\User;
use Illuminate\Http\Request;

class CommunicationPlanController extends Controller
{
    /** Uređivanje matrice komunikacije na projektu (dodavanje / izmena / brisanje stavki). */
    private function canManageProjectCommunicationMatrix(): bool
    {
        $u = auth()->user();
        if (! $u) {
            return false;
        }

        return $u->hasAnyRole([
            'admin',
            'superadmin',
            'Koordinator projekta',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Menadžer gradilišne dokumentacije',
            'Menadzer gradilisne dokumentacije',
            'Rukovodilac službe nabavke',
            'Rukovodilac sluzbe nabavke',
            'Rukovodilac nabavke',
        ]);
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
        // dd($project->communicationPlan);
    }

    public function tender(Tender $tender)
    {
        $team = CommunicationPlan::where('tender_id', $tender->id)->get();
    }

    public function store(Request $request)
    {
        if ($request->routeIs('projects.communication-plan.store') && ! $this->canManageProjectCommunicationMatrix()) {
            abort(403, 'Nemate dozvolu za izmenu matrice komunikacije.');
        }

        if ($request->input('selected_users', [])) {
            $selectedUsers = $request->input('selected_users', []);

            if (empty($selectedUsers)) {
                return back()->with('error', 'Niste izabrali nijednog korisnika.');
            }

            foreach ($selectedUsers as $id) {
                $user = User::with('roles')->find($id);
                if (!$user) continue;

                CommunicationPlan::create($request->except('selected_users') + [
                    'user_id' => $id,
                    'company_name' => 'Structura Concept',
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'position' => $user->roles->pluck('name')->join(', '), // u string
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
                dd($th);
            }
        }

        return back()->with('success', 'Podaci su uspešno sačuvani.');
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

        if ($request->ajax()) return response()->json(['success' => true, 'communicationPlan' => $communicationPlan]);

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
            if ($request->ajax()) return response()->json(['success' => true]);
            return back()->with('success', 'Plan komunikacije obrisan.');
        } catch (\Throwable $e) {
            if ($request->ajax()) return response()->json(['error' => 'Greška pri brisanju.'], 500);
            return back()->with('error', 'Greška pri brisanju plana komunikacije.');
        }
    }
}
