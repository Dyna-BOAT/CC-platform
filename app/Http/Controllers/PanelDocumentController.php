<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\StructureFolder;
use App\Support\FolderAccessOverview;
use App\Support\FolderConfigAccessResolver;
use App\Support\UserRoleAccess;
use Illuminate\Http\Request;

class PanelDocumentController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            abort_unless(UserRoleAccess::canManageFolderPermissions($request->user()), 403);

            return $next($request);
        });
    }

    // Show global folder structure with roles (same for all projects)
    public function showFolders(Request $request)
    {
        // Load global folder structure from CSV
        $csvFile = config_path('folders/struktrua.csv');
        $folderPaths = [];
        
        if (file_exists($csvFile)) {
            $handle = fopen($csvFile, 'r');
            while (($line = fgets($handle)) !== false) {
                $folder = trim($line);
                if (!empty($folder)) {
                    $folderPaths[] = $folder;
                }
            }
            fclose($handle);
        }
        
        $roles = \Spatie\Permission\Models\Role::all();
        
        // Get all folder roles
        $folderRoles = \App\Models\FolderRole::with('role')->get()->groupBy('path');

        $configRulesByPath = FolderConfigAccessResolver::mapForPaths($folderPaths);

        $accessOverviewNotes = FolderAccessOverview::buildNotes(
            $folderPaths,
            $folderRoles,
            $configRulesByPath
        );
        
        return view('panel.documents.folders', compact(
            'folderPaths',
            'roles',
            'folderRoles',
            'configRulesByPath',
            'accessOverviewNotes',
        ));
    }

    // Add roles for folders from DB relation (legacy - per project)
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
