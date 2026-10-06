<?php

namespace App\Http\Controllers;

use App\Models\UserPhoto;
use App\Models\UserPhotoAlbum;
use App\Services\GooglePhotos\GooglePhotosPicker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class UserPhotoAlbumController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $ready = Schema::hasTable('user_photo_albums');
        $albums = collect();
        if ($ready) {
            $albums = UserPhotoAlbum::query()
                ->where('user_id', $user->id)
                ->with('cover')
                ->withCount('photos')
                ->latest()
                ->get();
        }

        return view('photos.index', [
            'albums' => $albums,
            'tableReady' => $ready,
            'googleConnected' => filled($user->google_refresh_token),
            'pickerUri' => session('google_user_photos.uri'),
            'pickerPending' => filled(session('google_user_photos.id')),
            'pendingTitle' => (string) session('google_user_photos.title', ''),
        ]);
    }

    public function show(Request $request, UserPhotoAlbum $album)
    {
        abort_unless((int) $album->user_id === (int) $request->user()->id, 403);
        $album->load(['photos' => fn ($query) => $query->oldest()]);

        return view('photos.show', [
            'album' => $album,
        ]);
    }

    public function start(Request $request, GooglePhotosPicker $picker)
    {
        abort_unless(Schema::hasTable('user_photo_albums'), 503, 'Albumi još nisu uključeni. Pokrenite migraciju.');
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
            ],
        ]);

        return redirect()
            ->route('user-photos.index')
            ->with('success', 'Google Photos je spreman. U prozoru izaberite album i slike.');
    }

    public function poll(Request $request, GooglePhotosPicker $picker)
    {
        $stored = session('google_user_photos');
        $sessionId = is_array($stored) ? (string) ($stored['id'] ?? '') : '';
        $title = is_array($stored) ? trim((string) ($stored['title'] ?? '')) : '';
        if ($sessionId === '' || $title === '') {
            return response()->json(['pending' => false, 'done' => false]);
        }

        $album = null;
        try {
            if (! $picker->mediaItemsReady($request->user(), $sessionId)) {
                return response()->json(['pending' => true, 'done' => false]);
            }
            $album = UserPhotoAlbum::query()->create([
                'user_id' => $request->user()->id,
                'title' => $title,
            ]);
            $count = $picker->importAlbum($request->user(), $album, $sessionId);
            if ($count === 0) {
                $album->delete();
                session()->forget('google_user_photos');

                return response()->json([
                    'pending' => false,
                    'done' => false,
                    'error' => 'U izboru nema slika. Album nije sačuvan.',
                ], 422);
            }
        } catch (\Throwable $e) {
            if ($album && $album->photos()->count() === 0) {
                $album->delete();
            }
            session()->forget('google_user_photos');

            return response()->json(['pending' => false, 'done' => false, 'error' => $e->getMessage()], 422);
        }

        session()->forget('google_user_photos');

        return response()->json([
            'pending' => false,
            'done' => true,
            'count' => $count,
            'url' => route('user-photos.show', $album),
        ]);
    }

    public function image(Request $request, UserPhotoAlbum $album, UserPhoto $photo)
    {
        abort_unless((int) $album->user_id === (int) $request->user()->id, 403);
        abort_unless((int) $photo->album_id === (int) $album->id, 404);
        abort_unless($photo->disk_path && Storage::disk('local')->exists($photo->disk_path), 404);

        return Storage::disk('local')->response($photo->disk_path);
    }
}
