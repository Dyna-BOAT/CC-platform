<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Project;
use App\Models\UgovorInvestitor;
use Illuminate\Http\Request;

class UgovorInvestitorController extends Controller
{
    public function index($projectId)
    {
        $project = Project::with('ugovorInvestitora')->find($projectId);

        $ugovor = UgovorInvestitor::with('poslovniPartner')
            ->where('project_id', $projectId)
            ->first();
        $grupe = GrupaRadova::all();
        $vrsta = VrstaRadova::all();

        return view('projects.investitor', compact('project', 'ugovor', 'projectId', 'grupe', 'vrsta'));
    }

    // public function update(Request $request, $projectId)
    // {
    //     // Nađi ugovor po projectId (ili kreiraj ako ne postoji)
    //     $ugovor = UgovorInvestitor::firstOrNew(['project_id' => $projectId]);

    //     $syncData = [];

    //     foreach ($request->input('grupe_radova', []) as $item) {
    //         if (empty($item['grupa_radova_id'])) {
    //             continue; // ⛔ preskoči prazne redove
    //         }

    //         $syncData[(int) $item['grupa_radova_id']] = [
    //             'vrsta_radova_id' => $item['vrsta_radova_id'] ?? null,
    //             'napomena'       => $item['napomena'] ?? null,
    //         ];
    //     }

    //     $ugovor->grupeRadova()->sync($syncData);
    //     // Popuni polja iz requesta
    //     $ugovor->poslovni_partner_id = $request->input('ugovor.poslovni_partner_id');
    //     $ugovor->vrednost_ugovora = $request->input('ugovor.vrednost_ugovora');
    //     $ugovor->predmet_ugovora = $request->input('ugovor.predmet_ugovora');
    //     $ugovor->uslovi_placanja = $request->input('ugovor.uslovi_placanja');
    //     $ugovor->pocetak = $request->input('ugovor.pocetak');
    //     $ugovor->kraj = $request->input('ugovor.kraj');
    //     $ugovor->valuta_placanja = $request->input('ugovor.valuta_placanja');

    //     // Sačuvaj fajl ako postoji
    //     if ($request->hasFile('ugovor.dokument')) {
    //         $googleController = new \App\Http\Controllers\GoogleAuthController();
    //         $file = $request->file('ugovor.dokument');

    //         // Ovo je folder na Drive-u gde želiš da ide fajl
    //         $drivePath = '000 Administracija/040 Ugovori/Investitor';

    //         $uploadedFile = $googleController->upload(
    //             Project::find($projectId),
    //             $request,
    //             $file,
    //             $file->getClientOriginalName(), // ili dodaj timestamp
    //             null, // $client - optional
    //             $drivePath // putanja na Drive-u
    //         );

    //         // Sačuvaj Google file id u bazi
    //         $ugovor->ugovor_dokument_google_file_id = $uploadedFile->id;
    //     }


    //     $ugovor->save();

    //     return redirect()->back()->with('success', 'Ugovor uspešno sačuvan.');
    // }
    public function update(Request $request, $projectId)
{
    // 1. Nađi ili kreiraj ugovor po projectId
    $ugovor = UgovorInvestitor::firstOrNew(['project_id' => $projectId]);

    // 2. Popuni osnovna polja ugovora
    $ugovor->poslovni_partner_id = $request->input('ugovor.poslovni_partner_id');
    $ugovor->vrednost_ugovora = $request->input('ugovor.vrednost_ugovora');
    $ugovor->predmet_ugovora = $request->input('ugovor.predmet_ugovora');
    $ugovor->uslovi_placanja = $request->input('ugovor.uslovi_placanja');
    $ugovor->pocetak = $request->input('ugovor.pocetak');
    $ugovor->kraj = $request->input('ugovor.kraj');
    $ugovor->valuta_placanja = $request->input('ugovor.valuta_placanja');

    // 3. Sačuvaj fajl ako postoji
    if ($request->hasFile('ugovor.dokument')) {
        $googleController = new \App\Http\Controllers\GoogleAuthController();
        $file = $request->file('ugovor.dokument');
        $drivePath = '000 Administracija/040 Ugovori/Investitor';
        $uploadedFile = $googleController->upload(
            Project::find($projectId),
            $request,
            $file,
            $file->getClientOriginalName(),
            null,
            $drivePath
        );
        $ugovor->ugovor_dokument_google_file_id = $uploadedFile->id;
    }

    $ugovor->save();

    // 4. Obradi grupe radova
    $grupeRadova = $request->input('grupe_radova', []);

    foreach ($grupeRadova as $key => $item) {
        if (str_starts_with($key, 'new_')) {
            // Nova grupa – kreiraj GrupaRadova pa attach
            $novaGrupa = \App\Models\GrupaRadova::create([
                'naziv' => $item['grupa_radova_id'] ?? $item['naziv'] ?? 'Nova grupa',
            ]);

            $ugovor->grupeRadova()->attach($novaGrupa->id, [
                'vrsta_radova_id' => $item['vrsta_radova_id'] ?? null,
                'napomena' => $item['napomena'] ?? null,
            ]);
        } else {
            // Postojeća grupa – update pivot
            $pivotId = (int) $item['grupa_radova_id'];
            if ($pivotId) {
                $ugovor->grupeRadova()->updateExistingPivot($pivotId, [
                    'vrsta_radova_id' => $item['vrsta_radova_id'] ?? null,
                    'napomena' => $item['napomena'] ?? null,
                ]);
            }
        }
    }

    return redirect()->back()->with('success', 'Ugovor uspešno sačuvan.');
}

    public function updateAnex(Request $request, $ugovorId)
    {
        // Nađi osnovni ugovor
        $ugovor = UgovorInvestitor::findOrFail($ugovorId);

        // Nađi ili kreiraj anex ugovor
        $anex = \App\Models\AnexUgovorInvestitor::firstOrCreate(
            ['ugovor_id' => $ugovor->id], // kriterijum pretrage
            [
                // default vrednosti ako se kreira novi
                'vrednost_ugovora' => $request->input('anex.vrednost_ugovora', 0),
                'predmet_ugovora' => $request->input('anex.predmet_ugovora', ''),
                'uslovi_placanja' => $request->input('anex.uslovi_placanja', ''),
                'pocetak' => $request->input('anex.pocetak'),
                'kraj' => $request->input('anex.kraj'),
                'valuta_placanja' => $request->input('anex.valuta_placanja', ''),
            ]
        );

        // Update polja u svakom slučaju
        $anex->fill([
            'vrednost_ugovora' => $request->input('anex.vrednost_ugovora'),
            'predmet_ugovora' => $request->input('anex.predmet_ugovora'),
            'uslovi_placanja' => $request->input('anex.uslovi_placanja'),
            'pocetak' => $request->input('anex.pocetak'),
            'kraj' => $request->input('anex.kraj'),
            'valuta_placanja' => $request->input('anex.valuta_placanja'),
        ]);

        // Upload fajla ako postoji
        if ($request->hasFile('anex.dokument')) {
            $file = $request->file('anex.dokument');
            $path = $file->store('anexi', 'public');
            $anex->dokument = $path;
        }

        $anex->save();

        // Čuvanje grupa radova ako ih ima
        if ($request->has('grupe_radova')) {
            foreach ($request->input('grupe_radova') as $data) {
                $anex->grupeRadova()->updateOrCreate(
                    ['naziv' => $data['naziv']],
                    ['vrsta' => $data['vrsta'], 'avans' => $data['avans'] ?? null]
                );
            }
        }

        return redirect()->back()->with('success', 'Anex ugovor uspešno sačuvan.');
    }
}
