<?php

namespace App\Http\Controllers;

use App\Models\ProjectFolder;
use App\Models\FolderRole;
use App\Support\ProjectFolderCache;
use App\Support\UserRoleAccess;
use Illuminate\Http\Request;

class FolderController extends Controller
{
    private function ensureFolderPermissions(): void
    {
        abort_unless(UserRoleAccess::canManageFolderPermissions(auth()->user()), 403);
    }

    // Store role assignment for a specific folder path (global for all projects)
    public function assignRoleStoreGlobal(Request $request)
    {
        $this->ensureFolderPermissions();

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
            ProjectFolderCache::bump();
        }

        return back()->with('success', $request->role_group ? 'Grupa rola je dodeljena folderu.' : 'Rola je dodeljena folderu.');
    }

    // Remove role from folder
    public function removeRoleGlobal(Request $request)
    {
        $this->ensureFolderPermissions();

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
        
        if ($query->exists()) {
            $query->delete();
            ProjectFolderCache::bump();
        }

        return back()->with('success', 'Rola je uklonjena.');
    }

    public function refreshProjectFolderCache(Request $request)
    {
        $this->ensureFolderPermissions();

        $version = ProjectFolderCache::bump();

        return back()->with('success', 'Keš foldera na projektima je osvežen (verzija ' . $version . ').');
    }

    // Legacy method for project-specific folders
    public function assignRoleStore(Request $request, ProjectFolder $folder)
    {
        $this->ensureFolderPermissions();

        $request->validate([
            'role_id' => 'required|exists:roles,id',
        ]);

        $folder->roles()->syncWithoutDetaching($request->role_id);

        return back()->with('success', 'Rola je dodeljena.');
    }
}
