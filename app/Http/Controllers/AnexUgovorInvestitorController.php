<?php

namespace App\Http\Controllers;

use App\Models\AnexUgovorInvestitor;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Project;
use App\Models\UgovorInvestitor;
use Illuminate\Http\Request;

class AnexUgovorInvestitorController extends Controller
{
    public function edit($projectId)
    {
        $project = Project::with([
            'ugovorInvestitora.anexi',
            'ugovorInvestitora.grupeRadova'
        ])->findOrFail($projectId);

        $ugovor = $project->ugovorInvestitora->firstOrFail();

        $anexi = $ugovor->anexi()->latest()->get();

        $grupe = GrupaRadova::all();
        $vrste = VrstaRadova::all();
        
        return view('projects.anex', compact('project', 'ugovor', 'anexi', 'grupe', 'vrste'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'project_id' => 'required|exists:projects,id',
            'ugovor_investitor_id' => 'required|exists:ugovor_investitors,id',
        ]);

        $project = Project::findOrFail($request->project_id);
        $ugovor  = UgovorInvestitor::findOrFail($request->ugovor_investitor_id);
        $data    = $request->input('anekso_ugovor', []);

        $anex = AnexUgovorInvestitor::create([
            'project_id' => $project->id,
            'ugovor_investitor_id' => $ugovor->id,
            'poslovni_partner_id' => $data['poslovni_partner_id'] ?? null,
            'vrednost_ugovora'    => $data['vrednost_ugovora'] ?? null,
            'predmet_ugovora'     => $data['predmet_ugovora'] ?? null,
            'uslovi_placanja'     => $data['uslovi_placanja'] ?? null,
            'pocetak'             => $data['pocetak'] ?? null,
            'kraj'                => $data['kraj'] ?? null,
            'valuta_placanja'     => $data['valuta_placanja'] ?? null,
        ]);

        if ($request->hasFile('anekso_ugovor.dokument')) {
            $googleController = new GoogleAuthController();

            $uploadedFile = $googleController->upload(
                $project,
                $request,
                $request->file('anekso_ugovor.dokument')
            );

            $anex->update([
                'ugovor_dokument_id' => $uploadedFile->id
            ]);
        }

        $syncData = [];

        foreach ($request->input('anekso_grupe_radova', []) as $grupa) {
            if (!empty($grupa['naziv'])) {
                $grupaModel = GrupaRadova::firstOrCreate([
                    'naziv' => $grupa['naziv']
                ]);

                $syncData[$grupaModel->id] = [
                    'vrsta_radova_id' => $grupa['vrsta'] ?? null,
                    'napomena'       => $grupa['avans'] ?? null,
                ];
            }
        }

        $anex->grupeRadova()->sync($syncData);

        $grupe = GrupaRadova::all();
        $vrste = VrstaRadova::all();

        return view('projects.anex', compact('project', 'ugovor', 'anexi', 'grupe', 'vrste'));
    }
}
