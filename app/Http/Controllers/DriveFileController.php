<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Project;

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

        $newName = $request->input('new_name');

        try {
            // Get the existing Drive service/client from your GoogleAuthController.
            // Adjust method name if your controller exposes a different helper.
            $googleAuth = app()->make(\App\Http\Controllers\GoogleAuthController::class);
            $drive = $googleAuth->getDriveService(); // <-- your existing method

            $fileMetadata = new \Google_Service_Drive_DriveFile();
            $fileMetadata->setName($newName);

            $drive->files->update($fileId, $fileMetadata, ['supportsAllDrives' => true]);

            return redirect()->back()->with('success', 'Fajl uspešno preimenovan.');
        } catch (\Exception $e) {
            \Log::error('Drive rename failed: '.$e->getMessage());
            return redirect()->back()->with('error', 'Greška pri preimenovanju fajla.');
        }
    }
}