<?php

namespace App\Http\Controllers;

use App\Models\ProjectFolder;
use App\Models\FolderRole;
use Illuminate\Http\Request;

class FolderController extends Controller
{
    // Store role assignment for a specific folder path (global for all projects)
    public function assignRoleStoreGlobal(Request $request)
    {
        $request->validate([
            'role_id' => 'required|exists:roles,id',
            'path' => 'required|string',
        ]);

        // Check if this path-role combination already exists
        $exists = FolderRole::where('path', $request->path)
            ->where('role_id', $request->role_id)
            ->exists();

        if (!$exists) {
            FolderRole::create([
                'path' => $request->path,
                'role_id' => $request->role_id,
                'project_id' => 0, // Global (0 means all projects)
                'folder_id' => '', // Not needed for global rules
            ]);
        }

        return back()->with('success', 'Rola je dodeljena folderu.');
    }

    // Remove role from folder
    public function removeRoleGlobal(Request $request)
    {
        $request->validate([
            'role_id' => 'required|exists:roles,id',
            'path' => 'required|string',
        ]);

        FolderRole::where('path', $request->path)
            ->where('role_id', $request->role_id)
            ->delete();

        return back()->with('success', 'Rola je uklonjena.');
    }

    // Legacy method for project-specific folders
    public function assignRoleStore(Request $request, ProjectFolder $folder)
    {
        // dd($folder);
        $request->validate([
            'role_id' => 'required|exists:roles,id',
        ]);

        $folder->roles()->syncWithoutDetaching($request->role_id);

        return back()->with('success', 'Rola je dodeljena.');
    }
}
