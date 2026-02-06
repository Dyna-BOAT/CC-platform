<?php

namespace App\Http\Controllers;

use Google_Client;
use Google\Service\Drive as Google_Service_Drive;
use Google_Service_Gmail;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\StructureFolder;
use App\Models\Tender;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth as FacadesAuth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;

class GoogleAuthController extends Controller
{
    // ===========================
    // User Google OAuth
    // ===========================
    public function redirectUser()
    {
        $client = new Google_Client();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setRedirectUri(route('google.callbackUser'));
        $client->addScope('https://www.googleapis.com/auth/gmail.send');
        $client->setAccessType('offline'); // da dobije refresh token
        $client->setPrompt('consent');

        $userId = FacadesAuth::id();
        if ($userId) {
            $client->setState($userId);
        }

        return redirect()->away($client->createAuthUrl());
    }

    public function callbackUser(Request $request)
    {
        Log::info('google.callbackUser.request', ['query' => $request->query()]);

        $client = new Google_Client();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setRedirectUri(route('google.callbackUser'));

        $code = $request->get('code');

        if (!$code) {
            return redirect()->route('login')->with('error', 'Google auth nije uspeo: nema koda.');
        }

        try {
            $token = $client->fetchAccessTokenWithAuthCode($code);
        } catch (Exception $e) {
            Log::error('google.callbackUser.fetch_error', ['exception' => $e->getMessage()]);
            return redirect()->route('login')->with('error', 'Google auth failed during token fetch.');
        }

        if (isset($token['error'])) {
            return redirect()->route('login')->with('error', 'Google auth failed: ' . ($token['error_description'] ?? ''));
        }

        $user = FacadesAuth::user();
        if (!$user && $state = $request->get('state')) {
            $user = User::find($state);
        }

        if (!$user) {
            return redirect()->route('login')->with('error', 'Korisnik nije prijavljen.');
        }

        $user->google_access_token = $token['access_token'] ?? $user->google_access_token;
        $user->google_refresh_token = $token['refresh_token'] ?? $user->google_refresh_token;
        $user->google_token_expires_at = Carbon::now()->addSeconds($token['expires_in'] ?? 3600);
        $user->save();

        return redirect()->route('profile.edit')->with('success', 'Google nalog uspešno povezan.');
    }

    // ===========================
    // Project Google OAuth
    // ===========================
    public function authorizeProject(Project $project)
    {
        $client = new Google_Client();
        $client->setClientId($project->google_client_id);
        $client->setClientSecret($project->google_client_secret);
        $client->setRedirectUri(route('google.project.callback', $project));
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->addScope(Google_Service_Drive::DRIVE);

        return redirect()->away($client->createAuthUrl());
    }

    public function projectCallback(Request $request, Project $project)
    {
        $client = new Google_Client();
        $client->setClientId($project->google_client_id);
        $client->setClientSecret($project->google_client_secret);
        $client->setRedirectUri(route('google.project.callback', $project));

        $code = $request->query('code');
        if (!$code) {
            return redirect()->route('projects.index')->with('error', 'Autorizacija nije uspela.');
        }

        $token = $client->fetchAccessTokenWithAuthCode($code);
        if (isset($token['error'])) {
            return redirect()->route('projects.index')->with('error', $token['error_description'] ?? 'Greška pri dobijanju tokena.');
        }

        $project->google_access_token = $token['access_token'];
        $project->google_refresh_token = $token['refresh_token'] ?? $project->google_refresh_token;
        $project->google_token_expires_at = now()->addSeconds($token['expires_in'] ?? 3600);
        $project->save();

        return redirect()->route('projects.index')->with('success', 'Projekat uspešno autorizovan na Google Drive.');
    }

    // ===========================
    // Tender Google OAuth
    // ===========================
    public function authorizeTender(Tender $tender)
    {
        $client = new Google_Client();
        $client->setClientId($tender->google_client_id);
        $client->setClientSecret($tender->google_client_secret);
        $client->setRedirectUri(route('google.tender.callback', $tender));
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->addScope(Google_Service_Drive::DRIVE);

        return redirect()->away($client->createAuthUrl());
    }

    public function tenderCallback(Request $request, Tender $tender)
    {
        $client = new Google_Client();
        $client->setClientId($tender->google_client_id);
        $client->setClientSecret($tender->google_client_secret);
        $client->setRedirectUri(route('google.tender.callback', $tender));

        $code = $request->query('code');
        if (!$code) {
            return redirect()->route('tenders.index')->with('error', 'Autorizacija nije uspela.');
        }

        $token = $client->fetchAccessTokenWithAuthCode($code);
        if (isset($token['error'])) {
            return redirect()->route('tenders.index')->with('error', $token['error_description'] ?? 'Greška pri dobijanju tokena.');
        }

        $tender->google_access_token = $token['access_token'];
        $tender->google_refresh_token = $token['refresh_token'] ?? $tender->google_refresh_token;
        $tender->google_token_expires_at = now()->addSeconds($token['expires_in'] ?? 3600);
        $tender->save();

        return redirect()->route('tenders.index')->with('success', 'Tender uspešno autorizovan na Google Drive.');
    }

    // ===========================
    // Helper function for Gmail service
    // ===========================
    public static function getGmailService()
    {
        $client = new Google_Client();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setAccessType('offline');
        $client->setPrompt('consent');

        if (session('google_access_token')) {
            $client->setAccessToken([
                'access_token' => session('google_access_token'),
                'refresh_token' => session('google_refresh_token'),
            ]);
        }

        return new Google_Service_Gmail($client);
    }

    // ===========================
    // Google Drive Upload helper
    // ===========================
    public function upload(Project $project, Request $request, $uploadedFile = null, $fileName = null, $client = null, $path = null)
    {
        $currentPath = $path ?? ($request ? urldecode(Str::after($request->current_path, 'folder/')) : '');
        $client = $client ?? new Google_Client();
        $client->setClientId($project->google_client_id);
        $client->setClientSecret($project->google_client_secret);

        if (!$project->google_refresh_token) {
            abort(400, 'Google Drive nije autorizovan za ovaj projekat.');
        }

        $client->setAccessToken([
            'access_token' => $project->google_access_token ?? '',
            'refresh_token' => $project->google_refresh_token,
        ]);

        if ($client->isAccessTokenExpired()) {
            $newToken = $client->fetchAccessTokenWithRefreshToken($project->google_refresh_token);
            $project->google_access_token = $newToken['access_token'] ?? $project->google_access_token;
            $project->save();
            $client->setAccessToken($newToken);
        }

        $service = new Google_Service_Drive($client);

        $parents = [];
        if ($currentPath) {
            $folderId = self::getOrCreateFolder($service, $currentPath, $project->google_folder_id ?? 'root');
            $parents[] = $folderId;
        }

        if (!$uploadedFile && $request && $request->hasFile('file')) {
            $uploadedFile = $request->file('file');
        }

        if (!$uploadedFile) {
            abort(400, 'No file provided for upload.');
        }

        if (!$fileName) {
            $timestamp = now()->format('Ymd_His');
            $fileName = $timestamp . '_' . $uploadedFile->getClientOriginalName();
        }

        $mimeType = $uploadedFile->getMimeType();
        $content = file_get_contents($uploadedFile->getRealPath());

        $fileMetadata = new \Google\Service\Drive\DriveFile([
            'name' => $fileName,
            'parents' => $parents ?: null,
        ]);

        $file = $service->files->create(
            $fileMetadata,
            [
                'data' => $content,
                'mimeType' => $mimeType,
                'uploadType' => 'multipart',
                'fields' => 'id, webViewLink'
            ]
        );

        try {
            $permission = new \Google\Service\Drive\Permission([
                'type' => 'anyone',
                'role' => 'reader',
            ]);
            $service->permissions->create($file->id, $permission);
        } catch (\Exception $e) {
            \Log::warning('Failed to set public permission on Google Drive file: ' . $e->getMessage());
        }

        $structureFolder = StructureFolder::firstOrCreate(
            ['name' => basename($currentPath)],
            ['path' => $currentPath]
        );

        $projectFolder = ProjectFolder::firstOrCreate([
            'project_id' => $project->id,
            'folder_name' => $currentPath ?: 'root',
            'structure_folder_id' => $structureFolder->id,
            'google_folder_id' => $parents[0] ?? $project->google_folder_id,
        ]);

        $storeFile = new \App\Models\File();
        $storeFile->name = $fileName;
        $storeFile->google_file_id = $file->id;
        $storeFile->google_folder_file_id = $file->id;
        $storeFile->mime_type = $mimeType;
        $storeFile->project_fodler_id = $projectFolder->id;
        $storeFile->save();

        Cache::forget("project:{$project->id}:folder:" . ($currentPath ?: 'root'));

        if ($request && ($request->wantsJson() || $request->ajax())) {
            return [
                'id' => $file->id ?? null,
                'webViewLink' => $file->webViewLink ?? null,
            ];
        }

        return redirect()->back()->with('success', 'Fajl uspešno otpremljen.')->with('google_file', [
            'id' => $file->id ?? null,
            'webViewLink' => $file->webViewLink ?? null,
        ]);
    }

    private static function getOrCreateFolder(Google_Service_Drive $service, string $path, string $parentId = 'root')
    {
        $parts = array_filter(explode('/', trim($path, '/')));
        $currentParent = $parentId;

        foreach ($parts as $part) {
            $query = sprintf(
                "mimeType='application/vnd.google-apps.folder' and name='%s' and '%s' in parents and trashed=false",
                addslashes($part),
                $currentParent
            );

            $folders = $service->files->listFiles([
                'q' => $query,
                'spaces' => 'drive',
                'fields' => 'files(id, name)',
                'pageSize' => 1,
            ]);

            if (count($folders->files) > 0) {
                $currentParent = $folders->files[0]->id;
            } else {
                $fileMetadata = new \Google\Service\Drive\DriveFile([
                    'name' => $part,
                    'mimeType' => 'application/vnd.google-apps.folder',
                    'parents' => [$currentParent],
                ]);
                $folder = $service->files->create($fileMetadata, ['fields' => 'id']);
                $currentParent = $folder->id;
            }
        }

        return $currentParent;
    }
}
