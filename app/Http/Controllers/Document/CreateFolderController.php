<?php

namespace App\Http\Controllers\Document;

use App\Http\Adapter\ProjectStorage;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ProjectController;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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

        if (strpos($currentPath, 'folder/') !== false) {
            $currentPath = urldecode(\\Illuminate\\Support\\Str::after($currentPath, 'folder/'));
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
            $structure = \\App\\Models\\StructureFolder::where('path', $oldPath)->first();
            if (! $structure) {
                return back()->with('error', 'Folder nije pronađen u strukturi.');
            }

            $projectFolder = \\App\\Models\\ProjectFolder::where('project_id', $project->id)
                ->where('structure_folder_id', $structure->id)
                ->first();

            // If we have a Google Drive folder id, rename it via Drive API
            if ($projectFolder && $projectFolder->google_folder_id) {
                $googleAuth = app()->make(\\App\\Http\\Controllers\\GoogleAuthController::class);
                $drive = $googleAuth->getDriveServiceForProject($project);

                $fileMetadata = new \\Google\\Service\\Drive\\DriveFile();
                $fileMetadata->setName($newName);
                $drive->files->update($projectFolder->google_folder_id, $fileMetadata, ['fields' => 'id, name']);
            }

            // Update structure folder path and name and all descendants paths
            $oldPrefix = $oldPath;
            $newPrefix = $newPath;

            // Update the target structure folder
            $structure->name = $newName;
            $structure->path = $newPath;
            $structure->save();

            // Update any descendant structure folders paths that start with old prefix
            \\App\\Models\\StructureFolder::where('path', 'like', $oldPrefix . '/%')->get()->each(function ($sub) use ($oldPrefix, $newPrefix) {
                $sub->path = preg_replace('#^' . preg_quote($oldPrefix, '#') . '#', $newPrefix, $sub->path);
                $sub->save();
            });

            // Clear cache for this project folder listing
            \\Illuminate\\Support\\Facades\\Cache::forget("project:{$project->id}:folder:" . ($currentPath ?: 'root'));

            return back()->with('success', 'Folder uspešno preimenovan.');
        } catch (\\Exception $e) {
            \\Log::error('Greška pri preimenovanju foldera: ' . $e->getMessage(), ['exception' => $e]);
            return back()->with('error', 'Greška pri preimenovanju foldera: ' . $e->getMessage());
        }
    }
}
