<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Project;
use App\Models\File as FileModel;

class DriveFileController extends Controller
{
    public function rename(Request $request, Project $project, $fileId)
    {
        $request->validate([
            'new_name' => 'required|string|max:255',
        ]);

        $user = auth()->user();
        if (! $user || ! $user->hasRole(['superadmin', 'admin'])) {
            abort(403);
        }

        $newName = trim($request->input('new_name'));
        if ($newName === '') {
            return redirect()->back()->with('error', 'Naziv dokumenta ne može biti prazan.');
        }

        try {
            $googleAuth = app()->make(\App\Http\Controllers\GoogleAuthController::class);
            $drive = $googleAuth->getDriveServiceForProject($project);

            $fileMetadata = new \Google\Service\Drive\DriveFile();
            $fileMetadata->setName($newName);

            $drive->files->update($fileId, $fileMetadata, ['fields' => 'id, name']);

            FileModel::where('google_file_id', $fileId)->update(['name' => $newName]);

            $folderPath = request()->input('current_path_folder', '');
        \Illuminate\Support\Facades\Cache::forget("project:{$project->id}:folder:" . ($folderPath ?: 'root'));

            return redirect()->back()->with('success', 'Dokument uspešno preimenovan.');
        } catch (\Exception $e) {
            \Log::error('Drive rename failed: '.$e->getMessage());
            return redirect()->back()->with('error', 'Greška pri preimenovanju dokumenta: ' . $e->getMessage());
        }
    }
}