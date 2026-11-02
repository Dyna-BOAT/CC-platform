<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ReportPhotoAttachment;
use App\Models\UserPhoto;
use App\Models\UserPhotoAlbum;
use App\Services\GooglePhotos\GooglePhotosPicker;
use App\Support\ProjectAccess;
use App\Support\ProjectFotodokumentacijaAccess;
use App\Support\ProjectSiteAlbum;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class UserPhotoAlbumController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $project = $this->openedProject($request);
        $leads = $project ? ProjectSiteAlbum::leads($project) : collect();
        $owner = ProjectSiteAlbum::owner($user, $project);
        // Sopstveni album: AG uloga ili AG na matrici projekta (oba rukovodioca smeju da pune svoj).
        $ownAlbum = ProjectSiteAlbum::canFillAlbum($user, $project);
        $ready = Schema::hasTable('user_photo_albums');
        $albums = collect();
        if ($ready) {
            if ($ownAlbum) {
                $albums = UserPhotoAlbum::query()
                    ->where('user_id', $user->id)
                    ->with('cover')
                    ->withCount('photos')
                    ->latest()
                    ->get();
            } elseif ($project && $leads->isNotEmpty()) {
                // Pregled: albumi svih rukovodilaca AG sa matrice projekta.
                $albums = UserPhotoAlbum::query()
                    ->whereIn('user_id', $leads->pluck('id')->all())
                    ->with(['cover', 'user:id,name'])
                    ->withCount('photos')
                    ->latest()
                    ->get();
            } elseif ($owner) {
                $albums = UserPhotoAlbum::query()
                    ->where('user_id', $owner->id)
                    ->with('cover')
                    ->withCount('photos')
                    ->latest()
                    ->get();
            }
        }

        return view('photos.index', [
            'albums' => $albums,
            'project' => $project,
            'albumOwner' => $owner,
            'albumLeads' => $leads,
            'ownAlbum' => $ownAlbum,
            'tableReady' => $ready,
            'googleConnected' => $ownAlbum && filled($user->google_refresh_token),
            'pickerUri' => $ownAlbum ? session('google_user_photos.uri') : null,
            'pickerPending' => $ownAlbum
                && filled(session('google_user_photos.id'))
                && ! filled(session('google_user_photos.album_id')),
            'pendingTitle' => (string) session('google_user_photos.title', ''),
        ]);
    }

    public function show(Request $request, UserPhotoAlbum $album, GooglePhotosPicker $picker)
    {
        $project = $this->openedProject($request);
        abort_unless($this->canSeeAlbum($request->user(), $album, $project), 403);
        $ownAlbum = (int) $album->user_id === (int) $request->user()->id;
        $album->load(['photos' => fn ($query) => $query->oldest()]);
        if (Schema::hasColumn('user_photos', 'taken_at')) {
            foreach ($album->photos as $photo) {
                if ($photo->taken_at) {
                    continue;
                }
                $taken = $picker->takenAtFromDisk($photo->disk_path);
                if ($taken) {
                    $photo->forceFill(['taken_at' => $taken])->save();
                }
            }
        }
        $attached = collect();
        if ($project && Schema::hasTable('report_photo_attachments')) {
            $attached = ReportPhotoAttachment::query()
                ->where('project_id', $project->id)
                ->where('user_id', $album->user_id)
                ->where('is_report_attachment', true)
                ->whereDate('week_start', $this->weekStart())
                ->pluck('google_media_id');
        }

        return view('photos.show', [
            'album' => $album,
            'project' => $project,
            'ownAlbum' => $ownAlbum,
            'attachedMediaIds' => $attached,
            'weekStart' => $this->weekStart(),
            'googleConnected' => $ownAlbum && filled($request->user()->google_refresh_token),
            'pickerUri' => $ownAlbum ? session('google_user_photos.uri') : null,
            'pickerPending' => $ownAlbum
                && (int) session('google_user_photos.album_id') === (int) $album->id
                && filled(session('google_user_photos.id')),
        ]);
    }

    public function add(Request $request, UserPhotoAlbum $album, GooglePhotosPicker $picker)
    {
        abort_unless((int) $album->user_id === (int) $request->user()->id, 403);
        abort_unless(Schema::hasTable('user_photo_albums'), 503, 'Albumi još nisu uključeni. Pokrenite migraciju.');

        try {
            $session = $picker->createSession($request->user());
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $project = $this->openedProject($request);
        session([
            'google_user_photos' => [
                'id' => $session['id'],
                'uri' => $session['pickerUri'],
                'title' => $album->title,
                'album_id' => $album->id,
                'project_id' => $project?->id,
            ],
        ]);

        return redirect()
            ->route('user-photos.show', array_filter([
                'album' => $album,
                'project_id' => $project?->id,
            ]))
            ->with('success', 'Google Photos je spreman. Izabrane slike ulaze u album „'.$album->title.'“.');
    }

    public function destroy(Request $request, UserPhotoAlbum $album)
    {
        abort_unless((int) $album->user_id === (int) $request->user()->id, 403);
        $project = $this->openedProject($request);
        $photos = $album->photos()->get();
        $keep = [];
        if (Schema::hasTable('report_photo_attachments')) {
            $paths = $photos->pluck('disk_path')->filter()->values()->all();
            if ($paths !== []) {
                $keep = ReportPhotoAttachment::query()
                    ->where('is_report_attachment', true)
                    ->whereIn('disk_path', $paths)
                    ->pluck('disk_path')
                    ->all();
            }
        }
        foreach ($photos as $photo) {
            if (! $photo->disk_path || in_array($photo->disk_path, $keep, true)) {
                continue;
            }
            if (Storage::disk('local')->exists($photo->disk_path)) {
                Storage::disk('local')->delete($photo->disk_path);
            }
        }
        $title = $album->title;
        $album->delete();

        return redirect()
            ->route('user-photos.index', $project ? ['project_id' => $project->id] : [])
            ->with('success', 'Album „'.$title.'“ je obrisan.');
    }

    public function attach(Request $request, UserPhotoAlbum $album, UserPhoto $photo)
    {
        abort_unless((int) $album->user_id === (int) $request->user()->id, 403);
        abort_unless((int) $photo->album_id === (int) $album->id, 404);
        abort_unless((int) $photo->user_id === (int) $album->user_id, 403);
        $project = $this->openedProject($request);
        abort_unless($project, 422, 'Album nije otvoren iz projekta.');
        abort_unless($this->canSeeAlbum($request->user(), $album, $project), 403);
        abort_unless(ProjectFotodokumentacijaAccess::canAdd($request->user(), $project) || (int) $album->user_id === (int) $request->user()->id, 403, 'Slike dodaju verifikovani korisnici projekta.');
        abort_unless(Schema::hasTable('report_photo_attachments'), 503, 'Prilozi još nisu uključeni. Pokrenite migraciju.');
        abort_unless($photo->disk_path && Storage::disk('local')->exists($photo->disk_path), 404);

        if (Schema::hasColumn('user_photos', 'taken_at') && ! $photo->taken_at) {
            $taken = app(GooglePhotosPicker::class)->takenAtFromDisk($photo->disk_path);
            if ($taken) {
                $photo->forceFill(['taken_at' => $taken])->save();
            }
        }

        $weekStart = $this->weekStart();
        $existing = ReportPhotoAttachment::query()
            ->where('user_id', $album->user_id)
            ->where('project_id', $project->id)
            ->where('google_media_id', $photo->google_media_id)
            ->first();
        $on = ! $existing
            || ! $existing->is_report_attachment
            || $existing->week_start?->toDateString() !== $weekStart;

        $fields = [
            'filename' => $photo->filename,
            'mime' => $photo->mime,
            'disk_path' => $photo->disk_path,
            'week_start' => $on ? $weekStart : $existing?->week_start,
            'is_report_attachment' => $on,
            'picked_at' => now(),
        ];
        if (Schema::hasColumn('report_photo_attachments', 'taken_at')) {
            $fields['taken_at'] = $photo->taken_at;
        }

        ReportPhotoAttachment::query()->updateOrCreate(
            [
                'user_id' => $album->user_id,
                'project_id' => $project->id,
                'google_media_id' => $photo->google_media_id,
            ],
            $fields
        );

        return back()->with('success', $on
            ? 'Slika je prilog projekta '.$project->name.' za nedelju od '.$weekStart.'.'
            : 'Slika je skinuta sa priloga projekta.');
    }

    public function start(Request $request, GooglePhotosPicker $picker)
    {
        abort_unless(Schema::hasTable('user_photo_albums'), 503, 'Albumi još nisu uključeni. Pokrenite migraciju.');
        $project = $this->openedProject($request);
        $user = $request->user();
        abort_unless(
            ProjectSiteAlbum::canFillAlbum($user, $project),
            403,
            'Album puni rukovodilac radova na gradilištu AG (nalog mora biti na matrici projekta ili imati tu ulogu). Ako vas ima više, svako puni svoj album sa svog naloga.'
        );
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
        ]);

        try {
            $session = $picker->createSession($request->user());
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        session([
            'google_user_photos' => [
                'id' => $session['id'],
                'uri' => $session['pickerUri'],
                'title' => trim($data['title']),
                'project_id' => $project?->id,
            ],
        ]);

        return redirect()
            ->route('user-photos.index', $project ? ['project_id' => $project->id] : [])
            ->with('success', 'Google Photos je spreman. U prozoru izaberite album i slike.');
    }

    public function poll(Request $request, GooglePhotosPicker $picker)
    {
        $stored = session('google_user_photos');
        $sessionId = is_array($stored) ? (string) ($stored['id'] ?? '') : '';
        $title = is_array($stored) ? trim((string) ($stored['title'] ?? '')) : '';
        $albumId = is_array($stored) && is_numeric($stored['album_id'] ?? null) ? (int) $stored['album_id'] : 0;
        if ($sessionId === '' || ($title === '' && $albumId === 0)) {
            return response()->json(['pending' => false, 'done' => false]);
        }

        $album = null;
        $createdNow = false;
        try {
            if (! $picker->mediaItemsReady($request->user(), $sessionId)) {
                return response()->json(['pending' => true, 'done' => false]);
            }
            if ($albumId > 0) {
                $album = UserPhotoAlbum::query()
                    ->where('id', $albumId)
                    ->where('user_id', $request->user()->id)
                    ->first();
                if (! $album) {
                    session()->forget('google_user_photos');

                    return response()->json([
                        'pending' => false,
                        'done' => false,
                        'error' => 'Album više ne postoji.',
                    ], 422);
                }
            } else {
                $album = UserPhotoAlbum::query()->create([
                    'user_id' => $request->user()->id,
                    'title' => $title,
                ]);
                $createdNow = true;
            }
            $count = $picker->importAlbum($request->user(), $album, $sessionId);
            if ($count === 0) {
                if ($createdNow) {
                    $album->delete();
                }
                session()->forget('google_user_photos');

                return response()->json([
                    'pending' => false,
                    'done' => false,
                    'error' => $createdNow
                        ? 'U izboru nema slika. Album nije sačuvan.'
                        : 'U izboru nema novih slika za ovaj album.',
                ], 422);
            }
        } catch (\Throwable $e) {
            if ($createdNow && $album && $album->photos()->count() === 0) {
                $album->delete();
            }
            session()->forget('google_user_photos');

            return response()->json(['pending' => false, 'done' => false, 'error' => $e->getMessage()], 422);
        }

        $projectId = is_array($stored) ? ($stored['project_id'] ?? null) : null;
        session()->forget('google_user_photos');

        return response()->json([
            'pending' => false,
            'done' => true,
            'count' => $count,
            'url' => route('user-photos.show', array_filter([
                'album' => $album,
                'project_id' => is_numeric($projectId) ? (int) $projectId : null,
            ])),
        ]);
    }

    private function openedProject(Request $request): ?Project
    {
        $id = $request->input('project_id');
        if (! is_numeric($id) || (int) $id <= 0) {
            return null;
        }
        $project = Project::query()->find((int) $id);
        if (! $project) {
            return null;
        }
        ProjectAccess::authorize($request->user(), $project);

        return $project;
    }

    private function weekStart(): string
    {
        return Carbon::now()->startOfWeek(Carbon::MONDAY)->toDateString();
    }

    public function image(Request $request, UserPhotoAlbum $album, UserPhoto $photo)
    {
        $project = $this->openedProject($request);
        abort_unless($this->canSeeAlbum($request->user(), $album, $project), 403);
        abort_unless((int) $photo->album_id === (int) $album->id, 404);
        abort_unless($photo->disk_path && Storage::disk('local')->exists($photo->disk_path), 404);

        return Storage::disk('local')->response($photo->disk_path);
    }

    private function canSeeAlbum(?\App\Models\User $viewer, UserPhotoAlbum $album, ?Project $project): bool
    {
        if (! $viewer) {
            return false;
        }
        if ((int) $album->user_id === (int) $viewer->id) {
            return true;
        }
        if (! $project || ! ProjectFotodokumentacijaAccess::canReview($viewer, $project)) {
            return false;
        }

        return ProjectSiteAlbum::leads($project)->contains(
            fn ($u) => (int) $u->id === (int) $album->user_id
        );
    }
}
