<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use App\Support\UserRoleAccess;
use Google_Client;
use Google\Service\Drive as Google_Service_Drive;
use Illuminate\Http\Request;

class ProjectAccessController extends Controller
{
    private function ensureProjectAdministrationAccess(): void
    {
        abort_unless(UserRoleAccess::canManageProjectAdministration(auth()->user()), 403);
    }

    /**
     * Dodaj korisnika na Google Drive folder projekta
     */
    public function addUserToProject(Request $request, Project $project)
    {
        $this->ensureProjectAdministrationAccess();

        $request->validate([
            'email' => 'required|email',
            'role' => 'required|in:reader,writer,commenter'
        ]);

        try {
            $client = new Google_Client();
            $client->setClientId($project->google_client_id);
            $client->setClientSecret($project->google_client_secret);
            
            if (!$project->google_refresh_token) {
                return back()->with('error', 'Projekat nije autorizovan na Google Drive.');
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

            // Dodaj permisiju na glavni folder projekta
            $permission = new \Google\Service\Drive\Permission([
                'type' => 'user',
                'role' => $request->role,
                'emailAddress' => $request->email,
            ]);

            $service->permissions->create(
                $project->google_folder_id,
                $permission,
                ['sendNotificationEmail' => false, 'supportsAllDrives' => true]
            );

            return back()->with('success', "Korisnik {$request->email} je dodat na projekat sa {$request->role} dozvolom.");
        } catch (\Exception $e) {
            return back()->with('error', 'Greška pri dodavanju korisnika: ' . $e->getMessage());
        }
    }

    /**
     * Ukloni korisnika sa Google Drive foldera projekta
     */
    public function removeUserFromProject(Request $request, Project $project)
    {
        $request->validate([
            'permission_id' => 'required|string',
        ]);

        try {
            $client = new Google_Client();
            $client->setClientId($project->google_client_id);
            $client->setClientSecret($project->google_client_secret);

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

            $service->permissions->delete($project->google_folder_id, $request->permission_id);

            return back()->with('success', 'Korisnik je uklonjen sa projekta.');
        } catch (\Exception $e) {
            return back()->with('error', 'Greška pri uklanjanju korisnika: ' . $e->getMessage());
        }
    }

    /**
     * Prikaži sve korisnike koji imaju pristup projektu
     */
    public function listProjectUsers(Project $project)
    {
        $this->ensureProjectAdministrationAccess();

        try {
            $client = new Google_Client();
            $client->setClientId($project->google_client_id);
            $client->setClientSecret($project->google_client_secret);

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

            $permissions = $service->permissions->listPermissions(
                $project->google_folder_id,
                ['fields' => 'permissions(id, emailAddress, role, type)', 'supportsAllDrives' => true]
            );

            return view('projects.access', [
                'project' => $project,
                'permissions' => $permissions->getPermissions()
            ]);
        } catch (\Exception $e) {
            return back()->with('error', 'Greška pri učitavanju korisnika: ' . $e->getMessage());
        }
    }

    /**
     * Dodaj sve korisnike projekta odjednom
     */
    public function addAllProjectUsers(Project $project)
    {
        $this->ensureProjectAdministrationAccess();

        try {
            // Dohvati sve korisnike koji rade na projektu (iz project_user pivot tabele ili slično)
            $users = $project->users; // Pretpostavljam da postoji relacija

            $added = 0;
            $errors = [];

            foreach ($users as $user) {
                if (!$user->email) continue;

                try {
                    $this->addUserEmail($project, $user->email, 'reader');
                    $added++;
                } catch (\Exception $e) {
                    $errors[] = "{$user->email}: {$e->getMessage()}";
                }
            }

            $message = "Dodato {$added} korisnika.";
            if (count($errors) > 0) {
                $message .= " Greške: " . implode(', ', $errors);
            }

            return back()->with('success', $message);
        } catch (\Exception $e) {
            return back()->with('error', 'Greška: ' . $e->getMessage());
        }
    }

    /**
     * Helper metoda za dodavanje email-a
     */
    private function addUserEmail(Project $project, string $email, string $role = 'reader')
    {
        $client = new Google_Client();
        $client->setClientId($project->google_client_id);
        $client->setClientSecret($project->google_client_secret);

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

        $permission = new \Google\Service\Drive\Permission([
            'type' => 'user',
            'role' => $role,
            'emailAddress' => $email,
        ]);

        $service->permissions->create(
            $project->google_folder_id,
            $permission,
            ['sendNotificationEmail' => false, 'supportsAllDrives' => true]
        );
    }
}
