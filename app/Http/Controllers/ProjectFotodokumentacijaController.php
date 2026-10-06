<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ReportPhotoAttachment;
use App\Support\ProjectFotodokumentacijaAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ProjectFotodokumentacijaController extends Controller
{
    public function show(Request $request, Project $project)
    {
        abort_unless(ProjectFotodokumentacijaAccess::canView($request->user(), $project), 403);
        $ready = Schema::hasTable('report_photo_attachments');
        $photos = collect();
        if ($ready) {
            $photos = ReportPhotoAttachment::query()
                ->where('project_id', $project->id)
                ->where('is_report_attachment', true)
                ->with('user:id,name')
                ->orderByDesc('picked_at')
                ->get()
                ->groupBy(fn (ReportPhotoAttachment $photo) => $photo->user?->name ?: 'Korisnik');
        }

        return view('projects.fotodokumentacija', [
            'project' => $project,
            'groups' => $photos,
            'tableReady' => $ready,
            'canAdd' => ProjectFotodokumentacijaAccess::canAdd($request->user(), $project),
            'hasTakenAt' => $ready && Schema::hasColumn('report_photo_attachments', 'taken_at'),
        ]);
    }
}
