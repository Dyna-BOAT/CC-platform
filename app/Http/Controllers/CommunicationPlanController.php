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
        dd($request);
        foreach ($request->selected_users as $id) {
            $user = User::with('roles')->find($id);
            CommunicationPlan::create($request->except('selected_users') + [
                'user_id' => $id,
                'company_name' => 'Structura Concept',
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'position' => $user->roles->pluck('name')
            ]);
        }

        return back()->with('success', 'Podaci su uspesno sacuvani.');
    }
}
