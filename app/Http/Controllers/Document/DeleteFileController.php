<?php

namespace App\Http\Controllers\Document;

use Google\Service\Drive as GoogleServiceDrive;

use App\Http\Adapter\ProjectStorage;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\AuthorizesProjectFolderAccess;
use App\Models\File;
use App\Models\PonudaDokument;
use App\Models\PlanUgovaranjaFile;
use App\Models\AnalizaFile;
use App\Models\UgovorInvestitor;
use App\Models\Project;
use App\Support\ProjectFolderCache;
use Google\Exception as GoogleException;
use Google\Service\Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DeleteFileController extends Controller
{
    use AuthorizesProjectFolderAccess;

    public function deleteFile(Request $request)
    {
        $project = Project::find($request->project_id);
        if (! $project) {
            abort(404, 'Projekat nije pronađen.');
        }

        $currentPath = urldecode(Str::after($request->current_path, 'folder/')) ?: '';
        $currentPath = trim($currentPath, '/');
        $this->authorizeProjectFolderAccess($project, $currentPath);

        $client = new \Google\Client();
        $client->setClientId($project->google_client_id);
        $client->setClientSecret($project->google_client_secret);
        $client->refreshToken($project->google_refresh_token);

        $service = new GoogleServiceDrive($client);

        try {
            $service->files->delete($request->file_id);
            // Remove DB references to this Google Drive file
            File::where('google_file_id', $request->file_id)->delete();
            PonudaDokument::where('google_file_id', $request->file_id)->delete();
            PlanUgovaranjaFile::where('google_file_id', $request->file_id)->delete();
            AnalizaFile::where('google_file_id', $request->file_id)->delete();
            // For UgovorInvestitor keep the record but null the reference
            UgovorInvestitor::where('ugovor_dokument_google_file_id', $request->file_id)
                ->update(['ugovor_dokument_google_file_id' => null]);
            ProjectFolderCache::forget($project->id, $currentPath);
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => true, 'message' => 'Fajl je obrisan i keš osvežen.']);
            }
            return back()->with('success', 'Fajl je obrisan i keš osvežen.');
        } catch (GoogleException $e) {
            \Log::error('Google Drive delete failed: ' . $e->getMessage());
            return back()->with('error', 'Greška pri brisanju fajla na Google Drive: ' . $e->getMessage());
        } catch (\Exception $e) {
            \Log::error('Failed removing DB references for google_file_id ' . $request->file_id . ': ' . $e->getMessage());
            return back()->with('error', 'Faj je obrisan sa Drive-a, ali nije moguće obrisati lokalne reference: ' . $e->getMessage());
        }
    }
}
