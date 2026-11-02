<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ReportPhotoAttachment;
use App\Models\User;
use App\Services\AI\Vision\SitePhotoDiaryService;
use App\Services\AI\Vision\SitePhotoVisionClient;
use App\Services\GooglePhotos\GooglePhotosPicker;
use App\Support\PodizvodjacKontaktDirectoryAccess;
use App\Support\ProjectSiteAlbum;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ReportPhotoController extends Controller
{
    public function index(Request $request, Project $project)
    {
        $this->authorizePhotos($request->user(), $project);
        $weekStart = $this->weekStart($request);
        $leads = ProjectSiteAlbum::leads($project);
        $owner = ProjectSiteAlbum::owner($request->user(), $project);
        $ownAlbum = $owner && (int) $owner->id === (int) $request->user()->id;
        $leadIds = $ownAlbum
            ? [(int) $owner->id]
            : $leads->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ready = Schema::hasTable('report_photo_attachments');
        $photos = collect();
        if ($ready && $leadIds !== []) {
            $photos = ReportPhotoAttachment::query()
                ->where('project_id', $project->id)
                ->whereIn('user_id', $leadIds)
                ->with('user:id,name')
                ->latest('picked_at')
                ->get();
        }

        return view('projects.foto-izvestaj', [
            'project' => $project,
            'photos' => $photos,
            'weekStart' => $weekStart,
            'tableReady' => $ready,
            'albumOwner' => $owner,
            'albumLeads' => $leads,
            'ownAlbum' => $ownAlbum,
            'googleConnected' => $ownAlbum && filled($request->user()->google_refresh_token),
            'pickerUri' => $ownAlbum ? session('google_photos_picker.uri') : null,
            'pickerPending' => $ownAlbum
                && (int) session('google_photos_picker.project_id') === (int) $project->id
                && filled(session('google_photos_picker.id')),
            'visionEnabled' => app(SitePhotoVisionClient::class)->enabled(),
            'canManageSiteVision' => $this->canManageSiteVision($request->user()),
        ]);
    }

    public function diary(Request $request, Project $project)
    {
        $this->authorizeSiteVisionAdmin($request->user());
        abort_unless(Schema::hasTable('report_photo_attachments'), 503);

        // Dnevnik i poređenje idu hronološki po datumu sa slike (taken_at).
        $entries = ReportPhotoAttachment::query()
            ->where('project_id', $project->id)
            ->whereNotNull('ai_diary_entry')
            ->where('ai_status', 'done')
            ->orderByRaw('CASE WHEN taken_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('taken_at')
            ->orderBy('id')
            ->get();

        return view('projects.gradevinska-knjiga', [
            'project' => $project,
            'entries' => $entries,
            'visionEnabled' => app(SitePhotoVisionClient::class)->enabled(),
            'canManageSiteVision' => true,
        ]);
    }

    public function processAi(Request $request, Project $project, ReportPhotoAttachment $photo, SitePhotoDiaryService $diary)
    {
        $this->authorizeSiteVisionAdmin($request->user());
        abort_unless((int) $photo->project_id === (int) $project->id, 404);
        abort_unless(app(SitePhotoVisionClient::class)->enabled(), 503, 'SITE_VISION nije uključen.');

        try {
            $diary->process($photo, $project);
        } catch (\Throwable $e) {
            return back()->with('error', 'AI obrada nije uspela: '.$e->getMessage());
        }

        return back()->with('success', 'Slika #'.($photo->fresh()->ai_sequence).' obrađena i upisana u građevinsku knjigu / Qdrant.');
    }

    public function processAiBatch(Request $request, Project $project, SitePhotoDiaryService $diary)
    {
        $this->authorizeSiteVisionAdmin($request->user());
        abort_unless(app(SitePhotoVisionClient::class)->enabled(), 503, 'SITE_VISION nije uključen.');

        $weekStart = $this->weekStart($request);
        $onlyAttachments = $request->boolean('only_attachments', true);

        $query = ReportPhotoAttachment::query()
            ->where('project_id', $project->id)
            ->where(function ($q) {
                $q->whereNull('ai_status')->orWhere('ai_status', 'failed');
            })
            ->orderByRaw('CASE WHEN taken_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('taken_at')
            ->orderBy('id');
        if (ProjectSiteAlbum::canFillAlbum($request->user(), $project)) {
            $query->where('user_id', $request->user()->id);
        } else {
            $leadIds = ProjectSiteAlbum::leads($project)->pluck('id')->all();
            if ($leadIds === []) {
                return back()->with('error', 'Na projektu nema rukovodioca radova na gradilištu.');
            }
            $query->whereIn('user_id', $leadIds);
        }

        if ($onlyAttachments) {
            $query->where('is_report_attachment', true)
                ->whereDate('week_start', $weekStart);
        }

        $photos = $query->limit(30)->get();
        if ($photos->isEmpty()) {
            return back()->with('error', 'Nema slika za AI obradu (prilozi ove nedelje bez opisa).');
        }

        $ok = 0;
        $fail = 0;
        foreach ($photos as $photo) {
            try {
                $diary->process($photo, $project);
                $ok++;
            } catch (\Throwable) {
                $fail++;
            }
        }

        return back()->with(
            $fail > 0 && $ok === 0 ? 'error' : 'success',
            "AI obrada: {$ok} uspešno".($fail > 0 ? ", {$fail} neuspešno" : '').'.'
        );
    }

    public function start(Request $request, Project $project, GooglePhotosPicker $picker)
    {
        $this->authorizePhotos($request->user(), $project);
        abort_unless(
            ProjectSiteAlbum::canFillAlbum($request->user(), $project),
            403,
            'Album puni rukovodilac radova na gradilištu AG (nalog mora biti na matrici projekta ili imati tu ulogu).'
        );
        abort_unless(Schema::hasTable('report_photo_attachments'), 503, 'Tabela za slike još nije uključena. Pokrenite migraciju.');

        try {
            $session = $picker->createSession($request->user());
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        session([
            'google_photos_picker' => [
                'id' => $session['id'],
                'uri' => $session['pickerUri'],
                'project_id' => $project->id,
            ],
        ]);

        return redirect()
            ->route('projects.foto-izvestaj', ['project' => $project, 'week' => $this->weekStart($request)])
            ->with('success', 'Google Photos je spreman. U prozoru izaberite album i slike.');
    }

    public function poll(Request $request, Project $project, GooglePhotosPicker $picker)
    {
        $this->authorizePhotos($request->user(), $project);
        $stored = session('google_photos_picker');
        $sessionId = is_array($stored) ? (string) ($stored['id'] ?? '') : '';
        if ($sessionId === '' || (int) ($stored['project_id'] ?? 0) !== (int) $project->id) {
            return response()->json(['pending' => false, 'done' => false]);
        }

        try {
            if (! $picker->mediaItemsReady($request->user(), $sessionId)) {
                return response()->json(['pending' => true, 'done' => false]);
            }
            $count = $picker->importPicked($request->user(), $project, $sessionId);
        } catch (\Throwable $e) {
            session()->forget('google_photos_picker');

            return response()->json(['pending' => false, 'done' => false, 'error' => $e->getMessage()], 422);
        }

        session()->forget('google_photos_picker');

        return response()->json(['pending' => false, 'done' => true, 'count' => $count]);
    }

    public function toggle(Request $request, Project $project, ReportPhotoAttachment $photo)
    {
        $this->authorizePhotos($request->user(), $project);
        abort_unless((int) $photo->project_id === (int) $project->id, 404);
        $allowed = (int) $photo->user_id === (int) $request->user()->id
            || ProjectSiteAlbum::canFillAlbum($request->user(), $project)
            || ProjectSiteAlbum::leads($project)->contains(fn ($u) => (int) $u->id === (int) $photo->user_id);
        abort_unless($allowed, 403);

        $weekStart = $this->weekStart($request);
        $on = ! $photo->is_report_attachment || $photo->week_start?->toDateString() !== $weekStart;
        $photo->update([
            'is_report_attachment' => $on,
            'week_start' => $on ? $weekStart : $photo->week_start,
        ]);

        return back()->with('success', $on
            ? 'Slika je prilog izveštaja za nedelju od '.$weekStart.'.'
            : 'Slika je skinuta sa izveštaja.');
    }

    public function image(Request $request, Project $project, ReportPhotoAttachment $photo)
    {
        abort_unless($request->user(), 403);
        abort_unless((int) $photo->project_id === (int) $project->id, 404);
        $owner = (int) $photo->user_id === (int) $request->user()->id;
        $reviewer = $photo->is_report_attachment
            && \App\Support\ProjectFotodokumentacijaAccess::canView($request->user(), $project);
        abort_unless($owner || $reviewer || $request->user()->hasAnyRole(['admin', 'superadmin']), 403);
        abort_unless($photo->disk_path && Storage::disk('local')->exists($photo->disk_path), 404);

        return Storage::disk('local')->response($photo->disk_path);
    }

    private function authorizePhotos(?User $user, ?Project $project = null): void
    {
        abort_unless($user, 403);
        if ($project && (
            ProjectSiteAlbum::canFillAlbum($user, $project)
            || ProjectFotodokumentacijaAccess::canReview($user, $project)
        )) {
            return;
        }
        $roles = array_merge(
            ['admin', 'superadmin'],
            PodizvodjacKontaktDirectoryAccess::AG_SITE_LEAD_ROLES
        );
        abort_unless(
            $user->hasAnyRole($roles) || ($project && ProjectSiteAlbum::isLeadOnProject($user, $project)),
            403,
            'Pregled albuma je za rukovodioca radova na gradilištu AG.'
        );
    }

    /** AI obrada i građevinska knjiga — za sada samo admin. */
    private function canManageSiteVision(?User $user): bool
    {
        return (bool) ($user && $user->hasAnyRole(['admin', 'superadmin']));
    }

    private function authorizeSiteVisionAdmin(?User $user): void
    {
        abort_unless($this->canManageSiteVision($user), 403, 'AI / građevinska knjiga je za sada samo za admin.');
    }

    private function weekStart(Request $request): string
    {
        $raw = (string) $request->input('week', Carbon::now()->toDateString());
        try {
            return Carbon::parse($raw)->startOfWeek(Carbon::MONDAY)->toDateString();
        } catch (\Throwable) {
            return Carbon::now()->startOfWeek(Carbon::MONDAY)->toDateString();
        }
    }
}
