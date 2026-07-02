<?php

namespace App\Http\Controllers;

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

        return view('dinamika.predmer-prepare', compact('project', 'driveStatus', 'sheetCatalog'));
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

    public function run(Request $request, Project $project, PredmerPrepareForAiService $service, PredmerDriveUploadService $driveUpload)
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'superadmin']), 403);
        $project->load('tender');
        $driveStatus = $project->tender ? $driveUpload->driveStatus($project->tender) : null;
        $sheetCatalog = $project->tender
            ? $service->discoverSheets($project)
            : ['entries' => [], 'grouped_by_sheet' => []];

        $validated = $request->validate([
            'sheets' => 'nullable|array',
            'sheets.*' => 'string|max:500',
        ]);
        $selectedSheets = array_values(array_filter($validated['sheets'] ?? []));

        try {
            $payload = $service->prepare(
                $project,
                $request->boolean('run_ai', true),
                $selectedSheets !== [] ? $selectedSheets : null
            );
        } catch (\Throwable $e) {
            return redirect()
                ->route('dinamika.predmer-prepare', $project)
                ->with('error', $e->getMessage());
        }
        if ($request->wantsJson()) {
            return response()->json($payload);
        }

        return view('dinamika.predmer-prepare', compact('project', 'payload', 'driveStatus', 'sheetCatalog'));
    }
}
