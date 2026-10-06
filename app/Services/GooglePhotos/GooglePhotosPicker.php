<?php

namespace App\Services\GooglePhotos;

use App\Models\Project;
use App\Models\ReportPhotoAttachment;
use App\Models\User;
use App\Models\UserPhoto;
use App\Models\UserPhotoAlbum;
use Google\Client as GoogleClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class GooglePhotosPicker
{
    public const SCOPE = 'https://www.googleapis.com/auth/photospicker.mediaitems.readonly';

    public function accessToken(User $user): string
    {
        if (! filled($user->google_refresh_token)) {
            throw new RuntimeException('Google nalog nije povezan. Povežite ga u profilu i odobrite Photos.');
        }

        $client = new GoogleClient();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setRedirectUri(config('services.google.redirect'));
        $client->setAccessType('offline');
        $client->addScope(self::SCOPE);
        $client->refreshToken($user->google_refresh_token);

        $token = $client->getAccessToken();
        $access = is_array($token) ? ($token['access_token'] ?? null) : null;
        if (! is_string($access) || $access === '') {
            throw new RuntimeException('Google nalog treba ponovo povezati i odobriti pregled slika.');
        }

        if (! empty($token['expires_in'])) {
            $user->forceFill([
                'google_access_token' => $access,
                'google_token_expires_at' => now()->addSeconds((int) $token['expires_in']),
            ])->save();
        }

        return $access;
    }

    /**
     * @return array{id:string,pickerUri:string}
     */
    public function createSession(User $user): array
    {
        $response = Http::withToken($this->accessToken($user))
            ->acceptJson()
            ->timeout(20)
            ->post('https://photospicker.googleapis.com/v1/sessions', []);

        if ($response->failed()) {
            throw new RuntimeException($this->apiError($response->json(), $response->body()));
        }

        $id = (string) $response->json('id');
        $uri = (string) $response->json('pickerUri');
        if ($id === '' || $uri === '') {
            throw new RuntimeException('Google Photos nije vratio sesiju za izbor slika.');
        }

        return ['id' => $id, 'pickerUri' => $uri];
    }

    public function mediaItemsReady(User $user, string $sessionId): bool
    {
        $response = Http::withToken($this->accessToken($user))
            ->acceptJson()
            ->timeout(20)
            ->get('https://photospicker.googleapis.com/v1/sessions/'.rawurlencode($sessionId));

        if ($response->failed()) {
            throw new RuntimeException($this->apiError($response->json(), $response->body()));
        }

        return (bool) $response->json('mediaItemsSet');
    }

    public function importPicked(User $user, Project $project, string $sessionId): int
    {
        return $this->walkSession($user, $sessionId, function (string $token, array $item) use ($user, $project): bool {
            return $this->storeItem($user, $project, $token, $item);
        });
    }

    public function importAlbum(User $user, UserPhotoAlbum $album, string $sessionId): int
    {
        return $this->walkSession($user, $sessionId, function (string $token, array $item) use ($user, $album): bool {
            return $this->storeAlbumItem($user, $album, $token, $item);
        });
    }

    /**
     * @param  callable(string, array<string, mixed>): bool  $store
     */
    private function walkSession(User $user, string $sessionId, callable $store): int
    {
        $token = $this->accessToken($user);
        $imported = 0;
        $pageToken = null;

        do {
            $query = ['sessionId' => $sessionId, 'pageSize' => 50];
            if ($pageToken) {
                $query['pageToken'] = $pageToken;
            }
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(30)
                ->get('https://photospicker.googleapis.com/v1/mediaItems', $query);

            if ($response->failed()) {
                throw new RuntimeException($this->apiError($response->json(), $response->body()));
            }

            foreach ($response->json('mediaItems') ?? [] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                if ($store($token, $item)) {
                    $imported++;
                }
            }

            $pageToken = $response->json('nextPageToken');
        } while (is_string($pageToken) && $pageToken !== '');

        return $imported;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function storeItem(User $user, Project $project, string $token, array $item): bool
    {
        $type = strtoupper((string) ($item['type'] ?? ''));
        if ($type !== '' && $type !== 'PHOTO' && $type !== 'TYPE_UNSPECIFIED') {
            return false;
        }

        $mediaId = (string) ($item['id'] ?? '');
        $file = is_array($item['mediaFile'] ?? null) ? $item['mediaFile'] : [];
        $baseUrl = (string) ($file['baseUrl'] ?? '');
        if ($mediaId === '' || $baseUrl === '') {
            return false;
        }

        $existing = ReportPhotoAttachment::query()
            ->where('user_id', $user->id)
            ->where('project_id', $project->id)
            ->where('google_media_id', $mediaId)
            ->first();
        if ($existing && $existing->disk_path && Storage::disk('local')->exists($existing->disk_path)) {
            return false;
        }

        $binary = Http::withToken($token)->timeout(60)->get($baseUrl.'=w1600-h1600');
        if ($binary->failed() || $binary->body() === '') {
            return false;
        }

        $mime = (string) ($file['mimeType'] ?? $binary->header('Content-Type') ?? 'image/jpeg');
        $ext = str_contains($mime, 'png') ? 'png' : 'jpg';
        $path = 'report-photos/'.$project->id.'/'.$user->id.'/'.substr(sha1($mediaId), 0, 24).'.'.$ext;
        Storage::disk('local')->put($path, $binary->body());

        ReportPhotoAttachment::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'project_id' => $project->id,
                'google_media_id' => $mediaId,
            ],
            [
                'filename' => mb_substr((string) ($file['filename'] ?? 'slika.'.$ext), 0, 255),
                'mime' => mb_substr($mime, 0, 120),
                'disk_path' => $path,
                'picked_at' => now(),
            ]
        );

        return true;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function storeAlbumItem(User $user, UserPhotoAlbum $album, string $token, array $item): bool
    {
        $type = strtoupper((string) ($item['type'] ?? ''));
        if ($type !== '' && $type !== 'PHOTO' && $type !== 'TYPE_UNSPECIFIED') {
            return false;
        }

        $mediaId = (string) ($item['id'] ?? '');
        $file = is_array($item['mediaFile'] ?? null) ? $item['mediaFile'] : [];
        $baseUrl = (string) ($file['baseUrl'] ?? '');
        if ($mediaId === '' || $baseUrl === '') {
            return false;
        }

        $existing = UserPhoto::query()
            ->where('album_id', $album->id)
            ->where('google_media_id', $mediaId)
            ->first();
        if ($existing && $existing->disk_path && Storage::disk('local')->exists($existing->disk_path)) {
            return false;
        }

        $binary = Http::withToken($token)->timeout(60)->get($baseUrl.'=w1600-h1600');
        if ($binary->failed() || $binary->body() === '') {
            return false;
        }

        $mime = (string) ($file['mimeType'] ?? $binary->header('Content-Type') ?? 'image/jpeg');
        $ext = str_contains($mime, 'png') ? 'png' : 'jpg';
        $path = 'user-photos/'.$user->id.'/'.$album->id.'/'.substr(sha1($mediaId), 0, 24).'.'.$ext;
        Storage::disk('local')->put($path, $binary->body());

        UserPhoto::query()->updateOrCreate(
            [
                'album_id' => $album->id,
                'google_media_id' => $mediaId,
            ],
            [
                'user_id' => $user->id,
                'filename' => mb_substr((string) ($file['filename'] ?? 'slika.'.$ext), 0, 255),
                'mime' => mb_substr($mime, 0, 120),
                'disk_path' => $path,
                'picked_at' => now(),
            ]
        );

        return true;
    }

    private function apiError(mixed $json, string $body): string
    {
        $message = is_array($json) ? (string) ($json['error']['message'] ?? '') : '';
        $text = mb_strtolower($message.' '.$body);
        if (str_contains($text, 'insufficient') || str_contains($text, 'scope') || str_contains($text, 'permission')) {
            return 'Google nalog nema dozvolu za Photos. U profilu ponovo povežite nalog i odobrite pregled slika.';
        }
        if (str_contains($text, 'has not been used') || str_contains($text, 'photos picker api')) {
            return 'Na Google nalogu aplikacije nije uključen Photos Picker API.';
        }
        if ($message !== '') {
            return $message;
        }

        return 'Google Photos trenutno nije dostupan.';
    }
}
