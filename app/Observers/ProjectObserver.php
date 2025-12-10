<?php
namespace App\Observers;

use App\Models\Project;
use App\Models\StructureFolder;

class ProjectObserver
{
    public function created(Project $project) {

        // if (empty($project->add_deafult_fodlers)) return;
        
        // $structureFolders = StructureFolder::all();
        // dd($structureFolders);
        
        // foreach ($structureFolders as $folder) {
        //     $project->folders()->create([
        //         'strucutre_folder_id' => $folder->id,
        //     ]);
        // }
    }
}