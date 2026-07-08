<?php

namespace App\Http\Adapter;

use Google\Client as GoogleClient;
use Google\Service\Drive as GoogleServiceDrive;
use League\Flysystem\Filesystem;
use Masbug\Flysystem\GoogleDriveAdapter;
use App\Models\Tender;

class TenderStorage
{
    private string $rootFolderId = '';

    private function getGoogleClient(): GoogleClient
    {
        $config = Tender::where('name', 'CONFIG')->firstOrFail();

        $client = new GoogleClient();
        $client->setClientId($config->google_client_id);
        $client->setClientSecret($config->google_client_secret);
        $client->refreshToken($config->google_refresh_token);

        return $client;
    }

    public function getDiskForTenders(): Filesystem
    {
        $client = $this->getGoogleClient();
        $service = new GoogleServiceDrive($client);

        $adapter = new GoogleDriveAdapter($service, $this->rootFolderId);

        return new Filesystem($adapter);
    }

    public function createFolder(string $folderPath): void
    {
        $disk = $this->getDiskForTenders();

        $parent = dirname($folderPath);
        $parent = $parent === '.' ? '' : $parent;

        // Ovo je sada validno
        $existing = collect($disk->listContents($parent, false))
            ->where('type', 'dir')
            ->pluck('basename');

        if (!$existing->contains(basename($folderPath))) {
            $disk->createDirectory($folderPath);
        }
    }

    public function getOrCreateTenderFolder(string $tenderName): string
    {
        $disk = $this->getDiskForTenders();

        $folders = collect($disk->listContents('', false))
            ->where('type', 'dir')
            ->pluck('basename');

        if (!$folders->contains($tenderName)) {
            $disk->createDirectory($tenderName);
        }

        return $tenderName;
    }

    public function uploadFile(string $folderPath, \Illuminate\Http\UploadedFile $file): array
    {
        $client = $this->getGoogleClient();
        $service = new GoogleServiceDrive($client);

        // --- Kreiraj foldere ako ne postoje ---
        $folderId = $this->getOrCreateFolderPathId($service, $folderPath);

        $fileMetadata = new \Google\Service\Drive\DriveFile([
            'name' => $file->getClientOriginalName(),
            'parents' => [$folderId],
        ]);

        $uploadedFile = $service->files->create(
            $fileMetadata,
            [
                'data' => file_get_contents($file->getRealPath()),
                'mimeType' => $file->getMimeType(),
                'uploadType' => 'multipart',
                'fields' => 'id, name, webViewLink',
            ]
        );

        // Make file accessible to anyone with link
        try {
            $permission = new \Google\Service\Drive\Permission([
                'type' => 'anyone',
                'role' => 'reader',
            ]);
            $service->permissions->create($uploadedFile->id, $permission);
        } catch (\Exception $e) {
            // don't fail the upload if permission change fails
            \Log::warning('Failed to set public permission on tender file: ' . $e->getMessage());
        }

        return [
            'file_id' => $uploadedFile->id,
            'name' => $uploadedFile->name,
            'folder_id' => $folderId,
            'webViewLink' => $uploadedFile->webViewLink ?? null,
        ];
    }

    public function uploadFilesToPonuda(array $files, string $folderPath = 'Ponude'): array
    {
        $client = $this->getGoogleClient();
        $service = new GoogleServiceDrive($client);

        // Uvek folder: Tenderi/test/ponude ili analiza
        $folderPath = $folderPath;
        $folderId = $this->getOrCreateFolderPathId($service, $folderPath);

        $uploaded = [];

        foreach ($files as $file) {
            if (!$file->isValid()) continue;

            $filename = $file->getClientOriginalName();
            $realPath = $file->getRealPath();

            $fileMetadata = new \Google\Service\Drive\DriveFile([
                'name' => $filename,
                'parents' => [$folderId],
            ]);

            $uploadedFile = $service->files->create(
                $fileMetadata,
                [
                    'data' => file_get_contents($realPath),
                    'mimeType' => $file->getMimeType(),
                    'uploadType' => 'multipart',
                    'fields' => 'id, name, webViewLink',
                ]
            );

            // set public permission
            try {
                $permission = new \Google\Service\Drive\Permission([
                    'type' => 'anyone',
                    'role' => 'reader',
                ]);
                $service->permissions->create($uploadedFile->id, $permission);
            } catch (\Exception $e) {
                \Log::warning('Failed to set public permission on tender file (batch): ' . $e->getMessage());
            }

            $uploaded[] = [
                'file_id' => $uploadedFile->id,
                'name' => $uploadedFile->name,
                'folder_id' => $folderId,
                'webViewLink' => $uploadedFile->webViewLink ?? null,
            ];
        }

        return $uploaded;
    }

    private function getOrCreateFolderPathId($service, string $folderPath): string
    {
        $folders = explode('/', trim($folderPath, '/'));
        $parentId = null; // root

        foreach ($folders as $folderName) {
            if (empty($folderName)) continue;

            $query = "name='$folderName' and mimeType='application/vnd.google-apps.folder' and trashed=false";
            if ($parentId) {
                $query .= " and '$parentId' in parents";
            }

            $response = $service->files->listFiles([
                'q' => $query,
                'fields' => 'files(id, name)',
            ]);

            if (count($response->files) > 0) {
                $parentId = $response->files[0]->id;
            } else {
                $folderMetadata = new \Google\Service\Drive\DriveFile([
                    'name' => $folderName,
                    'mimeType' => 'application/vnd.google-apps.folder',
                    'parents' => $parentId ? [$parentId] : []
                ]);
                $folder = $service->files->create($folderMetadata, ['fields' => 'id']);
                $parentId = $folder->id;
            }
        }

        return $parentId;
    }


    private function getOrCreateFolderId($service, string $folderName): string
    {
        $folderName = trim($folderName, '/');

        $query = sprintf(
            "name='%s' and mimeType='application/vnd.google-apps.folder' and trashed=false",
            $folderName
        );

        $response = $service->files->listFiles([
            'q' => $query,
            'fields' => 'files(id, name)'
        ]);

        if (count($response->files) > 0) {
            return $response->files[0]->id; // folder postoji
        }

        // Kreiraj folder
        $folderMetadata = new \Google\Service\Drive\DriveFile([
            'name' => $folderName,
            'mimeType' => 'application/vnd.google-apps.folder'
        ]);

        $folder = $service->files->create($folderMetadata, [
            'fields' => 'id'
        ]);

        return $folder->id;
    }

    public function listContents(string $path = '', bool $recursive = false)
    {
        $disk = $this->getDiskForTenders();
        return $disk->listContents($path, $recursive);      // za fajlove
    }

    /**
     * Preuzmi fajl sa Drive-a u privremeni lokalni fajl (za Excel parser).
     */
    public function downloadToTempFile(string $relativePath): string
    {
        $disk = $this->getDiskForTenders();
        $relativePath = trim($relativePath, '/');
        if (!$disk->fileExists($relativePath)) {
            throw new \RuntimeException("Fajl nije pronađen na Drive-u: {$relativePath}");
        }
        $contents = $disk->read($relativePath);
        $ext = pathinfo($relativePath, PATHINFO_EXTENSION) ?: 'bin';
        $path = sys_get_temp_dir() . '/predmer_' . uniqid('', true) . '.' . $ext;
        file_put_contents($path, $contents);

        return $path;
    }

    /**
     * Osiguraj da Drive fajl ima permission "Anyone with the link - Viewer".
     * Bezopasno - hvata greske i loguje, ne baca.
     */
    public function ensureAnyoneWithLinkCanView(?string $fileId): void
    {
        if (!$fileId) {
            return;
        }
        try {
            $client = $this->getGoogleClient();
            $service = new GoogleServiceDrive($client);
            $permission = new \Google\Service\Drive\Permission([
                'type' => 'anyone',
                'role' => 'reader',
            ]);
            $service->permissions->create($fileId, $permission, [
                'supportsAllDrives' => true,
                'sendNotificationEmail' => false,
            ]);
        } catch (\Throwable $e) {
            \Log::warning('TenderStorage: anyone-with-link permission set failed', [
                'file_id' => $fileId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Dodeli korisniku (po email-u) reader pristup Drive fajlu ili folderu.
     */
    public function ensureUserEmailCanView(?string $fileId, ?string $email): void
    {
        $email = trim((string) $email);
        if (! $fileId || $email === '') {
            return;
        }

        try {
            $client = $this->getGoogleClient();
            $service = new GoogleServiceDrive($client);
            $permission = new \Google\Service\Drive\Permission([
                'type' => 'user',
                'role' => 'reader',
                'emailAddress' => $email,
            ]);
            $service->permissions->create($fileId, $permission, [
                'supportsAllDrives' => true,
                'sendNotificationEmail' => false,
            ]);
        } catch (\Throwable $e) {
            \Log::warning('TenderStorage: user reader permission set failed', [
                'file_id' => $fileId,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  list<string>  $emails
     */
    public function ensureUsersCanView(?string $fileId, array $emails): void
    {
        foreach (array_unique(array_filter(array_map(
            fn ($e) => trim((string) $e),
            $emails
        ))) as $email) {
            $this->ensureUserEmailCanView($fileId, $email);
        }
    }

    public function deleteFolder(string $folderPath)
    {
        $client = $this->getGoogleClient();
        $service = new GoogleServiceDrive($client);

        // Pronađi folder po putanji
        $folderId = $this->getFolderIdByPath($service, $folderPath);

        if (!$folderId) {
            throw new \Exception("Folder '{$folderPath}' nije pronađen.");
        }

        // Briše folder (rekurzivno će obrisati sadržaj)
        $service->files->delete($folderId);
    }

    /**
     * Delete a file by its path (e.g. "TenderName/Subfolder/file.pdf").
     */
    public function deleteFile(string $filePath)
    {
        $client = $this->getGoogleClient();
        $service = new GoogleServiceDrive($client);

        $filePath = trim($filePath, '/');
        $segments = explode('/', $filePath);
        $fileName = array_pop($segments);

        // If there is a parent path, resolve it to folder ID
        $parentId = null;
        if (!empty($segments)) {
            $parentPath = implode('/', $segments);
            $parentId = $this->getFolderIdByPath($service, $parentPath);
            if (!$parentId) {
                throw new \Exception("Roditeljski folder '{$parentPath}' nije pronađen.");
            }
        }

        // Build query to find file by name (and parent if provided)
        $query = sprintf("name='%s' and mimeType!='application/vnd.google-apps.folder' and trashed=false", addslashes($fileName));
        if ($parentId) {
            $query .= sprintf(" and '%s' in parents", $parentId);
        }

        $response = $service->files->listFiles([
            'q' => $query,
            'fields' => 'files(id, name)',
        ]);

        if (count($response->files) === 0) {
            throw new \Exception("Fajl '{$filePath}' nije pronađen.");
        }

        $fileId = $response->files[0]->id;
        $service->files->delete($fileId);
    }

    /**
     * Helper funkcija da pronađe folder ID po putanji
     */
    private function getFolderIdByPath(GoogleServiceDrive $service, string $path)
    {
        $segments = explode('/', $path);
        $parentId = null; // root folder

        foreach ($segments as $segment) {
            $query = "mimeType='application/vnd.google-apps.folder' and name='{$segment}'";
            if ($parentId) {
                $query .= " and '{$parentId}' in parents";
            }

            $response = $service->files->listFiles([
                'q' => $query,
                'fields' => 'files(id, name)',
            ]);

            if (count($response->files) === 0) {
                return null; // folder ne postoji
            }

            $parentId = $response->files[0]->id;
        }

        return $parentId;
    }
}
