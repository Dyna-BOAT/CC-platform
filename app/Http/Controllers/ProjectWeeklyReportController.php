<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\ProjectWeeklyReportDocxExporter;
use App\Services\ProjectWeeklyReportDriveArchive;
use App\Services\ProjectWeeklyReportService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProjectWeeklyReportController extends Controller
{
    private function filterParams(Request $request): array
    {
        $weekInput = $request->input('week', Carbon::now()->format('Y-m-d'));
        $ref = Carbon::parse($weekInput);
        $weekStart = $ref->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
        $weekEnd = $ref->copy()->endOfWeek(Carbon::SUNDAY)->toDateString();

        return [
            'week_start' => $weekStart,
            'week_end' => $weekEnd,
            'week' => $weekStart,
            'verzija' => $request->integer('verzija') ?: null,
            'date_mode' => $request->input('date_mode', 'either'),
            'status' => $request->input('status', []),
            'labels' => $request->input('labels', []),
        ];
    }

    public function show(Request $request, Project $project, ProjectWeeklyReportService $service): View
    {
        abort_unless($request->user(), 403);

        $filters = $this->filterParams($request);
        $loadError = null;

        try {
            $payload = $service->build($project, $filters);
        } catch (\Throwable $e) {
            $loadError = $e->getMessage();
            $payload = $service->emptyPayload($project, $filters);
        }

        $viewData = [
            'project' => $project,
            'payload' => $payload,
            'statusOptions' => ProjectWeeklyReportService::STATUS_OPTIONS,
            'labelOptions' => ProjectWeeklyReportService::LABEL_OPTIONS,
            'weekStart' => $filters['week_start'],
            'weekEnd' => $filters['week_end'],
            'selectedStatus' => $payload['filters']['status'] ?? [],
            'selectedLabels' => $payload['filters']['labels'] ?? [],
            'dateMode' => $payload['date_mode'] ?? 'either',
            'verzija' => $payload['verzija'] ?? 0,
            'reportsTableReady' => \Illuminate\Support\Facades\Schema::hasTable('project_weekly_reports'),
            'percentEditReady' => \Illuminate\Support\Facades\Schema::hasTable('project_weekly_reports')
                && \Illuminate\Support\Facades\Schema::hasColumn('project_weekly_reports', 'percent_overrides'),
            'loadError' => $loadError,
        ];

        try {
            return view('projects.nedeljni-izvestaj', $viewData);
        } catch (\Throwable $e) {
            return view('projects.nedeljni-izvestaj-simple', array_merge($viewData, [
                'loadError' => trim(($loadError ? $loadError.' | ' : '').'Prikaz: '.$e->getMessage()),
            ]));
        }
    }

    public function save(Request $request, Project $project, ProjectWeeklyReportService $service): RedirectResponse
    {
        abort_unless($request->user(), 403);

        $validated = $request->validate([
            'week' => 'required|date',
            'rezime_nedelje' => 'nullable|string|max:20000',
            'vreme_uslovi' => 'nullable|string|max:20000',
            'odstupanja' => 'nullable|string|max:20000',
            'bznr_kvalitet' => 'nullable|string|max:20000',
            'plan_naredne_nedelje' => 'nullable|string|max:20000',
        ]);

        $ref = Carbon::parse($validated['week']);
        $weekStart = $ref->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $ref->copy()->endOfWeek(Carbon::SUNDAY);

        $service->saveManualFields($project, $weekStart, $weekEnd, [
            'rezime_nedelje' => $validated['rezime_nedelje'] ?? null,
            'vreme_uslovi' => $validated['vreme_uslovi'] ?? null,
            'odstupanja' => $validated['odstupanja'] ?? null,
            'bznr_kvalitet' => $validated['bznr_kvalitet'] ?? null,
            'plan_naredne_nedelje' => $validated['plan_naredne_nedelje'] ?? null,
        ], $request->user()->id);

        return redirect()
            ->route('projects.nedeljni-izvestaj', array_merge(['project' => $project->id], $request->only([
                'week', 'verzija', 'date_mode', 'status', 'labels',
            ])))
            ->with('success', 'Tekstualna polja izveštaja su sačuvana.');
    }

    public function savePercents(Request $request, Project $project, ProjectWeeklyReportService $service): RedirectResponse
    {
        abort_unless($request->user(), 403);

        $validated = $request->validate([
            'week' => 'required|date',
            'percent_overrides' => 'nullable|array',
            'percent_overrides.stavke' => 'nullable|array',
            'percent_overrides.summary' => 'nullable|array',
        ]);

        $ref = Carbon::parse($validated['week']);
        $weekStart = $ref->copy()->startOfWeek(Carbon::MONDAY);
        $weekEnd = $ref->copy()->endOfWeek(Carbon::SUNDAY);

        try {
            $service->savePercentOverrides(
                $project,
                $weekStart,
                $weekEnd,
                $validated['percent_overrides'] ?? [],
                $request->user()->id
            );
        } catch (\Throwable $e) {
            return redirect()
                ->route('projects.nedeljni-izvestaj', array_merge(['project' => $project->id], $request->only([
                    'week', 'verzija', 'date_mode', 'status', 'labels',
                ])))
                ->with('error', 'Čuvanje procenata nije uspelo: '.$e->getMessage());
        }

        return redirect()
            ->route('projects.nedeljni-izvestaj', array_merge(['project' => $project->id], $request->only([
                'week', 'verzija', 'date_mode', 'status', 'labels',
            ])))
            ->with('success', 'Procenti izveštaja su sačuvani (ručne izmene).');
    }

    public function exportDocx(
        Request $request,
        Project $project,
        ProjectWeeklyReportService $service,
        ProjectWeeklyReportDocxExporter $exporter
    ): BinaryFileResponse|RedirectResponse {
        abort_unless($request->user(), 403);

        $filters = $this->filterParams($request);
        $payload = $service->build($project, $filters);

        try {
            $path = $exporter->exportToTempFile($payload);
        } catch (\Throwable $e) {
            return redirect()
                ->route('projects.nedeljni-izvestaj', array_merge(['project' => $project->id], $request->query()))
                ->with('error', 'Greška pri generisanju DOCX: '.$e->getMessage());
        }

        $downloadName = 'Nedeljni_izvestaj_'
            .str($project->name)->slug('_')
            .'_'.$filters['week_start'].'.docx';

        return response()->download($path, $downloadName)->deleteFileAfterSend(true);
    }

    public function archiveToDrive(
        Request $request,
        Project $project,
        ProjectWeeklyReportService $service,
        ProjectWeeklyReportDocxExporter $exporter,
        ProjectWeeklyReportDriveArchive $archive
    ): RedirectResponse {
        abort_unless($request->user(), 403);

        $filters = $this->filterParams($request);
        $payload = $service->build($project, $filters);

        $ref = Carbon::parse($filters['week_start']);
        $report = $service->saveManualFields(
            $project,
            $ref->copy()->startOfWeek(Carbon::MONDAY),
            $ref->copy()->endOfWeek(Carbon::SUNDAY),
            $payload['manual'] ?? [],
            $request->user()->id
        );

        try {
            $path = $exporter->exportToTempFile($payload);
        } catch (\Throwable $e) {
            return redirect()
                ->route('projects.nedeljni-izvestaj', array_merge(['project' => $project->id], $request->query()))
                ->with('error', 'Greška pri generisanju DOCX: '.$e->getMessage());
        }

        $result = $archive->archive($project, $path, $report);
        @unlink($path);

        if (! $result['ok']) {
            return redirect()
                ->route('projects.nedeljni-izvestaj', array_merge(['project' => $project->id], $request->query()))
                ->with('error', 'Drive arhiva nije uspela: '.($result['error'] ?? 'nepoznata greška'));
        }

        $service->recordDrivePath($report, $result['path']);

        return redirect()
            ->route('projects.nedeljni-izvestaj', array_merge(['project' => $project->id], $request->query()))
            ->with('success', 'Izveštaj je sačuvan na Drive: '.$result['path']);
    }
}
