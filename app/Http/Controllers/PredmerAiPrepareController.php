<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Project;
use App\Services\Predmer\PredmerDriveUploadService;
use App\Services\Predmer\PredmerPrepareForAiService;
use Illuminate\Http\Request;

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

        return view('dinamika.predmer-prepare', compact('project', 'driveStatus', 'sheetCatalog', 'grupeRadova'));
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
        $driveStatus = $project->tender ? $driveUpload->driveStatus($project->tender) : null;
        $sheetCatalog = $project->tender
            ? $service->discoverSheets($project)
            : ['entries' => [], 'grouped_by_sheet' => []];
        $grupeRadova = GrupaRadova::query()->orderBy('sifra')->orderBy('naziv')->get(['id', 'sifra', 'naziv']);

        $validated = $request->validate([
            'sheets' => 'nullable|array',
            'sheets.*' => 'string|max:500',
            'sheet_grupa_b64' => 'nullable|array',
            'sheet_grupa_b64.*' => 'nullable|integer|exists:grupa_radovas,id',
        ]);
        $selectedSheets = array_values(array_filter($validated['sheets'] ?? []));
        $sheetGrupaMap = $this->decodeSheetGrupaMap($validated['sheet_grupa_b64'] ?? []);

        try {
            $payload = $service->prepare(
                $project,
                $request->boolean('run_ai', true),
                $selectedSheets !== [] ? $selectedSheets : null,
                $sheetGrupaMap
            );
        } catch (\Throwable $e) {
            return redirect()
                ->route('dinamika.predmer-prepare', $project)
                ->with('error', $e->getMessage());
        }
        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return view('dinamika.predmer-prepare', compact('project', 'payload', 'driveStatus', 'sheetCatalog', 'grupeRadova'));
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
