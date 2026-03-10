<?php

namespace App\Http\Controllers;

use App\Models\AnexUgovorInvestitor;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Project;
use Illuminate\Http\Request;

class AnexUgovorInvestitorController extends Controller
{
    /** Forma za dodavanje novog aneksa (prazna). */
    public function create($projectId)
    {
        $project = Project::with(['ugovorInvestitora.poslovniPartner'])->findOrFail($projectId);
        $ugovor = $project->ugovorInvestitora->first() ?? null;
        $anex = new AnexUgovorInvestitor(['project_id' => $projectId]);
        $anex->setRelation('grupeRadova', collect());
        $grupe = GrupaRadova::all();
        $vrste = VrstaRadova::all();
        $isEdit = false;
        return view('projects.anex', compact('project', 'ugovor', 'anex', 'grupe', 'vrste', 'isEdit'));
    }

    /** Forma za izmenu postojećeg aneksa. */
    public function edit($projectId, AnexUgovorInvestitor $anex)
    {
        $project = Project::with(['ugovorInvestitora.poslovniPartner'])->findOrFail($projectId);
        if ($anex->project_id != (int) $projectId) {
            abort(404);
        }
        $anex->load('grupeRadova');
        $ugovor = $project->ugovorInvestitora->first() ?? null;
        $grupe = GrupaRadova::all();
        $vrste = VrstaRadova::all();
        $isEdit = true;
        return view('projects.anex', compact('project', 'ugovor', 'anex', 'grupe', 'vrste', 'isEdit'));
    }

    public function update(Request $request)
    {
        $project = Project::findOrFail($request->project_id);
        $ugovorId = $request->input('ugovor_investitor_id');
        $anexId = $request->input('anex_id');
        $anexId = $anexId !== null && $anexId !== '' ? (int) $anexId : null;
        $data = $request->input('anekso_ugovor', []);

        // Izmena postojećeg aneksa (kad je poslat anex_id) ili kreiranje novog
        if ($anexId > 0) {
            $anex = AnexUgovorInvestitor::where('id', $anexId)
                ->where('project_id', $project->id)
                ->firstOrFail();
        } else {
            $anex = new AnexUgovorInvestitor();
            $anex->project_id = $project->id;
        }

        $anex->ugovor_investitor_id = $ugovorId ?: $anex->ugovor_investitor_id;
        $anex->poslovni_partner_id = $data['poslovni_partner_id'] ?? $anex->poslovni_partner_id;
        $anex->vrednost_ugovora = $data['vrednost_ugovora'] ?? null;
        $anex->predmet_ugovora = $data['predmet_ugovora'] ?? null;
        $anex->uslovi_placanja = $data['uslovi_placanja'] ?? null;
        $anex->pocetak = !empty($data['pocetak']) ? $data['pocetak'] : null;
        $anex->kraj = !empty($data['kraj']) ? $data['kraj'] : null;
        $anex->valuta_placanja = $data['valuta_placanja'] ?? null;
        $anex->save();

        // Novi fajl: zamenjuje postojeći dokument na ovom aneksu (ne kreira novi aneks)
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
            $uploadedId = is_array($uploadedFile) ? ($uploadedFile['id'] ?? null) : (is_object($uploadedFile) ? ($uploadedFile->id ?? null) : $uploadedFile);
            if ($uploadedId) {
                $anex->ugovor_dokument_id = $uploadedId;
                $anex->save();
            }
        }

        // Grupe radova: naziv u formi je id grupe (value selecta)
        $grupeInput = $request->input('anekso_grupe_radova', []);
        $syncData = [];
        foreach ($grupeInput as $row) {
            $grupaRadovaId = $row['naziv'] ?? null;
            if (empty($grupaRadovaId)) {
                continue;
            }
            $vrsteIds = $row['vrste_radova'] ?? [];
            $vrstaId = is_array($vrsteIds) ? (reset($vrsteIds) ?: null) : $vrsteIds;
            $syncData[$grupaRadovaId] = [
                'vrsta_radova_id' => $vrstaId,
                'napomena' => $row['avans'] ?? null,
            ];
        }
        $anex->grupeRadova()->sync($syncData);

        return redirect()->back()->with('success', 'Aneks ugovor uspešno sačuvan!');
    }
}
