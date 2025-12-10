<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Request;

class PanelDocumentController extends Controller
{
    // Add roles for folders from DB relation 
    public function rollesFolders(Request $request, $project)
    {
        $project = Project::with('folders')->find($project);
        $roles = \Spatie\Permission\Models\Role::all();
       

        // $project = Project::where('id', $project)->with('folders')->first();
        // dd($project);
        // foreach ($project->folders as $folder) {
        //     echo "<h4>{$folder->folder_name}</h4>";
        //     foreach ($folder->roles as $role) {
        //         echo "<span class='badge bg-success'>{$role->name}</span> ";
        //     }
        // }
        return view('panel.documents.index', compact('project', 'roles'));
    }
}
