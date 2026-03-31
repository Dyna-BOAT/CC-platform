<?php
namespace App\Services;

use Google\Service\Drive as GoogleDrive;

class GoogleDriveAdapter
{
    protected $service;
    protected $rootFolderId;

    public function __construct(GoogleDrive $service, string $rootFolderId)
    {
        $this->service = $service;
        $this->rootFolderId = $rootFolderId;
    }

    public function files($path = '')
    {
        $folderId = $path ?: $this->rootFolderId;

        $response = $this->service->files->listFiles([
            'q' => "'$folderId' in parents and trashed = false",
            'fields' => 'files(id, name, mimeType, modifiedTime)'
        ]);

        return $response->getFiles();
    }

    public function directories($path = '')
    {
        $folderId = $path ?: $this->rootFolderId ?? '';

        $response = $this->service->files->listFiles([
            'q' => "'$folderId' in parents and mimeType='application/vnd.google-apps.folder' and trashed = false",
            'fields' => 'files(id, name)'
        ]);

        return $response->getFiles();
    }

    public function lastModified($file)
    {
        return strtotime($file->getModifiedTime());
    }
}
