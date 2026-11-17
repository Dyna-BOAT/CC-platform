<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Tender;
use App\Models\User;
use App\Support\TenderSektori;
use App\Support\UserRoleAccess;
use Illuminate\Database\QueryException;
use Illuminate\Validation\Rule;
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
            'sektor' => ['nullable', 'string', 'max:100', Rule::in(array_merge([''], Tender::SEKTORI))],
            'is_active' => 'nullable|boolean',
        ]);

        $roleNames = $request->input('roles', []);
        if (TenderSektori::rolesIncludeRspTp($roleNames)
            && ! TenderSektori::isConcreteUserSektor($request->input('sektor'))) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Rukovodilac službe tehničke pripreme mora imati dodeljen sektor ('.implode(', ', Tender::SEKTORI).').');
        }

        if ($request->has('is_active')) {
            if ($user->id === auth()->id()) {
                return redirect()->route('admin.users.index')
                    ->with('error', 'Ne možete deaktivirati sopstveni nalog.');
            }
            if ($user->hasRole('superadmin')) {
                return redirect()->route('admin.users.index')
                    ->with('error', 'Ne možete deaktivirati superadmin nalog.');
            }
        }

        $user->syncRoles($request->roles ?? []);
        $user->update([
            'office_srbija' => $request->boolean('office_srbija'),
            'office_hrvatska' => $request->boolean('office_hrvatska'),
            'office_makedonija' => $request->boolean('office_makedonija'),
            'office_crna_gora' => $request->boolean('office_crna_gora'),
            'office_sm_net' => $request->boolean('office_sm_net'),
            'sektor' => $request->input('sektor') ?: null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $user->is_active,
        ]);

        $msg = 'Role, office i sektor su ažurirani.';
        if ($request->has('is_active') && !$user->isActive()) {
            $msg .= ' Nalog je deaktiviran — korisnik se više ne može prijaviti.';
        }

        return redirect()->route('admin.users.index')->with('success', $msg);
    }

    public function destroy(User $user)
    {
        abort_unless(UserRoleAccess::canManage(auth()->user()), 403);

        if ($user->id === auth()->id()) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Ne možete obrisati sopstveni nalog.');
        }
        if ($user->hasRole('superadmin')) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Ne možete obrisati superadmin nalog.');
        }

        $email = $user->email;
        try {
            $user->syncRoles([]);
            $user->syncPermissions([]);
            $user->delete();
        } catch (QueryException $e) {
            report($e);

            return redirect()->route('admin.users.index')
                ->with('error', 'Nalog '.$email.' nije obrisan jer je vezan za postojeće podatke. Možete ga deaktivirati.');
        }

        return redirect()->route('admin.users.index')
            ->with('success', 'Nalog '.$email.' je obrisan.');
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