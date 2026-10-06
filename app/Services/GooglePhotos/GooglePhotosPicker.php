<?php

namespace App\Services\GooglePhotos;

use App\Models\Project;
use App\Models\ReportPhotoAttachment;
use App\Models\User;
use App\Models\UserPhoto;
use App\Models\UserPhotoAlbum;
use Google\Client as GoogleClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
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
        $token = $client->fetchAccessTokenWithRefreshToken($user->google_refresh_token);
        $access = is_array($token) ? ($token['access_token'] ?? null) : null;
        if (! is_string($access) || $access === '') {
            throw new RuntimeException('Google nalog treba ponovo povezati i odobriti pregled slika.');
        }

        $scope = (string) ($token['scope'] ?? $this->scopesForAccessToken($access));
        if (! str_contains($scope, 'photospicker')) {
            throw new RuntimeException('Povezani nalog ima samo Gmail. Kliknite Poveži Google nalog i na Google ekranu odobrite pregled slika.');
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
     * yes = token već ima Photos, no = nema ili je nevažeći, unknown = provera nije uspela.
     */
    public function photosGrantState(User $user): string
    {
        if (! filled($user->google_refresh_token)) {
            return 'no';
        }

        try {
            $client = new GoogleClient();
            $client->setClientId(config('services.google.client_id'));
            $client->setClientSecret(config('services.google.client_secret'));
            $token = $client->fetchAccessTokenWithRefreshToken($user->google_refresh_token);
        } catch (\Throwable) {
            return 'unknown';
        }

        $access = is_array($token) ? ($token['access_token'] ?? null) : null;
        if (! is_string($access) || $access === '') {
            return 'no';
        }

        $scope = (string) ($token['scope'] ?? '');
        if ($scope === '') {
            $scope = $this->scopesForAccessToken($access);
        }
        if ($scope === '') {
            return 'unknown';
        }

        return str_contains($scope, 'photospicker') ? 'yes' : 'no';
    }

    private function scopesForAccessToken(string $access): string
    {
        try {
            $info = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
                'access_token' => $access,
            ]);
        } catch (\Throwable) {
            return '';
        }

        if ($info->failed()) {
            return '';
        }

        return (string) $info->json('scope');
    }

    /**
     * @return array{id:string,pickerUri:string}
     */
    public function createSession(User $user): array
    {
        $token = $this->accessToken($user);
        $response = Http::withToken($token)
            ->acceptJson()
            ->withBody('{}', 'application/json')
            ->timeout(20)
            ->post('https://photospicker.googleapis.com/v1/sessions');

        if ($response->failed()) {
            throw new RuntimeException($this->apiError($response->json(), $response->body()));
        }

        $id = (string) $response->json('id');
        $uri = (string) $response->json('pickerUri');
        if ($id === '' || $uri === '') {
            throw new RuntimeException('Google Photos nije vratio sesiju za izbor slika.');
        }

        $email = $this->googleAccountEmail($token);
        if ($email) {
            $uri = 'https://accounts.google.com/AccountChooser?Email='.rawurlencode($email)
                .'&continue='.rawurlencode($uri);
        }

        return ['id' => $id, 'pickerUri' => $uri];
    }

    private function googleAccountEmail(string $accessToken): ?string
    {
        try {
            $info = Http::withToken($accessToken)
                ->acceptJson()
                ->timeout(10)
                ->get('https://www.googleapis.com/oauth2/v2/userinfo');
        } catch (\Throwable) {
            return null;
        }
        if ($info->failed()) {
            return null;
        }
        $email = $info->json('email');

        return is_string($email) && $email !== '' ? $email : null;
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
            $this->storeTakenAt($existing, $this->resolveTakenAt($item, $existing->disk_path));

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
            $this->withTakenAt([
                'filename' => mb_substr((string) ($file['filename'] ?? 'slika.'.$ext), 0, 255),
                'mime' => mb_substr($mime, 0, 120),
                'disk_path' => $path,
                'picked_at' => now(),
            ], $this->resolveTakenAt($item, $path), 'report_photo_attachments')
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
            $this->storeTakenAt($existing, $this->resolveTakenAt($item, $existing->disk_path));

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
            $this->withTakenAt([
                'user_id' => $user->id,
                'filename' => mb_substr((string) ($file['filename'] ?? 'slika.'.$ext), 0, 255),
                'mime' => mb_substr($mime, 0, 120),
                'disk_path' => $path,
                'picked_at' => now(),
            ], $this->resolveTakenAt($item, $path), 'user_photos')
        );

        return true;
    }

    public function takenAtFromDisk(?string $diskPath): ?Carbon
    {
        $raw = $this->exifTakenAt($diskPath);

        return $raw ? Carbon::parse($raw) : null;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function resolveTakenAt(array $item, ?string $diskPath): ?string
    {
        $exif = $this->exifTakenAt($diskPath);
        if ($exif) {
            return $exif;
        }
        $raw = (string) ($item['createTime'] ?? '');
        if ($raw === '') {
            return null;
        }
        try {
            return Carbon::parse($raw)->toDateTimeString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function exifTakenAt(?string $diskPath): ?string
    {
        if (! $diskPath || ! function_exists('exif_read_data') || ! Storage::disk('local')->exists($diskPath)) {
            return null;
        }
        $absolute = Storage::disk('local')->path($diskPath);
        $exif = @exif_read_data($absolute, 'EXIF');
        if (! is_array($exif)) {
            return null;
        }
        $raw = $exif['DateTimeOriginal'] ?? $exif['DateTimeDigitized'] ?? null;
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y:m:d H:i:s', trim($raw))->toDateTimeString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function withTakenAt(array $attributes, ?string $takenAt, string $table): array
    {
        if ($takenAt && Schema::hasColumn($table, 'taken_at')) {
            $attributes['taken_at'] = $takenAt;
        }

        return $attributes;
    }

    private function storeTakenAt(ReportPhotoAttachment|UserPhoto $photo, ?string $takenAt): void
    {
        if (! $takenAt || $photo->taken_at) {
            return;
        }
        $table = $photo->getTable();
        if (! Schema::hasColumn($table, 'taken_at')) {
            return;
        }
        $photo->forceFill(['taken_at' => $takenAt])->save();
    }

    private function apiError(mixed $json, string $body): string
    {
        $message = is_array($json) ? (string) ($json['error']['message'] ?? '') : '';
        $text = mb_strtolower($message.' '.$body);
        if (
            str_contains($text, 'has not been used')
            || str_contains($text, 'is disabled')
            || str_contains($text, 'enable it by visiting')
            || str_contains($text, 'photospicker.googleapis.com')
        ) {
            return 'Photos Picker API nije uključen na Google Cloud projektu aplikacije. Uključite ga, sačekajte par minuta, pa ponovo povežite nalog.';
        }
        if (str_contains($text, 'insufficient') || str_contains($text, 'scope')) {
            return 'Povezani nalog ima samo Gmail. Kliknite Poveži Google nalog i na Google ekranu odobrite pregled slika.';
        }
        if ($message !== '') {
            return $message;
        }

        return 'Google Photos trenutno nije dostupan.';
    }
}
