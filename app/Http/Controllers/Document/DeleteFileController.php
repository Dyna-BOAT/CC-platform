<?php

namespace App\Http\Controllers\Document;

use Google\Service\Drive as GoogleServiceDrive;

use App\Http\Adapter\ProjectStorage;
use App\Http\Controllers\Controller;
use App\Models\File;
use App\Models\Project;
use Google\Exception as GoogleException;
use Google\Service\Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class DeleteFileController extends Controller
{
    public function deleteFile(Request $request)
    {
        $project = Project::find($request->project_id);
        $currentPath = urldecode(Str::after($request->current_path, 'folder/')) ?: '';

        $client = new \Google\Client();
        $client->setClientId($project->google_client_id);
        $client->setClientSecret($project->google_client_secret);
        $client->refreshToken($project->google_refresh_token);

        $service = new GoogleServiceDrive($client);

        try {
            $service->files->delete($request->file_id);
            // File::where('google_file_id', $request->file_id)->delete();
            $cacheKey = "project:{$project->id}:folder:" . ($currentPath ?: 'root');
            Cache::forget($cacheKey);
            return back()->with('success', 'Fajl je obrisan i keš osvežen.');
        } catch (GoogleException $e) {
        }
    }
}
