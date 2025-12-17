<?php

namespace App\Http\Controllers;

use App\Models\CommunicationPlan;
use App\Models\Project;
use App\Models\Tender;
use App\Models\User;
use Illuminate\Http\Request;

class CommunicationPlanController extends Controller
{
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
}
