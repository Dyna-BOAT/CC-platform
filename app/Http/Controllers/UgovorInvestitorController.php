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

    public function update(Request $request, $projectId)
    {
        $ugovor = UgovorInvestitor::firstOrNew([
            'project_id' => $projectId
        ]);

        $ugovor->fill([
            'poslovni_partner_id' => $request->input('ugovor.poslovni_partner_id'),
            'vrednost_ugovora'    => $request->input('ugovor.vrednost_ugovora'),
            'predmet_ugovora'     => $request->input('ugovor.predmet_ugovora'),
            'uslovi_placanja'     => $request->input('ugovor.uslovi_placanja'),
            'pocetak'             => $request->input('ugovor.pocetak'),
            'kraj'                => $request->input('ugovor.kraj'),
            'valuta_placanja'     => $request->input('ugovor.valuta_placanja'),
        ]);

        // 3. Upload ugovora (ako postoji)
        if ($request->hasFile('ugovor.dokument')) {
            $googleController = new \App\Http\Controllers\GoogleAuthController();

            $file = $request->file('ugovor.dokument');
            $drivePath = '000 Administracija/040 Ugovori/Investitor';

            $uploadedFile = $googleController->upload(
                Project::findOrFail($projectId),
                $request,
                $file,
                $file->getClientOriginalName(),
                null,
                $drivePath
            );
            // dd($uploadedFile);

            $ugovor->ugovor_dokument_google_file_id = $uploadedFile['id'];
        }

        $ugovor->save();

        $syncData = [];

        foreach ($request->input('grupe_radova', []) as $item) {
            if (empty($item['grupa_radova_id'])) {
                continue;
            }

            $syncData[(int) $item['grupa_radova_id']] = [
                'vrsta_radova_id' => $item['vrsta_radova_id'] ?: null,
                'napomena'       => $item['napomena'] ?? null,
            ];
        }

        $ugovor->grupeRadova()->sync($syncData);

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
