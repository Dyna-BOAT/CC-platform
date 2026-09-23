<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Project;
use App\Models\UgovorInvestitor;
use App\Models\UgovorInvestitorRekapitulacijaStavka;
use App\Services\Finance\UgovorInvestitorRekapitulacijaExtractor;
use App\Services\AI\Ocr\PaddleOcrException;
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
        $ugovor = UgovorInvestitor::with(['poslovniPartner', 'grupeRadova', 'rekapitulacijaStavke'])->findOrFail($ugovorId);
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
        if (($ugovor->garancija_depozit || $ugovor->garancija_dobro_izvrsenje_posla)
            && $garancijaProc !== null
            && ($depozit === null || $depozit <= 0)) {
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

        $this->syncRekapitulacijaStavke($ugovor, $request->input('rekapitulacija', []));

        $message = $ugovorId ? 'Ugovor uspešno ažuriran.' : 'Novi ugovor uspešno kreiran.';
        return redirect()->route('ugovor-investitor.lista', $projectId)->with('success', $message);
    }

    /**
     * @param  array<int, array{naziv?: mixed, iznos?: mixed, procenat?: mixed}>  $rows
     */
    private function syncRekapitulacijaStavke(UgovorInvestitor $ugovor, array $rows): void
    {
        if (! Schema::hasTable('ugovor_investitor_rekapitulacija_stavkas')) {
            return;
        }

        $toKeep = [];
        $order = 0;
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $naziv = trim((string) ($row['naziv'] ?? ''));
            if ($naziv === '') {
                continue;
            }
            $order++;
            $iznos = self::parseDecimalInput($row['iznos'] ?? null);
            $procenat = self::parseProcenatDecimalInput($row['procenat'] ?? null);

            $toKeep[] = [
                'ugovor_investitor_id' => $ugovor->id,
                'sort_order' => $order,
                'naziv' => $naziv,
                'iznos' => $iznos,
                'procenat' => $procenat,
            ];
        }

        UgovorInvestitorRekapitulacijaStavka::query()
            ->where('ugovor_investitor_id', $ugovor->id)
            ->delete();

        foreach ($toKeep as $payload) {
            UgovorInvestitorRekapitulacijaStavka::create($payload);
        }
    }

    /**
     * Izvuci završnu rekapitulaciju iz PDF ugovora (Drive ili upload) i vrati JSON za formu.
     */
    public function extractRekapitulacija(
        Request $request,
        UgovorInvestitorRekapitulacijaExtractor $extractor,
        $projectId,
        $ugovorId = null
    ) {
        abort_unless(
            auth()->check() && auth()->user()->hasAnyRole(['admin', 'superadmin']),
            403,
            'Izvlačenje rekapitulacije iz PDF-a je dostupno samo administratorima.'
        );

        $project = Project::findOrFail($projectId);

        $request->validate([
            'dokument' => 'nullable|file|mimes:pdf|max:51200',
        ], [
            'dokument.mimes' => 'Za izvlačenje je potreban PDF fajl.',
            'dokument.max' => 'PDF je prevelik (maks. 50 MB).',
        ]);

        try {
            if ($request->hasFile('dokument')) {
                $result = $extractor->extractFromUploadedPdf($request->file('dokument'));
            } else {
                if (! $ugovorId) {
                    return response()->json([
                        'ok' => false,
                        'message' => 'Nema sačuvanog ugovora sa PDF-om. Uploadujte PDF ispod ili sačuvajte ugovor pa pokušajte ponovo.',
                    ], 422);
                }
                $ugovor = UgovorInvestitor::where('project_id', $projectId)->findOrFail($ugovorId);
                $result = $extractor->extractFromUgovor($project, $ugovor);
            }
        } catch (PaddleOcrException $e) {
            return response()->json([
                'ok' => false,
                'error_source' => 'paddleocr',
                'paddleocr_reason' => $e->reason,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $isPaddle = str_starts_with($msg, 'PaddleOCR:') || str_contains(mb_strtolower($msg), 'paddleocr');

            return response()->json([
                'ok' => false,
                'error_source' => $isPaddle ? 'paddleocr' : 'extract',
                'message' => $msg,
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'stavke' => $result['stavke'],
            'method' => $result['method'],
            'source' => $result['source'],
            'message' => 'Pronađeno '.count($result['stavke']).' stavki ('.$result['method'].'). Proverite tabelu pa sačuvajte ugovor.',
        ]);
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

    private static function parseProcenatDecimalInput(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        return round(max(0, min(100, (float) str_replace(',', '.', (string) $raw))), 2);
    }

    private static function parseDecimalInput(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        $s = trim(preg_replace('/\s+/u', '', (string) $raw) ?? '');
        if ($s === '') {
            return null;
        }

        // "12.500,50" (sr) → 12500.50 ; "12500.50" → 12500.50 ; "12,5" → 12.5
        if (str_contains($s, ',') && str_contains($s, '.')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (str_contains($s, ',')) {
            $s = str_replace(',', '.', $s);
        }

        return round((float) $s, 2);
    }
}
