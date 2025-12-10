<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;

class StructureFolder extends Model
{
    public $fillable = ['name', 'path'];

    /**
     * Folder može pripadati više projekata (many-to-many)
     */
    public function projects()
    {
        return $this->belongsTo(Project::class);
        // return $this->belongsTo(Project::class, 'folder_project', 'folder_id', 'project_id');
    }

    /**
     * Folder može imati više rola (ko može pristupiti)
     */
    public function roles()
    {
        return $this->belongsToMany(Role::class, 'folder_roles', 'folder_name', 'role_id');
    }                                                                                                                                                                                                                                                                                                                                                        

    /**
     * Folder može imati više fajlova
     */
    public function files()
    {
        return $this->hasMany(File::class, 'structure_folder_id');
    }

    /**
     * Folder može imati više alarma
     */
    public function alarms()
    {
        return $this->hasMany(Alarm::class);
    }

     /**
     * Subfolders preko path-a
     */
    // public function subfolders()
    // {
    //     return $this->hasMany(StructureFolder::class, 'path', 'path')
    //                 ->where('path', 'like', $this->path . '/%');
    // }

    // /**
    //  * Status fajlova u folderu po korisniku
    //  */
    // public function fileStatuses()
    // {
    //     return $this->hasManyThrough(
    //         FileUserStatus::class,
    //         File::class,
    //         'structure_folder_id', // foreign key on files table
    //         'file_id',             // foreign key on file_user_status table
    //         'id',                  // local key on folders
    //         'id'                   // local key on files
    //     );
    // }

    // /**
    //  * Status za određenog korisnika
    //  */
    // public function statusForUser($userId)
    // {
    //     return $this->fileStatuses()->where('user_id', $userId)->get();
    // }

        /**
     * Status fajlova za određenog korisnika
     */
    public function statusForUser($userId)
    {
        return $this->fileStatuses()->where('user_id', $userId)->get();
    }

    /**
     * Vraća folder sa svim podfolderima i fajlovima rekurzivno
     */
    public function loadRecursive($userId)
    {
        return [
            'id'        => $this->id,
            'name'      => $this->name,
            'path'      => $this->path,
            'projects'  => $this->projects()->get()->map(fn($p) => ['id' => $p->id, 'name' => $p->name]),
            'files'     => $this->files()->get()->map(function($file) use ($userId) {
                $status = $file->statuses()->where('user_id', $userId)->first();
                return [
                    'id'    => $file->id,
                    'name'  => $file->name,
                    'status'=> $status?->status ?? null,
                    'color' => $status?->color ?? null,
                ];
            }),
            'subfolders'=> $this->subfolders()->get()->map(fn($sub) => $sub->loadRecursive($userId))
        ];
    }
}
