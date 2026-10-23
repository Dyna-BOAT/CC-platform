<?php

namespace App\Http\Controllers\Document;

use App\Http\Adapter\ProjectStorage;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesProjectFolderAccess;
use App\Http\Controllers\GoogleAuthController;
use App\Http\Controllers\ProjectController;
use App\Models\Project;
use App\Models\ProjectFolder;
use App\Models\StructureFolder;
use Exception;
use Google\Service\Drive\DriveFile;
use Illuminate\Http\Request;
use App\Support\ProjectFolderCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;


class CreateFolderController extends Controller
{
    use AuthorizesProjectFolderAccess;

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

        $fullPath = $currentPath ? trim($currentPath . '/' . $folderName, '/') : $folderName;
        $folderAccess = app(ProjectController::class);
        if (! $folderAccess->userCanCreateFolder(auth()->user(), $currentPath, $project)
            || ! $folderAccess->userCanCreateFolder(auth()->user(), $fullPath, $project)) {
            return back()->with('error', 'Nemate pravo da pravite folder na ovom mestu.');
        }

        try {
            $disk = (new ProjectStorage())->getDiskForProject($project);

            // Direktno kreiraj folder
            $disk->makeDirectory($fullPath);

            try {
                StructureFolder::firstOrCreate(
                    ['path' => $fullPath],
                    ['name' => $folderName]
                );
            } catch (\Throwable) {
            }

            ProjectFolderCache::forget($project->id, $currentPath);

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

        $fullPath = $currentPath ? trim($currentPath . '/' . $folderName, '/') : $folderName;
        $this->authorizeProjectFolderAccess($project, $fullPath);
        
        try {
            $disk = (new ProjectStorage())->getDiskForProject($project);

            // Obriši folder
            $disk->deleteDirectory($fullPath);

            ProjectFolderCache::forget($project->id, $currentPath);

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

        $oldPath = $currentPath ? trim($currentPath . '/' . $folderName, '/') : $folderName;
        $this->authorizeProjectFolderAccess($project, $oldPath);

        try {
            $newPath = $currentPath ? trim($currentPath . '/' . $newName, '/') : $newName;

            // Find structure folder mapping if exists (do NOT hard-fail if missing)
            $structure = StructureFolder::where('path', $oldPath)->first();
            Log::debug('renameFolder structure lookup', ['oldPath' => $oldPath, 'structure_id' => $structure?->id]);

            // Pure path-based Drive lookup (no DB writes). Traverse the path on Drive
            // and rename the folder if found. Do NOT create missing folders or update
            // ProjectFolder mapping when operating in "pure path" mode.
            try {
                $googleAuth = app()->make(GoogleAuthController::class);
                $drive = $googleAuth->getDriveServiceForProject($project);

                if (! $drive) {
                    Log::warning('Drive service not available for renameFolder (path-based)', ['project_id' => $project->id]);
                    return back()->with('error', 'Google Drive nije dostupan za ovaj projekat.');
                }

                $segments = array_filter(explode('/', $oldPath), fn($s) => strlen(trim($s)) > 0);
                $parentId = $project->google_folder_id ?? 'root';
                $found = true;

                foreach ($segments as $seg) {
                    $q = sprintf("name = '%s' and mimeType = 'application/vnd.google-apps.folder' and '%s' in parents and trashed = false", addslashes($seg), $parentId);
                    $resp = $drive->files->listFiles(['q' => $q, 'fields' => 'files(id,name)']);
                    $files = $resp->getFiles();
                    $file = $files[0] ?? null;

                    if ($file) {
                        $parentId = $file->getId();
                    } else {
                        // If any segment is missing on Drive, abort (pure path mode)
                        $found = false;
                        Log::warning('renameFolder path segment not found on Drive', ['segment' => $seg, 'parent' => $parentId, 'oldPath' => $oldPath]);
                        break;
                    }
                }

                if (! $found) {
                    return back()->with('error', 'Nije pronađen odgovarajući Google folder za dati path: ' . $oldPath);
                }

                $googleFolderId = $parentId;

                // Perform rename on Drive
                try {
                    $fileMetadata = new DriveFile();
                    $fileMetadata->setName($newName);
                    $drive->files->update($googleFolderId, $fileMetadata, ['fields' => 'id,name']);
                    Log::info('renameFolder path-based success', ['project_id' => $project->id, 'oldPath' => $oldPath, 'newPath' => $newPath, 'googleFolderId' => $googleFolderId]);
                } catch (Exception $e) {
                    Log::warning('Drive rename failed (path-based)', ['error' => $e->getMessage(), 'googleFolderId' => $googleFolderId]);
                    return back()->with('error', 'Greška pri promeni imena foldera na Google Drive: ' . $e->getMessage());
                }
            } catch (Exception $e) {
                Log::warning('Drive path-based lookup failed', ['error' => $e->getMessage(), 'oldPath' => $oldPath]);
                return back()->with('error', 'Greška pri traženju foldera na Google Drive.');
            }

            // Update/create structure folder path and name and all descendants paths
            $oldPrefix = $oldPath;
            $newPrefix = $newPath;

            // Ensure the target structure folder exists locally
            if (! $structure) {
                $structure = StructureFolder::create([
                    'name' => $newName,
                    'path' => $newPath,
                ]);
            } else {
                $structure->name = $newName;
                $structure->path = $newPath;
                $structure->save();
            }

            // Update any descendant structure folders paths that start with old prefix
            StructureFolder::where('path', 'like', $oldPrefix . '/%')->get()->each(function ($sub) use ($oldPrefix, $newPrefix) {
                $sub->path = preg_replace('#^' . preg_quote($oldPrefix, '#') . '#', $newPrefix, $sub->path);
                $sub->save();
            });

            // Clear cache for this project folder listing
            ProjectFolderCache::forget($project->id, $currentPath);

            return back()->with('success', 'Folder uspešno preimenovan.');
        } catch (Exception $e) {
            Log::error('Greška pri preimenovanju foldera: ' . $e->getMessage(), ['exception' => $e]);
            return back()->with('error', 'Greška pri preimenovanju foldera: ' . $e->getMessage());
        }
    }
}

