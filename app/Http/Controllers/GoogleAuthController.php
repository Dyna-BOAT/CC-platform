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
use App\Support\UserRoleAccess;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth as FacadesAuth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class GoogleAuthController extends Controller
{
    // ======== PROJECT DRIVE AUTH ========
    public function authorizeProject(Project $project)
    {
        abort_unless(UserRoleAccess::canManageProjectAdministration(auth()->user()), 403);

        $client = new Google_Client();
        $clientId = $project->google_client_id ?: config('services.google.client_id');
        $clientSecret = $project->google_client_secret ?: config('services.google.client_secret');

        if (empty($clientId) || empty($clientSecret)) {
            return redirect()
                ->route('projects.index')
                ->with('error', 'Nisu podešeni Google OAuth podaci (client id/secret) ni na projektu ni u konfiguraciji aplikacije.');
        }

        $client->setClientId($clientId);
        $client->setClientSecret($clientSecret);
        // Callback specifičan za projekat (isti format kao ranije)
        $client->setRedirectUri(route('google.project.callback', $project));
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->addScope(Google_Service_Drive::DRIVE);

        return redirect()->away($client->createAuthUrl());
    }

    public function projectCallback(Request $request, Project $project)
    {
        abort_unless(UserRoleAccess::canManageProjectAdministration(auth()->user()), 403);

        $client = new Google_Client();
        $clientId = $project->google_client_id ?: config('services.google.client_id');
        $clientSecret = $project->google_client_secret ?: config('services.google.client_secret');

        if (empty($clientId) || empty($clientSecret)) {
            return redirect()
                ->route('projects.index')
                ->with('error', 'Nisu podešeni Google OAuth podaci (client id/secret) ni na projektu ni u konfiguraciji aplikacije.');
        }

        $client->setClientId($clientId);
        $client->setClientSecret($clientSecret);
        // Mora da bude isti redirect URI kao u authorizeProject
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

    // ======== USER GMAIL AUTH ========
    public function redirectUser()
    {
        $client = new Google_Client();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $redirect = config('services.google.redirect') ?: route('google.callbackUser');
        $client->setRedirectUri($redirect);
        // include a state to help verify callback belongs to this session
        try {
            $client->setState(session()->getId());
        } catch (hrowable $e) {
        }
        $client->addScope('https://www.googleapis.com/auth/gmail.send');
        $client->setAccessType('offline');
        $client->setPrompt('consent');

        return redirect($client->createAuthUrl());
    }

    public function callbackUser(Request $request)
    {
        $client = new Google_Client();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $redirect = config('services.google.redirect') ?: route('google.callbackUser');
        $client->setRedirectUri($redirect);

        $code = $request->get('code');
        $error = $request->get('error');

        if (! $code) {
            \Log::warning('google.callbackUser: missing code', ['query' => $request->query()]);
            if ($error) {
                $desc = $request->get('error_description') ?: $error;
                return redirect()->route('profile.edit')->with('error', 'Google auth error: ' . $desc);
            }
            return redirect()->route('profile.edit')->with('error', 'Autorizacija nije uspela (nema code).');
        }

        try {
            $token = $client->fetchAccessTokenWithAuthCode($code);
        } catch (\Exception $e) {
            \Log::error('google.callbackUser: fetch token failed', ['exception' => $e->getMessage(), 'query' => $request->query()]);
            return redirect()->route('profile.edit')->with('error', 'Greška pri komunikaciji sa Google-om.');
        }

        \Log::info('google.callbackUser token keys: ' . implode(',', array_keys($token ?? [])));

        if (isset($token['error'])) {
            \Log::warning('google.callbackUser token error', ['error' => $token['error'], 'desc' => $token['error_description'] ?? null]);
            return redirect()->route('profile.edit')->with('error', $token['error_description'] ?? $token['error']);
        }

        $user = FacadesAuth::user();
        if (! $user) {
            \Log::warning('google.callbackUser: no authenticated user', ['query' => $request->query()]);
            return redirect()->route('login')->with('error', 'Korisnik nije prijavljen.');
        }

        $user->google_access_token = $token['access_token'] ?? $user->google_access_token;
        $user->google_refresh_token = $token['refresh_token'] ?? $user->google_refresh_token;
        if (isset($token['expires_in'])) {
            $user->google_token_expires_at = Carbon::now()->addSeconds($token['expires_in']);
        }
        $user->save();

        return redirect()->route('profile.edit')->with('success', 'Google nalog uspešno povezan.');
    }


    // ======== TENDER DRIVE AUTH ========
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

     // ======== DRIVE UPLOAD ========
    public function upload(Project $project, Request $request, $uploadedFile = null, $fileName = null, $client = null, $path = null)
    {
        // Preferred: explicit folder path from form (no URL parsing)
        $explicitFolder = $request?->input('current_path_folder');
        $currentPath = $path
            ?? ($explicitFolder !== null ? trim((string) $explicitFolder, '/') : null)
            ?? ($request ? trim(urldecode(Str::after((string) $request->current_path, 'folder/')), '/') : '');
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
            if (! is_array($newToken)
                || ! empty($newToken['error'])
                || empty($newToken['access_token'])
            ) {
                $detail = is_array($newToken)
                    ? ($newToken['error_description'] ?? $newToken['error'] ?? 'nema access_token')
                    : 'neočekivan odgovor';
                abort(400, 'Google Drive token nije moguće osvežiti. Ponovo poveži Google nalog za projekat. (' . $detail . ')');
            }
            if (empty($newToken['refresh_token'])) {
                $newToken['refresh_token'] = $project->google_refresh_token;
            }
            $project->google_access_token = $newToken['access_token'];
            if (! empty($newToken['refresh_token'])) {
                $project->google_refresh_token = $newToken['refresh_token'];
            }
            $project->save();
            $client->setAccessToken($newToken);
        }

        $service = new Google_Service_Drive($client);

        $parents = [];
        if ($currentPath) {
            $folderId = $this->getOrCreateFolder($service, $currentPath, $project->google_folder_id ?? 'root');
            $parents[] = $folderId;
        }

        if (!$uploadedFile && $request) {
            if ($request->hasFile('file')) {
                $uploadedFile = $request->file('file');
            } else {
                foreach ($request->allFiles() as $maybe) {
                    if (is_array($maybe)) {
                        foreach ($maybe as $m) {
                            if ($m) {
                                $uploadedFile = $m;
                                break 2;
                            }
                        }
                    } elseif ($maybe) {
                        $uploadedFile = $maybe;
                        break;
                    }
                }
            }
        }

        if (!$uploadedFile) {
            abort(400, 'No file provided for upload.');
        }

        if (!method_exists($uploadedFile, 'isValid') || !$uploadedFile->isValid()) {
            abort(400, 'Upload fajl nije validan.');
        }

        if (!$fileName) {
            $fileName = $uploadedFile->getClientOriginalName();
        }
        if (!is_string($fileName) || trim($fileName) === '') {
            $fileName = 'upload_' . now()->format('Ymd_His');
        }
        $fileName = trim(preg_replace('/\s+/', ' ', $fileName));
        $ext = pathinfo($fileName, PATHINFO_EXTENSION) ?: $uploadedFile->getClientOriginalExtension();
        $base = pathinfo($fileName, PATHINFO_FILENAME);
        $safeBase = (string) Str::of($base)->ascii()->replaceMatches('/[^A-Za-z0-9\-_\. ]+/', '')->trim();
        if ($safeBase === '') {
            $safeBase = 'upload_' . now()->format('Ymd_His');
        }
        $fileName = $ext ? ($safeBase . '.' . $ext) : $safeBase;

        $mimeType = $uploadedFile->getMimeType();
        $readPath = $uploadedFile->getPathname();
        if (!$readPath || !is_readable($readPath)) {
            $readPath = $uploadedFile->getRealPath();
        }
        if (!$readPath || !is_readable($readPath)) {
            abort(400, 'Upload fajl nije dostupan za čitanje. Probajte ponovo.');
        }
        $content = file_get_contents($readPath);
        if ($content === false) {
            abort(400, 'Ne mogu da pročitam sadržaj upload fajla.');
        }

        $fileMetadata = new \Google\Service\Drive\DriveFile([
            'name' => $fileName,
            'parents' => $parents ?: null,
        ]);

        $file = $service->files->create($fileMetadata, [
            'data' => $content,
            'mimeType' => $mimeType,
            'uploadType' => 'multipart',
            'fields' => 'id, webViewLink'
        ]);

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

        \App\Support\ProjectFolderCache::forget($project->id, $currentPath ?: null);

        return [
            'id' => $file->id,
            'name' => $file->name ?? null,
            'webViewLink' => $file->webViewLink ?? null,
        ];
    }

    /**
     * Vraća Google Drive service za projekat (za rename, delete itd.).
     */
    public function getDriveServiceForProject(Project $project): Google_Service_Drive
    {
        $client = new Google_Client();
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
            if (! is_array($newToken)
                || ! empty($newToken['error'])
                || empty($newToken['access_token'])
            ) {
                $detail = is_array($newToken)
                    ? ($newToken['error_description'] ?? $newToken['error'] ?? 'nema access_token')
                    : 'neočekivan odgovor';
                abort(400, 'Google Drive token nije moguće osvežiti. Ponovo poveži Google nalog za projekat. (' . $detail . ')');
            }
            if (empty($newToken['refresh_token'])) {
                $newToken['refresh_token'] = $project->google_refresh_token;
            }
            $project->google_access_token = $newToken['access_token'];
            if (! empty($newToken['refresh_token'])) {
                $project->google_refresh_token = $newToken['refresh_token'];
            }
            $project->save();
            $client->setAccessToken($newToken);
        }
        return new Google_Service_Drive($client);
    }

    // ======== DRIVE UPLOAD ========
    // public function upload(Project $project, Request $request, $uploadedFile = null, $fileName = null, $client = null, $path = null)
    // {
    //     $currentPath = $path ?? ($request ? urldecode(Str::after($request->current_path, 'folder/')) : '');
    //     $client = $client ?? new Google_Client();
    //     $client->setClientId($project->google_client_id);
    //     $client->setClientSecret($project->google_client_secret);

    //     if (!$project->google_refresh_token) {
    //         abort(400, 'Google Drive nije autorizovan za ovaj projekat.');
    //     }

    //     $client->setAccessToken([
    //         'access_token' => $project->google_access_token ?? '',
    //         'refresh_token' => $project->google_refresh_token,
    //     ]);

    //     if ($client->isAccessTokenExpired()) {
    //         $newToken = $client->fetchAccessTokenWithRefreshToken($project->google_refresh_token);
    //         $project->google_access_token = $newToken['access_token'] ?? $project->google_access_token;
    //         $project->save();
    //         $client->setAccessToken($newToken);
    //     }

    //     $service = new Google_Service_Drive($client);

    //     $parents = [];
    //     if ($currentPath) {
    //         $folderId = $this->getOrCreateFolder($service, $currentPath, $project->google_folder_id ?? 'root');
    //         $parents[] = $folderId;
    //     }

    //     if (!$uploadedFile && $request && $request->hasFile('file')) {
    //         $uploadedFile = $request->file('file');
    //     }

    //     if (!$uploadedFile) {
    //         abort(400, 'No file provided for upload.');
    //     }

    //     if (!$fileName) {
    //         $fileName = $uploadedFile->getClientOriginalName();
    //     }

    //     $mimeType = $uploadedFile->getMimeType();
    //     $content = file_get_contents($uploadedFile->getRealPath());

    //     $fileMetadata = new \Google\Service\Drive\DriveFile([
    //         'name' => $fileName,
    //         'parents' => $parents ?: null,
    //     ]);

    //     $file = $service->files->create($fileMetadata, [
    //         'data' => $content,
    //         'mimeType' => $mimeType,
    //         'uploadType' => 'multipart',
    //         'fields' => 'id, webViewLink'
    //     ]);

    //     try {
    //         $permission = new \Google\Service\Drive\Permission([
    //             'type' => 'anyone',
    //             'role' => 'reader',
    //         ]);
    //         $service->permissions->create($file->id, $permission);
    //     } catch (\Exception $e) {
    //         \Log::warning('Failed to set public permission on Google Drive file: ' . $e->getMessage());
    //     }

    //     $structureFolder = StructureFolder::firstOrCreate(
    //         ['name' => basename($currentPath)],
    //         ['path' => $currentPath]
    //     );

    //     $projectFolder = ProjectFolder::firstOrCreate([
    //         'project_id' => $project->id,
    //         'folder_name' => $currentPath ?: 'root',
    //         'structure_folder_id' => $structureFolder->id,
    //         'google_folder_id' => $parents[0] ?? $project->google_folder_id,
    //     ]);

    //     $storeFile = new \App\Models\File();
    //     $storeFile->name = $fileName;
    //     $storeFile->google_file_id = $file->id;
    //     $storeFile->google_folder_file_id = $file->id;
    //     $storeFile->mime_type = $mimeType;
    //     $storeFile->project_fodler_id = $projectFolder->id;
    //     $storeFile->save();

    //     Cache::forget("project:{$project->id}:folder:" . ($currentPath ?: 'root'));

    //     // Return a simple array instead of raw Google Drive object to avoid
    //     // returning non-serializable objects directly as HTTP responses.
    //     return [
    //         'id' => $file->id,
    //         'webViewLink' => $file->webViewLink ?? null,
    //     ];
    // }

    public function uploadForm(Project $project, Request $request)
    {
        // Support single and multiple file uploads.
        // - single: input name="file"
        // - multiple: input name="file[]" (Laravel gives array)
        $files = $request->file('file');
        if ($files && !is_array($files)) {
            $files = [$files];
        }
        if (!is_array($files) || count($files) === 0) {
            // Fallback: accept any uploaded input key (some forms use dynamic names).
            $files = [];
            foreach ($request->allFiles() as $maybe) {
                if (is_array($maybe)) {
                    foreach ($maybe as $m) {
                        if ($m) $files[] = $m;
                    }
                } elseif ($maybe) {
                    $files[] = $maybe;
                }
            }
        }
        if (count($files) === 0) {
            \Log::warning('Google uploadForm: no files detected', [
                'project_id' => $project->id,
                'has_file_file' => $request->hasFile('file'),
                'all_file_keys' => array_keys($request->allFiles()),
                'content_type' => $request->header('Content-Type'),
            ]);
            return redirect()->back()->with('error', 'Nije izabran fajl za upload.');
        }

        $uploadErrors = [];
        $validFiles = [];
        foreach ($files as $f) {
            if (!($f instanceof \Illuminate\Http\UploadedFile)) {
                continue;
            }
            $err = (int) $f->getError();
            if ($err !== UPLOAD_ERR_OK || !$f->isValid() || (int) $f->getSize() <= 0) {
                $uploadErrors[] = $err;
                continue;
            }
            $validFiles[] = $f;
        }
        $files = array_values($validFiles);

        if (count($files) === 0) {
            $errorText = null;
            if (!empty($uploadErrors)) {
                $first = $uploadErrors[0];
                $map = [
                    UPLOAD_ERR_INI_SIZE => 'Fajl je veći od dozvoljenog limita servera (upload_max_filesize).',
                    UPLOAD_ERR_FORM_SIZE => 'Fajl je veći od dozvoljenog limita forme.',
                    UPLOAD_ERR_PARTIAL => 'Fajl je samo delimično uploadovan. Probajte ponovo.',
                    UPLOAD_ERR_NO_FILE => 'Nije izabran fajl za upload.',
                    UPLOAD_ERR_NO_TMP_DIR => 'Nedostaje privremeni folder na serveru.',
                    UPLOAD_ERR_CANT_WRITE => 'Server ne može da upiše fajl na disk.',
                    UPLOAD_ERR_EXTENSION => 'PHP ekstenzija je prekinula upload fajla.',
                ];
                $errorText = $map[$first] ?? ('Upload nije uspeo (kod: ' . $first . ').');
            }
            \Log::warning('Google uploadForm: only empty/invalid file placeholders received', [
                'project_id' => $project->id,
                'all_file_keys' => array_keys($request->allFiles()),
                'content_type' => $request->header('Content-Type'),
                'upload_errors' => $uploadErrors,
            ]);
            return redirect()->back()->with('error', $errorText ?: 'Nije izabran validan fajl za upload.');
        }

        $results = [];
        if (is_array($files) && count($files) > 0) {
            foreach ($files as $f) {
                if (!$f) continue;
                $results[] = $this->upload($project, $request, $f);
            }
        } else {
            $results[] = $this->upload($project, $request);
        }

        if ($request->ajax() || $request->wantsJson() || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return response()->json([
                'results' => $results,
            ]);
        }

        return redirect()->back()
            ->with('success', count($results) > 1 ? 'Fajlovi su uspešno otpremljeni.' : 'Fajl je uspešno otpremljen.')
            ->with('google_file_link', $results[0]['webViewLink'] ?? null);
    }

    // ======== POMOĆNA FUNKCIJA ========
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
                $folder = $service->files->create(new \Google\Service\Drive\DriveFile([
                    'name' => $part,
                    'mimeType' => 'application/vnd.google-apps.folder',
                    'parents' => [$currentParent],
                ]), ['fields' => 'id']);

                $currentParent = $folder->id;
            }
        }

        return $currentParent;
    }

    // ======== Gmail SERVICE HELP ========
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
}
