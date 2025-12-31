<?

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
        $currentPath = urldecode(Str::after(request()->current_path, 'folder/')) ?: '';
        // dd($currentPath);
        $project = Project::find($request->project_id);
        $disk = (new ProjectStorage())->getDiskForProject($project);
        $fullPath = trim($currentPath . '/' . $folderName, '/');

        if (!$disk->exists($fullPath)) {
            $disk->makeDirectory($fullPath ?? '');
        }

        $cacheKey = "project:{$project->id}:folder:" . ($currentPath ?: 'root');
        Cache::forget($cacheKey);

        $panelController = new ProjectController();
        $panelController->folder($project, $currentPath);

        return back()->with('success', 'Folder "' . $folderName . '" je kreiran.');
    }

    public function deleteFolder(Request $request)
    {
        $folderName = $request->input('folder_name');

        $currentPath = urldecode(Str::after($request->current_path, 'folder/')) ?: '';
        // npr. "000 Administracija/040 Ugovori"
        // dd($currentPath);
        // Dobavi projekat i disk
        $project = Project::find($request->project_id);
        $disk = (new ProjectStorage())->getDiskForProject($project);

        // Kreiraj punu putanju do foldera koji se briše
        $fullPath = $currentPath ? $currentPath . '/' . $folderName : $folderName;
        // dd($fullPath);

        // Proveri da li postoji i obriši
        if ($disk->exists($fullPath)) {
            $disk->deleteDirectory($fullPath);

            $cacheKey = "project:{$project->id}:folder:" . ($currentPath ?: 'root');
            Cache::forget($cacheKey);

            $panelController = new ProjectController();
            $panelController->folder($project, $currentPath);

            return back()->with('success', 'Folder "' . $folderName . '" je obrisan.');
        } else {
            return back()->withErrors('Folder "' . $folderName . '" nije pronađen.');
        }
    }
}
