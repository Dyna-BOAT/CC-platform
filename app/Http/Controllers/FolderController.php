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
        // Debug: Log what we received
        \Log::info('Assign Role Global Request:', [
            'role_id' => $request->role_id,
            'role_group' => $request->role_group,
            'path' => $request->path,
            'all_data' => $request->all()
        ]);

        $request->validate([
            'role_id' => 'nullable|exists:roles,id',
            'role_group' => 'nullable|string',
            'path' => 'required|string',
        ]);

        // Must have either role_id or role_group
        if (!$request->role_id && !$request->role_group) {
            return back()->with('error', 'Morate izabrati rolu ili grupu rola.');
        }

        // Check if this path-role/group combination already exists
        $query = FolderRole::where('path', $request->path);
        
        if ($request->role_group) {
            $query->where('role_group', $request->role_group);
        } else {
            $query->where('role_id', $request->role_id);
        }
        
        $exists = $query->exists();

        if (!$exists) {
            FolderRole::create([
                'path' => $request->path,
                'role_id' => $request->role_id ?? null,
                'role_group' => $request->role_group ?? null,
                'project_id' => 0, // Global (0 means all projects)
                'folder_id' => '0', // String '0' for global rules
            ]);
        }

        return back()->with('success', $request->role_group ? 'Grupa rola je dodeljena folderu.' : 'Rola je dodeljena folderu.');
    }

    // Remove role from folder
    public function removeRoleGlobal(Request $request)
    {
        $request->validate([
            'role_id' => 'nullable|exists:roles,id',
            'role_group' => 'nullable|string',
            'path' => 'required|string',
        ]);

        $query = FolderRole::where('path', $request->path);
        
        if ($request->role_group) {
            $query->where('role_group', $request->role_group);
        } else {
            $query->where('role_id', $request->role_id);
        }
        
        $query->delete();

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
