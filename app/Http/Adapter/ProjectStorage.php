<?php

namespace App\Http\Adapter;

use Illuminate\Filesystem\FilesystemAdapter;
use Masbug\Flysystem\GoogleDriveAdapter;
use League\Flysystem\Filesystem;
use Google\Client as GoogleClient;
use Google\Service\Drive as GoogleServiceDrive;
use App\Models\Project;
// use App\Services\GoogleDriveAdapter;
use Google_Client;
use Google\Service\Drive as GoogleDrive;

class ProjectStorage
{
    /**
     * Dohvati Google Drive disk za dati projekat
     */
//     public function getDiskForProject(Project $project)
// {
//     $client = new Google_Client();
//     $client->setClientId($project->google_client_id);
//     $client->setClientSecret($project->google_client_secret);
//     $client->setAccessType('offline');
//     $client->setScopes([GoogleDrive::DRIVE]);
//     $client->fetchAccessTokenWithRefreshToken($project->google_refresh_token);

//     $service = new GoogleDrive($client);

//     return new GoogleDriveAdapter($service, $project->google_folder_id ?? '');
// }
    public function getDiskForProject(Project $project): FilesystemAdapter
    {
        $client = $this->prepareClient($project);

        $service = new GoogleServiceDrive($client);

        $folderId = $project->google_folder_id ?? '';
        if ($project->name === 'Test Projekat') {
            $folderId = $project->google_folder_id ?? 'Test Drive Structure';
        }

        $adapter = new GoogleDriveAdapter($service, $folderId);
        $filesystem = new Filesystem($adapter);

        return new FilesystemAdapter($filesystem, $adapter, [
            'visibility' => 'private',
        ]);
    }

    /**
     * Dohvati Google Drive disk za tender
     */
    public function getDiskForTenders($config): FilesystemAdapter
    {
        $client = $this->prepareClient($config);

        $service = new GoogleServiceDrive($client);

        $folderId = $config->google_folder_id ?? 'root';
        if ($config->name === 'Config') {
            $folderId = 'Tenderi';
        }

        $adapter = new GoogleDriveAdapter($service, $folderId);
        $filesystem = new Filesystem($adapter);

        return new FilesystemAdapter($filesystem, $adapter, [
            'visibility' => 'private',
        ]);
    }

    /**
     * Helper: priprema Google Client i osvežava token ako je istekao
     */
    protected function prepareClient($project): GoogleClient
    {
        $client = new GoogleClient();
        $client->setClientId($project->google_client_id);
        $client->setClientSecret($project->google_client_secret);
        $client->setAccessType('offline');

        if (!$project->google_refresh_token) {
            throw new \LogicException('Google refresh token nije postavljen za ovaj projekat.');
        }

        // Postavi access i refresh token
        $client->setAccessToken([
            'access_token' => $project->google_access_token ?? '',
            'refresh_token' => $project->google_refresh_token,
        ]);

        // Ako je access token istekao, osveži ga
        if ($client->isAccessTokenExpired()) {
            $newToken = $client->fetchAccessTokenWithRefreshToken($project->google_refresh_token);

            if (! is_array($newToken)
                || ! empty($newToken['error'])
                || empty($newToken['access_token'])
            ) {
                $detail = is_array($newToken)
                    ? ($newToken['error_description'] ?? $newToken['error'] ?? 'nema access_token')
                    : 'neočekivan odgovor';

                throw new \RuntimeException(
                    'Google Drive token nije moguće osvežiti. Ponovo poveži Google nalog za projekat. (' . $detail . ')'
                );
            }

            // Google često ne vrati refresh_token pri refresh-u — zadrži postojeći.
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

        return $client;
    }

    public function getDriveServiceForProject(Project $project): GoogleServiceDrive
    {
        return new GoogleServiceDrive($this->prepareClient($project));
    }

    /**
     * @return array{name: string, mime: string}
     */
    public function getDriveFileMeta(Project $project, string $fileId): array
    {
        $fileId = trim($fileId);
        if ($fileId === '') {
            throw new \InvalidArgumentException('Nedostaje Google file ID.');
        }

        $service = $this->getDriveServiceForProject($project);
        $meta = $service->files->get($fileId, [
            'fields' => 'id,name,mimeType',
            'supportsAllDrives' => true,
        ]);

        return [
            'name' => (string) ($meta->getName() ?: ''),
            'mime' => (string) ($meta->getMimeType() ?: ''),
        ];
    }

    /**
     * Preuzmi fajl sa Drive-a projekta po Google file ID u privremeni lokalni fajl.
     * Google Sheets se eksportuje kao .xlsx (ne kao PDF).
     */
    public function downloadGoogleFileIdToTemp(Project $project, string $fileId, string $extension = 'pdf'): string
    {
        $fileId = trim($fileId);
        if ($fileId === '') {
            throw new \InvalidArgumentException('Nedostaje Google file ID.');
        }

        $service = $this->getDriveServiceForProject($project);
        $meta = $service->files->get($fileId, [
            'fields' => 'id,name,mimeType',
            'supportsAllDrives' => true,
        ]);
        $name = (string) ($meta->getName() ?: '');
        $mime = (string) ($meta->getMimeType() ?: '');

        if ($mime === 'application/vnd.google-apps.spreadsheet') {
            $response = $service->files->export(
                $fileId,
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ['alt' => 'media']
            );
            $ext = 'xlsx';
        } elseif (str_starts_with($mime, 'application/vnd.google-apps.')) {
            $response = $service->files->export($fileId, 'application/pdf', ['alt' => 'media']);
            $ext = 'pdf';
        } else {
            $response = $service->files->get($fileId, [
                'alt' => 'media',
                'supportsAllDrives' => true,
            ]);
            $extFromName = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
            $extFromMime = match (true) {
                str_contains($mime, 'spreadsheetml'), $mime === 'application/vnd.ms-excel' => ($extFromName === 'xls' ? 'xls' : 'xlsx'),
                $mime === 'application/pdf' => 'pdf',
                default => '',
            };
            $hint = ltrim(strtolower($extension), '.');
            $ext = $extFromMime ?: ($extFromName ?: ($hint !== '' ? $hint : 'bin'));
        }

        if ($response instanceof \Psr\Http\Message\ResponseInterface) {
            $contents = (string) $response->getBody();
        } elseif (is_string($response)) {
            $contents = $response;
        } else {
            $contents = (string) $response;
        }

        if ($contents === '') {
            throw new \RuntimeException('Prazan sadržaj fajla sa Drive-a.');
        }

        $ext = ltrim(strtolower($ext), '.') ?: 'bin';
        $path = sys_get_temp_dir().'/odobrena_'.uniqid('', true).'.'.$ext;
        file_put_contents($path, $contents);

        return $path;
    }

    /**
     * Preuzmi fajl sa Drive-a projekta u privremeni lokalni fajl.
     */
    public function downloadToTempFile(Project $project, string $relativePath, string $extension = 'bin'): string
    {
        $disk = $this->getDiskForProject($project);
        $relativePath = trim(str_replace('\\', '/', $relativePath), '/');
        if (! $disk->fileExists($relativePath)) {
            throw new \RuntimeException("Fajl nije pronađen na Drive-u: {$relativePath}");
        }

        $contents = $disk->read($relativePath);
        $ext = ltrim(strtolower($extension), '.') ?: 'bin';
        $path = sys_get_temp_dir().'/drive_ingest_'.uniqid('', true).'.'.$ext;
        file_put_contents($path, $contents);

        return $path;
    }
}
