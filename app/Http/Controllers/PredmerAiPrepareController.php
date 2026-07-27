<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\PredmerPrepareDraft;
use App\Models\Project;
use App\Services\Predmer\PredmerDinamikaProposalService;
use App\Services\Predmer\PredmerDriveUploadService;
use App\Services\Predmer\PredmerPrepareForAiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PredmerAiPrepareController extends Controller
{
    public function show(Project $project, PredmerDriveUploadService $driveUpload, PredmerPrepareForAiService $service)
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'superadmin']), 403);
        $project->load('tender');
        $driveStatus = $project->tender
            ? $driveUpload->driveStatus($project->tender)
            : null;
        $sheetCatalog = $project->tender
            ? $service->discoverSheets($project)
            : ['entries' => [], 'grouped_by_sheet' => []];
        $grupeRadova = GrupaRadova::query()->orderBy('sifra')->orderBy('naziv')->get(['id', 'sifra', 'naziv']);
        $latestDraft = PredmerPrepareDraft::query()
            ->where('project_id', $project->id)
            ->latest('id')
            ->first();

        return view('dinamika.predmer-prepare', compact(
            'project',
            'driveStatus',
            'sheetCatalog',
            'grupeRadova',
            'latestDraft'
        ));
    }

    public function upload(Request $request, Project $project, PredmerDriveUploadService $driveUpload)
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'superadmin']), 403);
        $request->validate([
            'files' => 'required|array|min:1',
            'files.*' => 'required|file|max:512000|mimes:xlsx,xls,csv,zip',
        ]);

        try {
            $result = $driveUpload->upload($project, $request->file('files', []));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $names = implode(', ', $result['names']);

        return redirect()
            ->route('dinamika.predmer-prepare', $project)
            ->with('success', sprintf(
                'Uploadovano %d fajl(ova) u %s (Ponuda_%d): %s',
                $result['uploaded'],
                $result['folder_path'],
                $result['verzija_br'],
                $names
            ));
    }

    public function storeGrupa(Request $request, Project $project)
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'superadmin']), 403);

        $data = $request->validate([
            'naziv' => 'required|string|max:255',
            'sifra' => 'required|string|max:64',
            'opis' => 'nullable|string|max:1000',
        ]);
        $data['sifra'] = rtrim($data['sifra'], '.');

        if (GrupaRadova::where('sifra', $data['sifra'])->exists()) {
            return redirect()
                ->route('dinamika.predmer-prepare', $project)
                ->withInput()
                ->with('error', 'Šifra grupe radova već postoji: '.$data['sifra']);
        }

        GrupaRadova::create($data);

        return redirect()
            ->route('dinamika.predmer-prepare', $project)
            ->with('success', 'Grupa radova „'.$data['naziv'].'” je dodata. Izaberite je u listi sheet-ova.');
    }

    public function run(Request $request, Project $project, PredmerPrepareForAiService $service, PredmerDriveUploadService $driveUpload)
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'superadmin']), 403);
        $project->load('tender');

        $validated = $request->validate([
            'sheets' => 'nullable|array',
            'sheets.*' => 'string|max:500',
            'sheet_grupa_b64' => 'nullable|array',
            'sheet_grupa_b64.*' => 'nullable|integer|exists:grupa_radovas,id',
        ]);
        $selectedSheets = array_values(array_filter($validated['sheets'] ?? []));
        $sheetGrupaMap = $this->decodeSheetGrupaMap($validated['sheet_grupa_b64'] ?? []);

        try {
            if ($project->tender) {
                $driveUpload->driveStatus($project->tender);
            }

            $payload = $service->prepare(
                $project,
                $request->boolean('run_ai', true),
                $selectedSheets !== [] ? $selectedSheets : null,
                $sheetGrupaMap
            );
        } catch (\Throwable $e) {
            Log::error('Predmer prepare failed', [
                'project_id' => $project->id,
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            return redirect()
                ->route('dinamika.predmer-prepare', $project)
                ->with('error', 'Greška pri učitavanju predmera: '.$e->getMessage());
        }

        $draft = PredmerPrepareDraft::create([
            'project_id' => $project->id,
            'user_id' => auth()->id(),
            'status' => 'draft',
            'row_count' => count($payload['rows'] ?? []),
            'payload' => $payload,
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'draft_id' => $draft->id,
                'row_count' => $draft->row_count,
                'redirect' => route('dinamika.predmer-prepare.draft', [$project, $draft]),
            ]);
        }

        return redirect()
            ->route('dinamika.predmer-prepare.draft', [$project, $draft])
            ->with('success', 'Učitano '.$draft->row_count.' redova. Pregledaj match i tip (Rad/Materijal/RiM), pa predloži dinamiku.');
    }

    public function showDraft(Project $project, PredmerPrepareDraft $draft, PredmerDinamikaProposalService $proposal)
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'superadmin']), 403);
        abort_unless((int) $draft->project_id === (int) $project->id, 404);

        $matchedRows = $proposal->matchedRows($draft);
        $meta = $draft->payload['meta'] ?? [];
        $grupeRadova = GrupaRadova::query()->orderBy('sifra')->orderBy('naziv')->get(['id', 'sifra', 'naziv']);
        $vrsteRadova = VrstaRadova::query()->orderBy('sifra')->orderBy('naziv')->get(['id', 'grupa_radova_id', 'sifra', 'naziv']);
        $pozicijeRadova = PozicijaRadova::query()->orderBy('sifra')->orderBy('naziv')->limit(3000)->get(['id', 'vrsta_radova_id', 'sifra', 'naziv']);

        return view('dinamika.predmer-prepare-draft', compact(
            'project',
            'draft',
            'matchedRows',
            'meta',
            'grupeRadova',
            'vrsteRadova',
            'pozicijeRadova',
        ));
    }

    public function proposeDinamika(
        Request $request,
        Project $project,
        PredmerPrepareDraft $draft,
        PredmerDinamikaProposalService $proposal
    ) {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'superadmin']), 403);
        abort_unless((int) $draft->project_id === (int) $project->id, 404);

        $validated = $request->validate([
            'selected' => 'required|array|min:1',
            'selected.*' => 'integer',
            'rows' => 'nullable|array',
            'rows.*.tip_angazovanja' => 'nullable|in:rad,materijal,radimaterijal',
            'rows.*.match_action' => 'nullable|in:create,link,skip',
            'rows.*.match_dinamika_id' => 'nullable|integer',
            'rows.*.jedinica_mere' => 'nullable|string|max:50',
            'rows.*.kolicina' => 'nullable|string|max:64',
            'rows.*.napomene' => 'nullable|string|max:65000',
            'rows.*.vrsta_radova_id' => 'nullable|integer|exists:vrsta_radovas,id',
            'rows.*.pozicija_radova_id' => 'nullable|integer|exists:pozicija_radovas,id',
        ]);

        $overrides = [];
        foreach (($validated['rows'] ?? []) as $idx => $ov) {
            $kolicina = $ov['kolicina'] ?? null;
            if (is_string($kolicina)) {
                $kolicina = str_replace([' ', "\xc2\xa0"], '', $kolicina);
                $kolicina = str_replace(',', '.', $kolicina);
                $kolicina = is_numeric($kolicina) ? (float) $kolicina : null;
            }
            $overrides[(int) $idx] = array_filter([
                'tip_angazovanja' => $ov['tip_angazovanja'] ?? null,
                'match_action' => $ov['match_action'] ?? null,
                'match_dinamika_id' => $ov['match_dinamika_id'] ?? null,
                'jedinica_mere' => isset($ov['jedinica_mere']) ? trim((string) $ov['jedinica_mere']) : null,
                'kolicina' => $kolicina,
                'kolicina_final' => $kolicina,
                'napomene' => isset($ov['napomene']) ? trim((string) $ov['napomene']) : null,
                'vrsta_radova_id' => isset($ov['vrsta_radova_id']) && $ov['vrsta_radova_id'] !== ''
                    ? (int) $ov['vrsta_radova_id']
                    : null,
                'pozicija_radova_id' => isset($ov['pozicija_radova_id']) && $ov['pozicija_radova_id'] !== ''
                    ? (int) $ov['pozicija_radova_id']
                    : null,
            ], fn ($v) => $v !== null && $v !== '');
        }

        // Persist tip/action choices back onto draft rows for audit.
        $allRows = $draft->rows();
        foreach ($overrides as $idx => $ov) {
            if (! isset($allRows[$idx])) {
                continue;
            }
            $allRows[$idx] = array_merge($allRows[$idx], $ov);
        }
        $draft->setRows($allRows);
        $draft->save();

        try {
            $result = $proposal->propose($draft, $validated['selected'], $overrides);
        } catch (\Throwable $e) {
            Log::error('Predmer dinamika propose failed', [
                'draft_id' => $draft->id,
                'message' => $e->getMessage(),
            ]);

            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('dinamika.manage', ['project' => $project->id, 'verzija' => $result['verzija_br']])
            ->with('success', sprintf(
                'Predlog dinamike v%d: kreirano %d, povezano %d, preskočeno %d.',
                $result['verzija_br'],
                $result['created'],
                $result['linked'],
                $result['skipped']
            ));
    }

    /**
     * @param  array<string, mixed>  $b64Map
     * @return array<string, int>
     */
    private function decodeSheetGrupaMap(array $b64Map): array
    {
        $out = [];
        foreach ($b64Map as $b64 => $grupaId) {
            if ($grupaId === null || $grupaId === '') {
                continue;
            }
            $raw = strtr((string) $b64, '-_', '+/');
            $pad = strlen($raw) % 4;
            if ($pad > 0) {
                $raw .= str_repeat('=', 4 - $pad);
            }
            $key = base64_decode($raw, true);
            if ($key === false || $key === '' || ! str_contains($key, '::')) {
                continue;
            }
            $out[$key] = (int) $grupaId;
        }

        return $out;
    }
}
