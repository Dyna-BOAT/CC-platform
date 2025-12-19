<?php

namespace App\Http\Controllers;

use App\Models\AnexUgovorInvestitor;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Project;
use Illuminate\Http\Request;

class AnexUgovorInvestitorController extends Controller
{
    public function update(Request $request)
{
    $project = Project::findOrFail($request->project_id);
    $ugovorId = $request->input('ugovor_investitor_id');
    $data = $request->input('anekso_ugovor', []);

    // Kreiranje ili update aneksa
    $anex = AnexUgovorInvestitor::updateOrCreate(
        [
            'project_id' => $project->id,
            'ugovor_investitor_id' => $ugovorId
        ],
        [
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

        // Poziv metode preko instance
        $googleController = new \App\Http\Controllers\GoogleAuthController();
        $uploadedFile = $googleController->upload($project, $request, $file);

        $anex->ugovor_dokument_id = $uploadedFile->id;
        $anex->save();
    }

    // Sačuvaj grupe radova
    $grupe = $request->input('anekso_grupe_radova', []);
    $syncData = [];
    foreach ($grupe as $grupa) {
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

    public function edit($projectId)
    {
        $project = Project::with('ugovorInvestitora.grupeRadova')->findOrFail($projectId);

        // Uzmi prvi ugovor investitora kao default
        $ugovor = $project->ugovorInvestitora->first();

        // Ako već postoji aneks za taj ugovor, uzmi ga
        $anex = $ugovor ? AnexUgovorInvestitor::where('project_id', $project->id)->first() : null;

        return view('projects.anex_investitor', compact('project', 'ugovor', 'anex', 'projectId'));
    }

    // public function update(Request $request, $projectId)
    // {
    //     $project = Project::findOrFail($projectId);
    //     $data = $request->input('anekso_ugovor');

    //     // Sačuvaj osnovni aneks ugovor
    //     $ugovor = AnexUgovorInvestitor::updateOrCreate(
    //         ['project_id' => $project->id],
    //         [
    //             'poslovni_partner_id' => $data['poslovni_partner_id'] ?? null,
    //             'vrednost_ugovora' => $data['vrednost_ugovora'] ?? null,
    //             'predmet_ugovora' => $data['predmet_ugovora'] ?? null,
    //             'uslovi_placanja' => $data['uslovi_placanja'] ?? null,
    //             'pocetak' => $data['pocetak'] ?? null,
    //             'kraj' => $data['kraj'] ?? null,
    //             'valuta_placanja' => $data['valuta_placanja'] ?? null,
    //         ]
    //     );

    //     // Ako je uploadovan dokument, sačuvaj google file id
    //     if ($request->hasFile('anekso_ugovor.dokument')) {
    //         $file = $request->file('anekso_ugovor.dokument');
    //         // Ovdje ide upload na disk / Google Drive
    //         // Pretpostavimo da već imaš funkciju: GoogleAuthController::upload(...)
    //         $uploadedFile = GoogleAuthController::upload($project, $request, $file);
    //         $ugovor->ugovor_dokument_id = $uploadedFile->id;
    //         $ugovor->save();
    //     }

    //     // Sačuvaj grupe radova
    //     $grupe = $request->input('anekso_grupe_radova', []);
    //     $syncData = [];
    //     foreach ($grupe as $grupa) {
    //         if (!empty($grupa['naziv'])) {
    //             $grupaModel = GrupaRadova::firstOrCreate(['naziv' => $grupa['naziv']]);
    //             $syncData[$grupaModel->id] = [
    //                 'vrsta_radova_id' => $grupa['vrsta'] ?? null,
    //                 'napomena' => $grupa['avans'] ?? null,
    //             ];
    //         }
    //     }
    //     $ugovor->grupeRadova()->sync($syncData);

    //     return redirect()->back()->with('success', 'Aneks ugovor uspešno sačuvan!');
    // }
}
