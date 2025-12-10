<?php
namespace App\Http\Adapter;

use Illuminate\Filesystem\FilesystemAdapter;
use Masbug\Flysystem\GoogleDriveAdapter;
use League\Flysystem\Filesystem;
use Google\Client as GoogleClient;
use Google\Service\Drive as GoogleServiceDrive;

class ProjectStorage {

    public function getDiskForProject($project) {
      $client = new GoogleClient();
        $client->setClientId($project->google_client_id);
        $client->setClientSecret($project->google_client_secret);
        $client->refreshToken($project->google_refresh_token);

        $service = new GoogleServiceDrive($client);
        if ($project->name == 'Test Projekat') {
            $adapter = new GoogleDriveAdapter($service, $project->google_folder_id ?? 'Test Drive Structure');
        } else {
            $adapter = new GoogleDriveAdapter($service, $project->google_folder_id ?? '');
        }
        
        $filesystem = new Filesystem($adapter);

        return new FilesystemAdapter($filesystem, $adapter, [
            'visibility' => 'private',
        ]);
    }
    public function getDiskForTenders($config) {
        // dd($config);
      $client = new GoogleClient();
        $client->setClientId($config->google_client_id);
        $client->setClientSecret($config->google_client_secret);
        $client->refreshToken($config->google_refresh_token);

        $service = new GoogleServiceDrive($client);
        if ($config->name == 'Config') {
            $adapter = new GoogleDriveAdapter($service, 'Tenderi');
        } else {
            $adapter = new GoogleDriveAdapter($service, $config->google_folder_id ?? '');
        }
        
        $filesystem = new Filesystem($adapter);

        return new FilesystemAdapter($filesystem, $adapter, [
            'visibility' => 'private',
        ]);
    }
}
