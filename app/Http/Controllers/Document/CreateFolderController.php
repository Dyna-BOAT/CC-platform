<?php

namespace App\Http\Controllers\Document;

use App\Http\Adapter\ProjectStorage;
use App\Http\Controllers\Controller;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\ProjectController;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\StructureFolder;
use Exception;
use Google\Service\Drive\DriveFile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;


class CreateFolderController extends Controller
{

    public function createFolder(Request $request)
    {
        $folderName = $request->input('folder_name');
        $currentPath = $request->input('current_path', '');
        
        // Validacija
        if (empty($folderName)) {
            return back()->with('error', 'Ime foldera ne može biti prazno.');
        }
        
        // Ako je current_path URL, izvuci samo folder deo
        if (strpos($currentPath, 'folder/') !== false) {
            // Ima "folder/" u putanji - izvuci deo posle toga
            $currentPath = urldecode(Str::after($currentPath, 'folder/'));
        } else {
            // Nema "folder/" - znači je na root nivou, postavi na prazan string
            $currentPath = '';
        }
        
        $currentPath = trim($currentPath, '/');
        
        $project = Project::find($request->project_id);
        
        if (!$project) {
            return back()->with('error', 'Projekat nije pronađen.');
        }
        
        try {
            $disk = (new ProjectStorage())->getDiskForProject($project);
            $fullPath = $currentPath ? trim($currentPath . '/' . $folderName, '/') : $folderName;

            // Direktno kreiraj folder
            $disk->makeDirectory($fullPath);

            $cacheKey = "project:{$project->id}:folder:" . ($currentPath ?: 'root');
            Cache::forget($cacheKey);

            return back()->with('success', 'Folder "' . $folderName . '" je kreiran.');
            
        } catch (\Exception $e) {
            \Log::error("Greška pri kreiranju foldera: " . $e->getMessage(), [
                'folder_name' => $folderName,
                'current_path' => $currentPath,
                'project_id' => $project->id,
                'original_path' => $request->input('current_path', ''),
            ]);
            
            return back()->with('error', 'Greška pri kreiranju foldera: ' . $e->getMessage());
        }
    }

    public function deleteFolder(Request $request)
    {
        $folderName = $request->input('folder_name');
        $currentPath = $request->input('current_path', '');
        
        // Ako je current_path URL, izvuci samo folder deo
        if (strpos($currentPath, 'folder/') !== false) {
            $currentPath = urldecode(Str::after($currentPath, 'folder/'));
        } else {
            // Nema "folder/" - znači je na root nivou
            $currentPath = '';
        }
        
        $currentPath = trim($currentPath, '/');
        
        // Dobavi projekat i disk
        $project = Project::find($request->project_id);
        
        if (!$project) {
            return back()->with('error', 'Projekat nije pronađen.');
        }
        
        try {
            $disk = (new ProjectStorage())->getDiskForProject($project);

            // Kreiraj punu putanju do foldera koji se briše
            $fullPath = $currentPath ? $currentPath . '/' . $folderName : $folderName;

            // Obriši folder
            $disk->deleteDirectory($fullPath);

            $cacheKey = "project:{$project->id}:folder:" . ($currentPath ?: 'root');
            Cache::forget($cacheKey);

            return back()->with('success', 'Folder "' . $folderName . '" je obrisan.');
            
        } catch (\Exception $e) {
            \Log::error("Greška pri brisanju foldera: " . $e->getMessage(), [
                'folder_name' => $folderName,
                'current_path' => $currentPath,
                'project_id' => $project->id,
            ]);
            
            return back()->with('error', 'Greška pri brisanju foldera: ' . $e->getMessage());
        }
    }

    public function renameFolder(Request $request)
    {
        $request->validate([
            'folder_name' => 'required|string',
            'new_name' => 'required|string|max:255',
        ]);

        $folderName = $request->input('folder_name');
        $newName = trim($request->input('new_name'));
        $currentPath = $request->input('current_path', '');

        // Debug input
        Log::debug('renameFolder called', [
            'project_id' => $request->project_id ?? null,
            'folder_name' => $folderName,
            'new_name' => $newName,
            'current_path_raw' => $request->input('current_path', ''),
        ]);

        if (strpos($currentPath, 'folder/') !== false) {
            $currentPath = urldecode(Str::after($currentPath, 'folder/'));
        } else {
            $currentPath = '';
        }
        $currentPath = trim($currentPath, '/');

        $project = Project::find($request->project_id);
        if (! $project) return back()->with('error', 'Projekat nije pronađen.');

        try {
            $oldPath = $currentPath ? trim($currentPath . '/' . $folderName, '/') : $folderName;
            $newPath = $currentPath ? trim($currentPath . '/' . $newName, '/') : $newName;

            // Find the structure folder and project folder mapping
            $structure = StructureFolder::where('path', $oldPath)->first();
            Log::debug('renameFolder structure lookup', ['oldPath' => $oldPath, 'structure_id' => $structure?->id]);
            if (! $structure) {
                return back()->with('error', 'Folder nije pronađen u strukturi.');
            }

            $projectFolder = ProjectFolder::where('project_id', $project->id)
                ->where('structure_folder_id', $structure->id)
                ->first();

            Log::debug('renameFolder projectFolder', ['project_folder_id' => $projectFolder?->id ?? null, 'google_folder_id' => $projectFolder->google_folder_id ?? null]);

                        // Attempt to ensure we have a Google Drive folder id (find or create on Drive) and rename there if possible
            $googleFolderId = $projectFolder->google_folder_id ?? null;

            if (empty($googleFolderId)) {
                try {
                    $googleAuth = app()->make(GoogleAuthController::class);
                    $drive = $googleAuth->getDriveServiceForProject($project);

                    Log::debug('renameFolder attempting drive lookup/create', ['oldPath' => $oldPath, 'project_id' => $project->id, 'parent_google_root' => $project->google_folder_id ?? 'root']);

                    if ($drive) {
                        $segments = array_filter(explode('/', $oldPath), fn($s) => strlen(trim($s)) > 0);
                        $parentId = $project->google_folder_id ?? 'root';

                        foreach ($segments as $seg) {
                            $q = sprintf("name = '%s' and mimeType = 'application/vnd.google-apps.folder' and '%s' in parents and trashed = false", addslashes($seg), $parentId);
                            $resp = $drive->files->listFiles(['q' => $q, 'fields' => 'files(id,name)']);
                            $files = $resp->getFiles();
                            $file = $files[0] ?? null;

                            if ($file) {
                                $parentId = $file->getId();
                            } else {
                                $meta = new DriveFile();
                                $meta->setName($seg);
                                $meta->setMimeType('application/vnd.google-apps.folder');
                                $meta->setParents([$parentId]);
                                $created = $drive->files->create($meta, ['fields' => 'id']);
                                $parentId = $created->id;
                            }
                        }

                        $googleFolderId = $parentId;

                        Log::debug('renameFolder created/mapped google id', ['googleFolderId' => $googleFolderId]);

                        $projectFolder = ProjectFolder::updateOrCreate(
                            ['project_id' => $project->id, 'structure_folder_id' => $structure->id],
                            ['google_folder_id' => $googleFolderId, 'folder_name' => $structure->name]
                        );
                    }
                } catch (Exception $e) {
                    Log::warning('Drive lookup/create failed for rename', ['error' => $e->getMessage(), 'oldPath' => $oldPath]);
                    Log::debug('renameFolder drive exception', ['exception' => $e]);
                }
            }

            if ($googleFolderId) {
                try {
                    $googleAuth = app()->make(GoogleAuthController::class);
                    $drive = $googleAuth->getDriveServiceForProject($project);

                    Log::debug('renameFolder performing drive rename', ['googleFolderId' => $googleFolderId, 'newName' => $newName]);

                    $fileMetadata = new DriveFile();
                    $fileMetadata->setName($newName);
                    $drive->files->update($googleFolderId, $fileMetadata, ['fields' => 'id, name']);
                } catch (Exception $e) {
                    Log::warning('Drive rename failed', ['error' => $e->getMessage(), 'googleFolderId' => $googleFolderId]);
                    Log::debug('renameFolder drive rename exception', ['exception' => $e]);
                }
            }             $googleFolderId = $projectFolder->google_folder_id ?? null;

            if (empty($googleFolderId)) {
                try {
                    $googleAuth = app()->make(GoogleAuthController::class);
                    $drive = $googleAuth->getDriveServiceForProject($project);

                    if ($drive) {
                        $segments = array_filter(explode('/', $oldPath), fn($s) => strlen(trim($s)) > 0);
                        $parentId = $project->google_folder_id ?? 'root';

                        foreach ($segments as $seg) {
                            $q = sprintf("name = '%s' and mimeType = 'application/vnd.google-apps.folder' and '%s' in parents and trashed = false", addslashes($seg), $parentId);
                            $resp = $drive->files->listFiles(['q' => $q, 'fields' => 'files(id,name)']);
                            $files = $resp->getFiles();
                            $file = $files[0] ?? null;

                            if ($file) {
                                $parentId = $file->getId();
                            } else {
                                $meta = new DriveFile();
                                $meta->setName($seg);
                                $meta->setMimeType('application/vnd.google-apps.folder');
                                $meta->setParents([$parentId]);
                                $created = $drive->files->create($meta, ['fields' => 'id']);
                                $parentId = $created->id;
                            }
                        }

                        $googleFolderId = $parentId;

                        $projectFolder = ProjectFolder::updateOrCreate(
                            ['project_id' => $project->id, 'structure_folder_id' => $structure->id],
                            ['google_folder_id' => $googleFolderId, 'folder_name' => $structure->name]
                        );
                    }
                } catch (Exception $e) {
                    Log::warning('Drive lookup/create failed for rename', ['error' => $e->getMessage(), 'oldPath' => $oldPath]);
                }
            }

            if ($googleFolderId) {
                try {
                    $googleAuth = app()->make(GoogleAuthController::class);
                    $drive = $googleAuth->getDriveServiceForProject($project);

                    $fileMetadata = new DriveFile();
                    $fileMetadata->setName($newName);
                    $drive->files->update($googleFolderId, $fileMetadata, ['fields' => 'id, name']);
                } catch (Exception $e) {
                    Log::warning('Drive rename failed', ['error' => $e->getMessage(), 'googleFolderId' => $googleFolderId]);
                }
            }

            // Update structure folder path and name and all descendants paths
            $oldPrefix = $oldPath;
            $newPrefix = $newPath;

            // Update the target structure folder
            $structure->name = $newName;
            $structure->path = $newPath;
            $structure->save();

            // Update any descendant structure folders paths that start with old prefix
            StructureFolder::where('path', 'like', $oldPrefix . '/%')->get()->each(function ($sub) use ($oldPrefix, $newPrefix) {
                $sub->path = preg_replace('#^' . preg_quote($oldPrefix, '#') . '#', $newPrefix, $sub->path);
                $sub->save();
            });

            // Clear cache for this project folder listing
            Cache::forget("project:{$project->id}:folder:" . ($currentPath ?: 'root'));

            return back()->with('success', 'Folder uspešno preimenovan.');
        } catch (Exception $e) {
            Log::error('Greška pri preimenovanju foldera: ' . $e->getMessage(), ['exception' => $e]);
            return back()->with('error', 'Greška pri preimenovanju foldera: ' . $e->getMessage());
        }
    }
}

