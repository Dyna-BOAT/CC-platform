<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\UserRoleAccess;
use Spatie\Permission\Models\Role;
use Illuminate\Http\Request;

class UserRoleController extends Controller
{
    public function index()
    {
        $authUser = auth()->user();
        abort_unless(UserRoleAccess::canView($authUser), 403);

        $users = User::with('roles')->orderBy('name')->get();
        $roles = Role::with(['users' => fn ($q) => $q->orderBy('name')])
            ->orderBy('name')
            ->get();
        $canManage = UserRoleAccess::canManage($authUser);

        return view('admin.users.index', compact('users', 'roles', 'canManage'));
    }

    public function updateRoles(Request $request, User $user)
    {
        abort_unless(UserRoleAccess::canManage(auth()->user()), 403);
        $request->validate([
            'roles' => 'array',
            'roles.*' => 'exists:roles,name',
            'office_srbija' => 'nullable|boolean',
            'office_hrvatska' => 'nullable|boolean',
            'office_makedonija' => 'nullable|boolean',
            'office_crna_gora' => 'nullable|boolean',
            'office_sm_net' => 'nullable|boolean',
            'sektor' => 'nullable|string|max:100',
        ]);
        $user->syncRoles($request->roles ?? []);
        $user->update([
            'office_srbija' => $request->boolean('office_srbija'),
            'office_hrvatska' => $request->boolean('office_hrvatska'),
            'office_makedonija' => $request->boolean('office_makedonija'),
            'office_crna_gora' => $request->boolean('office_crna_gora'),
            'office_sm_net' => $request->boolean('office_sm_net'),
            'sektor' => $request->input('sektor') ?: null,
        ]);
        return redirect()->route('admin.users.index')->with('success', 'Role, office i sektor su ažurirani.');
    }

    public function createRole(Request $request)
    {
        abort_unless(UserRoleAccess::canManage(auth()->user()), 403);

        $request->validate([
            'role_name' => 'required|string|max:255|unique:roles,name',
        ]);

        Role::create(['name' => $request->role_name]);

        return redirect()->route('admin.users.index')->with('success', 'Nova rola je kreirana: ' . $request->role_name);
    }

    public function updateRole(Request $request, Role $role)
    {
        abort_unless(UserRoleAccess::canManage(auth()->user()), 403);

        $request->validate([
            'role_name' => 'required|string|max:255|unique:roles,name,' . $role->id,
        ]);

        if ($role->name === 'superadmin') {
            return redirect()->route('admin.users.index')->with('error', 'Ne možete izmeniti superadmin rolu!');
        }

        $role->update(['name' => $request->role_name]);

        return redirect()->route('admin.users.index')->with('success', 'Rola je izmenjena.');
    }

    public function deleteRole(Role $role)
    {
        abort_unless(UserRoleAccess::canManage(auth()->user()), 403);

        if ($role->name === 'superadmin') {
            return redirect()->route('admin.users.index')->with('error', 'Ne možete obrisati superadmin rolu!');
        }

        $role->delete();
        return redirect()->route('admin.users.index')->with('success', 'Rola je obrisana.');
    }
}