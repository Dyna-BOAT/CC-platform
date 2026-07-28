<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Project;
use App\Models\UgovorInvestitor;
use App\Support\UgovorInvestitorAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class UgovorInvestitorController extends Controller
{
    /**
     * Lista svih ugovora za projekat
     */
    public function lista($projectId)
    {
        $project = Project::findOrFail($projectId);
        $ugovori = UgovorInvestitor::with(['poslovniPartner', 'anexi'])
            ->where('project_id', $projectId)
            ->orderBy('created_at', 'desc')
            ->get();

        return view('projects.investitor-lista', compact('project', 'ugovori'));
    }

    /**
     * Forma za kreiranje novog ugovora
     */
    public function create($projectId)
    {
        $project = Project::findOrFail($projectId);
        $ugovor = null;
        $grupe = GrupaRadova::all();
        $vrsta = VrstaRadova::all();

        return view('projects.investitor', compact('project', 'ugovor', 'projectId', 'grupe', 'vrsta'));
    }

    /**
     * Forma za izmenu postojećeg ugovora
     */
    public function edit($projectId, $ugovorId)
    {
        $project = Project::findOrFail($projectId);
        $ugovor = UgovorInvestitor::with('poslovniPartner')->findOrFail($ugovorId);
        $grupe = GrupaRadova::all();
        $vrsta = VrstaRadova::all();

        return view('projects.investitor', compact('project', 'ugovor', 'projectId', 'grupe', 'vrsta'));
    }

    /**
     * LEGACY: Stari pristup - prikazuje prvi ugovor ili kreira novi
     */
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

    public function update(Request $request, $projectId, $ugovorId = null)
    {
        // Ako je $ugovorId null, kreiraj novi
        if ($ugovorId) {
            $ugovor = UgovorInvestitor::findOrFail($ugovorId);
        } else {
            $ugovor = new UgovorInvestitor();
            $ugovor->project_id = $projectId;
            if (Schema::hasColumn('ugovor_investitors', 'created_by')) {
                $ugovor->created_by = auth()->id();
            }
        }
        
        $avansRaw = $request->input('ugovor.avans');
        $avans = self::parseProcenatInput($avansRaw);

        $depozitRaw = $request->input('ugovor.depozit');
        $depozit = self::parseProcenatInput($depozitRaw);
        $garancijaProcRaw = $request->input('ugovor.garancija_procenat');
        $garancijaProc = $garancijaProcRaw === null || $garancijaProcRaw === ''
            ? null
            : max(0, min(100, round((float) str_replace(',', '.', (string) $garancijaProcRaw), 2)));
        $garancijaTip = (string) $request->input('ugovor.garancija_tip', '');
        $garancijaInstrument = (string) $request->input('ugovor.garancija_instrument', '');

        $danaPrometaRaw = $request->input('ugovor.dana_od_datuma_prometa');
        $danaOdDatumaPrometa = $danaPrometaRaw === null || $danaPrometaRaw === ''
            ? null
            : (int) max(0, min(999, round((float) str_replace(',', '.', (string) $danaPrometaRaw))));

        $ugovor->fill([
            'poslovni_partner_id' => $request->input('ugovor.poslovni_partner_id'),
            'vrednost_ugovora'    => $request->input('ugovor.vrednost_ugovora'),
            'predmet_ugovora'     => $request->input('ugovor.predmet_ugovora'),
            'uslovi_placanja'     => $request->input('ugovor.uslovi_placanja'),
            'avans'               => $avans,
            'depozit'             => $depozit,
            'garancija_procenat'  => $garancijaProc,
            'dana_od_datuma_prometa' => $danaOdDatumaPrometa,
            'valuta'              => $request->input('ugovor.valuta'),
            'pocetak'             => $request->input('ugovor.pocetak'),
            'kraj'                => $request->input('ugovor.kraj'),
            'valuta_placanja'     => $request->input('ugovor.valuta_placanja'),
        ]);

        if (! UgovorInvestitor::normalizeValutaKod($ugovor->valuta)) {
            $ugovor->loadMissing('project');
            $ugovor->valuta = $ugovor->valutaKod();
        }

        // BZnR, otpad i garancije
        $ugovor->bznr = (bool) $request->input('ugovor.bznr', false);
        $ugovor->otpad = (bool) $request->input('ugovor.otpad', false);

        // Tip garancije / instrumenta kao nezavisni checkbox-i
        $ugovor->bankarska_garancija = $garancijaInstrument === 'bankarska_garancija';
        $ugovor->menica = $garancijaInstrument === 'menica';

        $ugovor->garancija_avans = $garancijaTip === 'garancija_avans';
        $ugovor->garancija_dobro_izvrsenje_posla = $garancijaTip === 'garancija_dobro_izvrsenje_posla';
        $ugovor->garancija_garantni_rok = $garancijaTip === 'garancija_garantni_rok';
        $ugovor->garancija_depozit = $garancijaTip === 'garancija_depozit';
        if ($ugovor->garancija_dobro_izvrsenje_posla && $garancijaProc !== null) {
            $ugovor->retencija_dobro_izvrsenje_procenat = $garancijaProc;
        }
        if ($ugovor->garancija_depozit && $garancijaProc !== null) {
            $ugovor->depozit = (int) round($garancijaProc);
        }
 
        if ($request->hasFile('ugovor.dokument')) {
            $googleController = new \App\Http\Controllers\GoogleAuthController();
            $file = $request->file('ugovor.dokument');
            $drivePath = '1.0 Administracija/1.04 Ugovori/Investitor';
            $uploadedFile = $googleController->upload(
                Project::findOrFail($projectId),
                $request,
                $file,
                $file->getClientOriginalName(),
                null,
                $drivePath
            );

            $ugovor->ugovor_dokument_google_file_id = $uploadedFile['id'];
        }

        $ugovor->save();

        $syncData = [];
        foreach ($request->input('grupe_radova', []) as $item) {
            if (empty($item['grupa_radova_id'])) {
                continue;
            }
            $syncData[(int) $item['grupa_radova_id']] = [
                'vrsta_radova_id' => $item['vrsta_radova_id'] ?? null,
                'napomena'       => $item['napomena'] ?? null,
            ];
        }
        $ugovor->grupeRadova()->sync($syncData);

        $message = $ugovorId ? 'Ugovor uspešno ažuriran.' : 'Novi ugovor uspešno kreiran.';
        return redirect()->route('ugovor-investitor.lista', $projectId)->with('success', $message);
    }

    /**
     * Obriši ugovor (autor ili admin/superadmin).
     */
    public function delete($projectId, $ugovorId)
    {
        $ugovor = UgovorInvestitor::where('project_id', $projectId)->findOrFail($ugovorId);

        if (! UgovorInvestitorAccess::canDelete(auth()->user(), $ugovor)) {
            abort(403, 'Nemate dozvolu da obrišete ovaj ugovor. Može ga obrisati samo korisnik koji ga je dodao (ili admin).');
        }

        $ugovor->anexi()->delete();
        $ugovor->grupeRadova()->detach();
        $ugovor->delete();

        return redirect()->route('ugovor-investitor.lista', $projectId)->with('success', 'Ugovor uspešno obrisan.');
    }

    /**
     * Prikaži anekse za ugovor
     */
    public function aneksi($projectId, $ugovorId)
    {
        $project = Project::findOrFail($projectId);
        $ugovor = UgovorInvestitor::with(['anexi', 'poslovniPartner'])->findOrFail($ugovorId);

        return view('projects.investitor-aneksi', compact('project', 'ugovor'));
    }

    public function updateAnex(Request $request, $ugovorId)
    {
        $ugovor = UgovorInvestitor::findOrFail($ugovorId);

        $anex = \App\Models\AnexUgovorInvestitor::firstOrCreate(
            ['ugovor_id' => $ugovor->id], // kriterijum pretrage
            [
                'vrednost_ugovora' => $request->input('anex.vrednost_ugovora', 0),
                'predmet_ugovora' => $request->input('anex.predmet_ugovora', ''),
                'uslovi_placanja' => $request->input('anex.uslovi_placanja', ''),
                'pocetak' => $request->input('anex.pocetak'),
                'kraj' => $request->input('anex.kraj'),
                'valuta_placanja' => $request->input('anex.valuta_placanja', ''),
            ]
        );

        $anex->fill([
            'vrednost_ugovora' => $request->input('anex.vrednost_ugovora'),
            'predmet_ugovora' => $request->input('anex.predmet_ugovora'),
            'uslovi_placanja' => $request->input('anex.uslovi_placanja'),
            'pocetak' => $request->input('anex.pocetak'),
            'kraj' => $request->input('anex.kraj'),
            'valuta_placanja' => $request->input('anex.valuta_placanja'),
        ]);

        if ($request->hasFile('anex.dokument')) {
            $file = $request->file('anex.dokument');
            $path = $file->store('anexi', 'public');
            $anex->dokument = $path;
        }

        $anex->save();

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

    private static function parseProcenatInput(mixed $raw): ?int
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        return (int) round(max(0, min(100, (float) str_replace(',', '.', (string) $raw))));
    }
}
