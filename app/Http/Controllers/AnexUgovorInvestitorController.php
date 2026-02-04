<?php

namespace App\Http\Controllers;

use App\Models\AnexUgovorInvestitor;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Project;
use Illuminate\Http\Request;

class AnexUgovorInvestitorController extends Controller
{
    public function edit($projectId)
    {
        $project = Project::with([
            'ugovorInvestitora.anexi',
            'ugovorInvestitora.poslovniPartner',
            'ugovorInvestitora.grupeRadova'
        ])->findOrFail($projectId);

        $ugovor = $project->ugovorInvestitora->first() ?? null;
        
        $anexi = AnexUgovorInvestitor::where('project_id', $projectId)->get();

        $grupe = GrupaRadova::all();
        $vrste = VrstaRadova::all();

        return view('projects.anex', compact('project', 'ugovor', 'anexi', 'grupe', 'vrste'));
    }

    public function update(Request $request)
    {

        $project = Project::findOrFail($request->project_id);
        $ugovorId = $request->input('ugovor_investitor_id');
        $data = $request->input('anekso_ugovor', []);
        
        // Kreiranje ili update aneksa
        $anex = AnexUgovorInvestitor::updateOrCreate(
            [
                'project_id' => $project->id,
                'ugovor_investitor_id' => $ugovorId,
                'id' => $request->input('anex_id'), // Ako update-uješ postojeći aneks
                'poslovni_partner_id' => $data['poslovni_partner_id'] ?? null,
                'vrednost_ugovora' => $data['vrednost_ugovora'] ?? null,
                'predmet_ugovora' => $data['predmet_ugovora'] ?? null,
                'uslovi_placanja' => $data['uslovi_placanja'] ?? null,
                'pocetak' => $data['pocetak'] ?? null,
                'kraj' => $data['kraj'] ?? null,
                'valuta_placanja' => $data['valuta_placanja'] ?? null,
            ]
        );

        // Upload dokumenta ako postoji
        if ($request->hasFile('anekso_ugovor.dokument')) {
            $file = $request->file('anekso_ugovor.dokument');

            $googleController = new \App\Http\Controllers\GoogleAuthController();
            $drivePath = '000 Administracija/040 Ugovori/Investitor/Anexi';
            $uploadedFile = $googleController->upload(
                $project,
                $request,
                $file,
                $file->getClientOriginalName(),
                null,
                $drivePath
            );

            // uploadedFile may be array/object/string — normalize to id
            if (is_array($uploadedFile)) {
                $uploadedId = $uploadedFile['id'] ?? null;
            } elseif (is_object($uploadedFile)) {
                $uploadedId = $uploadedFile->id ?? null;
            } else {
                $uploadedId = $uploadedFile;
            }

            $anex->ugovor_dokument_id = $uploadedId;
            $anex->save();
        }

        // Sačuvaj grupe radova
        $grupeInput = $request->input('anekso_grupe_radova', []);
        $syncData = [];
        foreach ($grupeInput as $grupa) {
            if (!empty($grupa['naziv'])) {
                $grupaModel = GrupaRadova::firstOrCreate(['naziv' => $grupa['naziv']]);
                $syncData[$grupaModel->id] = [
                    'vrsta_radova_id' => $grupa['vrsta'] ?? null,
                    'napomena' => $grupa['avans'] ?? null,
                ];
            }
        }
        $anex->grupeRadova()->sync($syncData);

        return redirect()->back()->with('success', 'Aneks ugovor uspešno sačuvan!');
    }
}
