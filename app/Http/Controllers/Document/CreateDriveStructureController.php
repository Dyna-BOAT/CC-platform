<?php

namespace App\Http\Controllers\Document;

use Google_Client;
use Google\Service\Drive as Google_Service_Drive;
use Google\Service\Drive\DriveFile as Google_Service_Drive_DriveFile;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\StructureFolder;
use App\Models\ProjectFolder;
use Illuminate\Http\Request;

class CreateDriveStructureController extends Controller
{
    public function create(Project $project)
    {

        if ($project->folders()->exists()) {
            // dd($project->folders()->get());
            return redirect()->back()->with('message', 'Već postoje folderi za projekat.');
        }

        $structureFolders = StructureFolder::all();
        // dd($structureFolders);

        $client = new Google_Client();
        $client->setClientId($project->google_client_id);
        $client->setClientSecret($project->google_client_secret);
        $client->refreshToken($project->google_refresh_token);

        $service = new Google_Service_Drive($client);

        foreach ($structureFolders as $folder) {
            $folder->name;
            $parentId = $project->google_folder_id; // root folder projekta
            $folderMetadata = new Google_Service_Drive_DriveFile([
                'name' => $folder->name,
                'mimeType' => 'application/vnd.google-apps.folder',
                'parents' => [$parentId]
            ]);

            $driveFolder = $service->files->create($folderMetadata, [
                'fields' => 'id'
            ]);

            $googleFolderId = $driveFolder->id;
            // dd($folder->name);
            // Kreiraj ProjectFolder zapis i sačuvaj google_id
            $projectFolder = ProjectFolder::firstOrCreate([
                'project_id' => $project->id,
                'structure_folder_id' => $folder->id,
                'folder_name' => $folder->name,
            ]);

            // Sačuvaj Google Drive folder ID u bazi (dodaj kolonu u ProjectFolder: google_id)
            $projectFolder->google_folder_id = $googleFolderId;
            $projectFolder->save();
        }

        return redirect()->back()->with('success', 'Struktura foldera uspešno kreirana.');
    }
}
