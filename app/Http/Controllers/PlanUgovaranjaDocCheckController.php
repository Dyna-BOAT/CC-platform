<?php

namespace App\Http\Controllers;

use App\Models\PlanUgovaranja;
use App\Models\Project;
use App\Services\PlanUgovaranja\PlanUgovaranjaDocCheckService;
use Illuminate\Http\Request;

class PlanUgovaranjaDocCheckController extends Controller
{
    public function show(Project $project, PlanUgovaranja $plan, PlanUgovaranjaDocCheckService $service)
    {
        abort_unless((int) $plan->project_id === (int) $project->id, 404);

        $plan->loadMissing(['poslovniPartner', 'grupaRadova', 'odobrenaListaPonuda', 'odobrenaPonuda']);

        return response()->json([
            'plan_id' => $plan->id,
            'confirmed_at' => $plan->doc_check_confirmed_at,
            'confirmed_by' => $plan->doc_check_confirmed_by,
            'passed' => $service->allRequiredPassed($plan),
            'checks' => $service->evaluate($plan),
            'prefill' => [
                'partner' => $plan->poslovniPartner?->naziv ?: $plan->kooperant,
                'pib' => $plan->poslovniPartner?->pib,
                'pib_oznaka' => \App\Models\PoslovniPartner::poreznaOznaka($plan->poslovniPartner?->drzava),
                'drzava' => $plan->poslovniPartner?->drzava,
                'vrednost' => $plan->vrednost_radova,
                'valuta' => $plan->valuta,
                'grupa' => $plan->grupaRadova?->naziv,
                'odobrena_lista_ponuda_id' => $plan->odobrena_lista_ponuda_id,
                'odobrena_document_id' => $plan->odobrena_document_id,
                'predmet' => trim(implode(' — ', array_filter([
                    $plan->grupaRadova?->naziv,
                    $plan->opis,
                ]))),
            ],
        ]);
    }

    public function confirm(Request $request, Project $project, PlanUgovaranja $plan, PlanUgovaranjaDocCheckService $service)
    {
        abort_unless((int) $plan->project_id === (int) $project->id, 404);

        $data = $request->validate([
            'checks' => 'required|array',
            'checks.*.key' => 'required|string',
            'checks.*.status' => 'required|in:ok,nedostaje,ne_vazhi',
            'checks.*.note' => 'nullable|string|max:2000',
        ]);

        $service->confirm($plan, $data['checks'], $request->user());
        $plan->refresh();

        return response()->json([
            'ok' => true,
            'passed' => $service->allRequiredPassed($plan),
            'confirmed_at' => $plan->doc_check_confirmed_at,
            'checks' => $service->evaluate($plan),
        ]);
    }
}
