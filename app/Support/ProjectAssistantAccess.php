<?php

namespace App\Support;

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

class ProjectAssistantAccess
{
    public static function useAdminScope(): bool
    {
        return (bool) config('assistant.admin_scope', true);
    }

    public static function canOpen(?User $user, Project $project): bool
    {
        if (! $user) {
            return false;
        }

        $allowed = (array) config('assistant.allowed_roles', []);
        if ($allowed !== [] && ! $user->hasAnyRole($allowed)) {
            return false;
        }

        return self::canAccessProject($project, $user);
    }

    public static function authorize(?User $user, Project $project): void
    {
        abort_unless(self::canOpen($user, $project), 403, 'Nemate pristup asistentu za ovaj projekat.');
    }

    public static function authorizeCurrent(Project $project): void
    {
        self::authorize(Auth::user(), $project);
    }

    public static function canAccessProject(Project $project, User $user): bool
    {
        if (TechnicalDirectorRoles::seesAllTendersAndProjects($user)) {
            return true;
        }

        $rolesWithFullAccess = array_values(array_unique(array_merge([
            'admin', 'superadmin',
            'izvrsni direktor', 'tehnicki direktor', 'direktor',
            'Direktor', 'Izvršni direktor', 'Izvrsni direktor',
            'Istraživanje i razvoj', 'Istrazivanje i razvoj',
            'Rukovodilac projektnog biroa',
            'Rukovodilac službe nabavke',
            'Rukovodilac sluzbe nabavke',
            'Referent službe nabavke',
            'Referent sluzbe nabavke',
        ], TechnicalDirectorRoles::NAMES)));

        if ($user->hasAnyRole($rolesWithFullAccess)) {
            return true;
        }

        if (CommunicationMatrixAccess::canAccessProjectMatrix($user, $project)) {
            return true;
        }

        return $project->communicationPlan()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('email', $user->email);
            })
            ->exists();
    }
}
