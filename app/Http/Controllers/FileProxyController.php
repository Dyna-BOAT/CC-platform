<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Google_Client;
use Google\Service\Drive as Google_Service_Drive;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;

class FileProxyController extends Controller
{
    /**
     * Preuzmi fajl sa Google Drive-a koristeći aplikacione kredencijale
     * i servriraj ga korisniku bez potrebe za Google dozvolomna korisnikovom nalogu
     */
    public function viewFile(Project $project, $fileId)
    {
        try {
            // Proveri pristup korisniku
            if (!auth()->check()) {
                abort(403, 'Morate biti prijavljeni.');
            }

            // Kreiraj Google Client sa projekatskim kredencijalima
            $client = new Google_Client();
            $client->setClientId($project->google_client_id);
            $client->setClientSecret($project->google_client_secret);

            if (!$project->google_refresh_token) {
                abort(500, 'Google Drive nije konfigurisan za ovaj projekat.');
            }

            $client->setAccessToken([
                'access_token' => $project->google_access_token ?? '',
                'refresh_token' => $project->google_refresh_token,
            ]);

            // Osvježi token ako je istekao
            if ($client->isAccessTokenExpired()) {
                $newToken = $client->fetchAccessTokenWithRefreshToken($project->google_refresh_token);
                $project->google_access_token = $newToken['access_token'] ?? $project->google_access_token;
                $project->save();
                $client->setAccessToken($newToken);
            }

            $service = new Google_Service_Drive($client);

            // Dohvati metadata fajla
            $file = $service->files->get($fileId, ['fields' => 'name, mimeType, size']);

            // Preuzmi fajl sadržaj
            $response = $service->files->get($fileId, ['alt' => 'media']);
            $content = $response->getBody()->getContents();

            // Servriaj fajl korisniku
            return Response::make($content, 200, [
                'Content-Type' => $file->getMimeType(),
                'Content-Disposition' => 'inline; filename="' . $file->getName() . '"',
                'Content-Length' => strlen($content),
                'Cache-Control' => 'public, max-age=3600',
            ]);

        } catch (\Exception $e) {
            abort(500, 'Greška pri učitavanju fajla: ' . $e->getMessage());
        }
    }

    /**
     * Preuzmi fajl (download umesto view)
     */
    public function downloadFile(Project $project, $fileId)
    {
        try {
            if (!auth()->check()) {
                abort(403, 'Morate biti prijavljeni.');
            }

            $client = new Google_Client();
            $client->setClientId($project->google_client_id);
            $client->setClientSecret($project->google_client_secret);

            if (!$project->google_refresh_token) {
                abort(500, 'Google Drive nije konfigurisan za ovaj projekat.');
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

            $file = $service->files->get($fileId, ['fields' => 'name, mimeType']);
            $response = $service->files->get($fileId, ['alt' => 'media']);
            $content = $response->getBody()->getContents();

            return Response::make($content, 200, [
                'Content-Type' => $file->getMimeType(),
                'Content-Disposition' => 'attachment; filename="' . $file->getName() . '"',
                'Content-Length' => strlen($content),
            ]);

        } catch (\Exception $e) {
            abort(500, 'Greška pri preuzimanju fajla: ' . $e->getMessage());
        }
    }
}
