<?php

namespace App\Http\Controllers;

use App\Models\ProjectFolder;
use Illuminate\Http\Request;

class FolderController extends Controller
{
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
