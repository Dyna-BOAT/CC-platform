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

    public function isConfigured(): bool
    {
        $config = Tender::where('name', 'CONFIG')->first();

        return $config
            && filled($config->google_client_id)
            && filled($config->google_client_secret)
            && filled($config->google_refresh_token);
    }

    private function getGoogleClient(): GoogleClient
    {
        $config = Tender::where('name', 'CONFIG')->first();
        if (
            ! $config
            || blank($config->google_client_id)
            || blank($config->google_client_secret)
            || blank($config->google_refresh_token)
        ) {
            throw new \RuntimeException(
                'Google Disk nije povezan. Za demo možeš da nastaviš bez Drive-a — dokumentaciju tendra preskoči. Drive povezujemo kasnije.'
            );
        }

        $client = new GoogleClient();
        $client->setClientId($config->google_client_id);
        $client->setClientSecret($config->google_client_secret);
        $client->refreshToken($config->google_refresh_token);

        return $client;
    }

    public function getDriveService(): GoogleServiceDrive
    {
        return new GoogleServiceDrive($this->getGoogleClient());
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
        $folderPath = trim($folderPath, '/');
        if ($folderPath === '') {
            return;
        }

        // Preferiraj Drive API (ispravno escape-ovanje imena sa navodnicima)
        try {
            $client = $this->getGoogleClient();
            $service = new GoogleServiceDrive($client);
            $this->getOrCreateFolderPathId($service, $folderPath);

            return;
        } catch (\Throwable $e) {
            \Log::warning('TenderStorage createFolder via API failed, trying Flysystem', [
                'path' => $folderPath,
                'error' => $e->getMessage(),
            ]);
        }

        $disk = $this->getDiskForTenders();

        $parent = dirname($folderPath);
        $parent = $parent === '.' ? '' : $parent;

        try {
            $existing = collect($disk->listContents($parent, false))
                ->where('type', 'dir')
                ->pluck('basename');

            if (!$existing->contains(basename($folderPath))) {
                $disk->createDirectory($folderPath);
            }
        } catch (\Throwable $e) {
            // Poslednji pokušaj: createDirectory bez prethodne provere
            try {
                $disk->createDirectory($folderPath);
            } catch (\Throwable $e2) {
                throw $e2;
            }
        }
    }

    public function getOrCreateTenderFolder(string $tenderName): string
    {
        $path = 'Tenderi/' . trim($tenderName, '/');
        $this->createFolder($path);

        return $path;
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

    /**
     * Upload raw bytes kao fajl na Drive (anotirana PNG saglasnost/revizija).
     *
     * @return array{file_id: string, name: string, folder_id: mixed, webViewLink: mixed}|null
     */
    public function uploadBinaryToPonuda(string $contents, string $filename, string $mimeType, string $folderPath = 'Saglasnosti'): ?array
    {
        $client = $this->getGoogleClient();
        $service = new GoogleServiceDrive($client);
        $folderId = $this->getOrCreateFolderPathId($service, $folderPath);

        $fileMetadata = new \Google\Service\Drive\DriveFile([
            'name' => $filename,
            'parents' => [$folderId],
        ]);

        $uploadedFile = $service->files->create(
            $fileMetadata,
            [
                'data' => $contents,
                'mimeType' => $mimeType,
                'uploadType' => 'multipart',
                'fields' => 'id, name, webViewLink',
            ]
        );

        try {
            $permission = new \Google\Service\Drive\Permission([
                'type' => 'anyone',
                'role' => 'reader',
            ]);
            $service->permissions->create($uploadedFile->id, $permission);
        } catch (\Exception $e) {
            \Log::warning('Failed to set public permission on annotation file: '.$e->getMessage());
        }

        return [
            'file_id' => $uploadedFile->id,
            'name' => $uploadedFile->name,
            'folder_id' => $folderId,
            'webViewLink' => $uploadedFile->webViewLink ?? null,
        ];
    }

    /**
     * Zameni sadržaj postojećeg Drive fajla (dualni potpis na istoj saglasnosti).
     *
     * @return array{file_id: string, name: string, webViewLink: mixed}|null
     */
    public function updateBinaryFile(string $fileId, string $contents, string $mimeType, ?string $filename = null): ?array
    {
        $client = $this->getGoogleClient();
        $service = new GoogleServiceDrive($client);
        $meta = new \Google\Service\Drive\DriveFile();
        if ($filename) {
            $meta->setName($filename);
        }

        $updated = $service->files->update(
            $fileId,
            $meta,
            [
                'data' => $contents,
                'mimeType' => $mimeType,
                'uploadType' => 'multipart',
                'fields' => 'id, name, webViewLink',
                'supportsAllDrives' => true,
            ]
        );

        return [
            'file_id' => (string) $updated->id,
            'name' => (string) ($updated->name ?: $filename),
            'webViewLink' => $updated->webViewLink ?? null,
        ];
    }

    public function deleteFileById(string $fileId): void
    {
        $fileId = trim($fileId);
        if ($fileId === '') {
            return;
        }

        $service = new GoogleServiceDrive($this->getGoogleClient());
        $service->files->delete($fileId, ['supportsAllDrives' => true]);
    }

    /**
     * Upload lokalnog fajla i konvertuj u Google Sheets / Docs.
     *
     * @param  'spreadsheet'|'document'  $nativeKind
     * @return array{file_id: string, name: string, folder_id: mixed, webViewLink: mixed, mime: string, edit_url: string}|null
     */
    public function uploadBinaryAsNativeEditable(
        string $contents,
        string $filename,
        string $sourceMime,
        string $folderPath,
        string $nativeKind = 'spreadsheet'
    ): ?array {
        $client = $this->getGoogleClient();
        $service = new GoogleServiceDrive($client);
        $folderId = $this->getOrCreateFolderPathId($service, $folderPath);

        $targetMime = $nativeKind === 'document'
            ? 'application/vnd.google-apps.document'
            : 'application/vnd.google-apps.spreadsheet';

        $fileMetadata = new \Google\Service\Drive\DriveFile([
            'name' => $filename,
            'parents' => [$folderId],
            'mimeType' => $targetMime,
        ]);

        $uploadedFile = $service->files->create(
            $fileMetadata,
            [
                'data' => $contents,
                'mimeType' => $sourceMime,
                'uploadType' => 'multipart',
                'fields' => 'id, name, webViewLink, mimeType',
                'supportsAllDrives' => true,
            ]
        );

        try {
            $permission = new \Google\Service\Drive\Permission([
                'type' => 'anyone',
                'role' => 'writer',
            ]);
            $service->permissions->create($uploadedFile->id, $permission, [
                'supportsAllDrives' => true,
            ]);
        } catch (\Exception $e) {
            \Log::warning('Failed to set writer permission on uploaded native Drive file: '.$e->getMessage());
        }

        $id = (string) $uploadedFile->id;
        $editUrl = $nativeKind === 'document'
            ? 'https://docs.google.com/document/d/'.$id.'/edit'
            : 'https://docs.google.com/spreadsheets/d/'.$id.'/edit';

        return [
            'file_id' => $id,
            'name' => (string) ($uploadedFile->name ?: $filename),
            'folder_id' => $folderId,
            'webViewLink' => $uploadedFile->webViewLink ?: $editUrl,
            'mime' => (string) ($uploadedFile->mimeType ?: $targetMime),
            'edit_url' => $editUrl,
        ];
    }

    /**
     * Kopiraj postojeći Drive fajl u folder i konvertuj u Google Sheets / Docs radi izmene.
     *
     * @param  'spreadsheet'|'document'  $nativeKind
     * @return array{file_id: string, name: string, folder_id: mixed, webViewLink: mixed, mime: string, edit_url: string}|null
     */
    public function copyGoogleFileAsNativeEditable(
        string $sourceFileId,
        string $newName,
        string $folderPath,
        string $nativeKind = 'spreadsheet'
    ): ?array {
        $client = $this->getGoogleClient();
        $service = new GoogleServiceDrive($client);
        $folderId = $this->getOrCreateFolderPathId($service, $folderPath);

        $targetMime = $nativeKind === 'document'
            ? 'application/vnd.google-apps.document'
            : 'application/vnd.google-apps.spreadsheet';

        $meta = new \Google\Service\Drive\DriveFile([
            'name' => $newName,
            'parents' => [$folderId],
            'mimeType' => $targetMime,
        ]);

        $copied = $service->files->copy($sourceFileId, $meta, [
            'fields' => 'id, name, webViewLink, mimeType',
            'supportsAllDrives' => true,
        ]);

        try {
            // link za izmenu (tim otvara Sheets/Docs)
            $permission = new \Google\Service\Drive\Permission([
                'type' => 'anyone',
                'role' => 'writer',
            ]);
            $service->permissions->create($copied->id, $permission, [
                'supportsAllDrives' => true,
            ]);
        } catch (\Exception $e) {
            \Log::warning('Failed to set writer permission on native Drive copy: '.$e->getMessage());
        }

        $id = (string) $copied->id;
        $mime = (string) ($copied->mimeType ?: $targetMime);
        $editUrl = $nativeKind === 'document'
            ? 'https://docs.google.com/document/d/'.$id.'/edit'
            : 'https://docs.google.com/spreadsheets/d/'.$id.'/edit';

        return [
            'file_id' => $id,
            'name' => (string) ($copied->name ?: $newName),
            'folder_id' => $folderId,
            'webViewLink' => $copied->webViewLink ?: $editUrl,
            'mime' => $mime,
            'edit_url' => $editUrl,
        ];
    }

    private function escapeDriveQueryValue(string $value): string
    {
        // Drive query string literals: escape \ i '
        return str_replace(["\\", "'"], ["\\\\", "\\'"], $value);
    }

    /**
     * Normalizacija tipografskih navodnika radi poređenja imena foldera.
     */
    private function normalizeDriveName(string $name): string
    {
        $map = [
            "\u{201C}" => '"', "\u{201D}" => '"', "\u{201E}" => '"', '„' => '"', '“' => '"', '”' => '"',
            "\u{2018}" => "'", "\u{2019}" => "'", '‘' => "'", '’' => "'",
            '«' => '"', '»' => '"',
        ];

        return strtr(trim($name), $map);
    }

    private function getOrCreateFolderPathId($service, string $folderPath): string
    {
        $folders = explode('/', trim($folderPath, '/'));
        $parentId = null; // root (shared drive / My Drive of CONFIG)

        foreach ($folders as $folderName) {
            if ($folderName === '') {
                continue;
            }

            $foundId = $this->findChildFolderId($service, $folderName, $parentId);
            if ($foundId) {
                $parentId = $foundId;
                continue;
            }

            $meta = [
                'name' => $folderName,
                'mimeType' => 'application/vnd.google-apps.folder',
            ];
            if ($parentId) {
                $meta['parents'] = [$parentId];
            }
            $folderMetadata = new \Google\Service\Drive\DriveFile($meta);
            $folder = $service->files->create($folderMetadata, [
                'fields' => 'id',
                'supportsAllDrives' => true,
            ]);
            $parentId = $folder->id;
        }

        if (! $parentId) {
            throw new \RuntimeException('Ne mogu da kreiram/pronađem Drive putanju: ' . $folderPath);
        }

        return $parentId;
    }

    /**
     * Pronađi ID podfoldera po imenu (sa escape + fuzzy navodnici).
     */
    private function findChildFolderId($service, string $folderName, ?string $parentId): ?string
    {
        $escaped = $this->escapeDriveQueryValue($folderName);
        $query = "name='{$escaped}' and mimeType='application/vnd.google-apps.folder' and trashed=false";
        if ($parentId) {
            $query .= " and '{$parentId}' in parents";
        }

        $response = $service->files->listFiles([
            'q' => $query,
            'fields' => 'files(id, name)',
            'supportsAllDrives' => true,
            'includeItemsFromAllDrives' => true,
            'spaces' => 'drive',
            'pageSize' => 10,
        ]);

        if (count($response->files) > 0) {
            return $response->files[0]->id;
        }

        // Fallback: listaj decu i uporedi normalizovana imena (navodnici/razmaci)
        $children = $this->listChildrenViaApi($service, $parentId, true);
        $want = mb_strtolower($this->normalizeDriveName($folderName));
        foreach ($children as $child) {
            if (($child['type'] ?? '') !== 'dir') {
                continue;
            }
            $have = mb_strtolower($this->normalizeDriveName((string) ($child['name'] ?? '')));
            if ($have === $want) {
                return $child['id'] ?? null;
            }
        }

        return null;
    }

    /**
     * @return list<array{type:string,name:string,path:string,id:?string,last_modified:?int,mime_type:?string}>
     */
    private function listChildrenViaApi($service, ?string $parentId, bool $foldersOnly = false): array
    {
        $q = 'trashed=false';
        if ($parentId) {
            $q .= " and '{$parentId}' in parents";
        } else {
            $q .= " and 'root' in parents";
        }
        if ($foldersOnly) {
            $q .= " and mimeType='application/vnd.google-apps.folder'";
        }

        $files = [];
        $pageToken = null;
        do {
            $response = $service->files->listFiles([
                'q' => $q,
                'fields' => 'nextPageToken, files(id, name, mimeType, modifiedTime)',
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
                'spaces' => 'drive',
                'pageSize' => 200,
                'pageToken' => $pageToken,
            ]);
            foreach ($response->files ?? [] as $f) {
                $isDir = ($f->mimeType === 'application/vnd.google-apps.folder');
                $files[] = [
                    'type' => $isDir ? 'dir' : 'file',
                    'name' => (string) $f->name,
                    'id' => (string) $f->id,
                    'last_modified' => $f->modifiedTime ? strtotime($f->modifiedTime) : null,
                    'mime_type' => (string) ($f->mimeType ?? ''),
                ];
            }
            $pageToken = $response->nextPageToken;
        } while ($pageToken);

        return $files;
    }

    /**
     * Pouzdano listanje sadržaja putanje (radi i sa navodnicima u imenu foldera).
     * Preferira Drive API umesto Flysystem display-path koji puca na specijalnim karakterima.
     *
     * @return list<\League\Flysystem\StorageAttributes|\App\Support\DriveListItem>
     */
    public function listContentsReliable(string $path = '', bool $recursive = false)
    {
        $path = trim($path, '/');

        try {
            return $this->listContents($path, $recursive);
        } catch (\Throwable $e) {
            \Log::warning('TenderStorage Flysystem list failed, falling back to Drive API', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);
        }

        return $this->listContentsViaDriveApi($path);
    }

    /**
     * Pronađi ID putanje bez kreiranja (za listing).
     */
    public function resolveFolderPathId($service, string $folderPath): ?string
    {
        $folders = explode('/', trim($folderPath, '/'));
        $parentId = null;

        foreach ($folders as $folderName) {
            if ($folderName === '') {
                continue;
            }
            $foundId = $this->findChildFolderId($service, $folderName, $parentId);
            if (! $foundId) {
                return null;
            }
            $parentId = $foundId;
        }

        return $parentId;
    }

    /**
     * @return list<\App\Support\DriveListItem>
     */
    public function listContentsViaDriveApi(string $path = ''): array
    {
        $client = $this->getGoogleClient();
        $service = new GoogleServiceDrive($client);
        $path = trim($path, '/');

        $folderId = null;
        $resolvedPath = '';
        if ($path !== '') {
            $folderId = $this->resolveFolderPathId($service, $path);
            if (! $folderId) {
                // Pokušaj kreirati/pronaci (npr. novi tender folder) pa listaj
                $folderId = $this->getOrCreateFolderPathId($service, $path);
            }
            $resolvedPath = $path;
        }

        $children = $this->listChildrenViaApi($service, $folderId, false);
        $items = [];
        foreach ($children as $child) {
            $childPath = $resolvedPath !== ''
                ? $resolvedPath . '/' . $child['name']
                : $child['name'];
            $items[] = new \App\Support\DriveListItem(
                type: $child['type'],
                path: $childPath,
                id: $child['id'] ?? null,
                lastModified: $child['last_modified'] ?? null,
                mimeType: $child['mime_type'] ?? null,
            );
        }

        return $items;
    }

    private function getOrCreateFolderId($service, string $folderName): string
    {
        $folderName = trim($folderName, '/');
        $found = $this->findChildFolderId($service, $folderName, null);
        if ($found) {
            return $found;
        }

        $folderMetadata = new \Google\Service\Drive\DriveFile([
            'name' => $folderName,
            'mimeType' => 'application/vnd.google-apps.folder'
        ]);

        $folder = $service->files->create($folderMetadata, [
            'fields' => 'id',
            'supportsAllDrives' => true,
        ]);

        return $folder->id;
    }

    public function listContents(string $path = '', bool $recursive = false)
    {
        $disk = $this->getDiskForTenders();
        return $disk->listContents($path, $recursive);      // za fajlove
    }

    /**
     * Preuzmi Drive fajl po ID-u u privremeni lokalni fajl.
     *
     * @return array{path: string, name: string, mime: string}
     */
    public function downloadGoogleFileIdToTemp(string $fileId, ?string $preferredExt = null): array
    {
        $client = $this->getGoogleClient();
        $service = new GoogleServiceDrive($client);

        $meta = $service->files->get($fileId, [
            'fields' => 'id,name,mimeType',
            'supportsAllDrives' => true,
        ]);

        $name = (string) ($meta->getName() ?: 'dokument');
        $mime = (string) ($meta->getMimeType() ?: 'application/octet-stream');

        // Google Docs/Sheets → export
        if (str_starts_with($mime, 'application/vnd.google-apps.')) {
            $exportMime = match ($mime) {
                'application/vnd.google-apps.document' => 'application/pdf',
                'application/vnd.google-apps.spreadsheet' => 'application/pdf',
                default => 'application/pdf',
            };
            $response = $service->files->export($fileId, $exportMime, ['alt' => 'media']);
            $ext = 'pdf';
            $mime = $exportMime;
        } else {
            $response = $service->files->get($fileId, [
                'alt' => 'media',
                'supportsAllDrives' => true,
            ]);
            $ext = $preferredExt
                ?: (pathinfo($name, PATHINFO_EXTENSION) ?: 'bin');
        }

        if ($response instanceof \Psr\Http\Message\ResponseInterface) {
            $body = (string) $response->getBody();
        } elseif (is_string($response)) {
            $body = $response;
        } else {
            $body = (string) $response;
        }

        if ($body === '') {
            throw new \RuntimeException('Prazan sadržaj fajla sa Drive-a.');
        }

        $path = sys_get_temp_dir().'/ponuda_annot_'.uniqid('', true).'.'.$ext;
        file_put_contents($path, $body);

        return [
            'path' => $path,
            'name' => $name,
            'mime' => $mime,
        ];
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

    public function deleteFolderIfExists(string $folderPath): bool
    {
        $folderPath = trim($folderPath, '/');
        if ($folderPath === '') {
            return false;
        }

        $service = new GoogleServiceDrive($this->getGoogleClient());
        $folderId = $this->getFolderIdByPath($service, $folderPath);
        if (! $folderId) {
            return false;
        }

        $service->files->delete($folderId, ['supportsAllDrives' => true]);

        return true;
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
