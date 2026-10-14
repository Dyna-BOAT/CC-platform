<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\Predmer\PredmerPodugovaranjePregledService;
use App\Support\UserRoleAccess;
use Illuminate\Http\Request;

class PredmerPodugovaranjePregledController extends Controller
{
    public function show(Request $request, Project $project, PredmerPodugovaranjePregledService $pregled)
    {
        $user = $request->user();
        abort_unless(
            $user && (
                UserRoleAccess::canPreparePredmer($user)
                || $user->hasAnyRole(UserRoleAccess::DIRECTOR_ROLES)
            ),
            403,
            'Presek plana podugovaranja je za direktora, admina i koordinatora projekta.'
        );

        return view('projects.presek-podugovaranja', [
            'project' => $project,
            'pregled' => $pregled->forProject($project),
        ]);
    }
}
