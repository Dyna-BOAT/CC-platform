<?php

namespace App\Http\Controllers\Role;

use App\Http\Controllers\Controller;
use App\Models\Roles;
use Illuminate\Http\Request;

class UserRolesController extends Controller
{
    public function index()
    {
        $roles = Roles::all();

        return view('roles.index', compact('roles'));
    }

    public function update(Request $request, Roles $role)
    {
        // dd($role);
        // dd($request->all());
        // $role = Roles::find($role->id);
        //    dd( $role);
        try {
            //code...
            $role->update([
                'name' => $request->name
            ]);
            // $role->update($request->all());

            return redirect()->route('roles.index')->with('success', 'Uloga je uspešno izmenjena.');
        } catch (\Error $th) {
            return $th;           //throw $th;
        }
    }
}
