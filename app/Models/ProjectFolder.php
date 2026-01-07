<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

class ProjectFolder extends Model
{
    protected $fillable = ['project_id', 'structure_folder_id', 'google_folder_id'];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function structureFolder()
    {
        return $this->belongsTo(StructureFolder::class);
    }

    public function roles()
    {
        return $this->belongsToMany( Role::class, 'folder_roles', 'project_folder_id', 'role_id'
        );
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
}
// Proveriti da li je potrebno dodati metode za subfoldere i fileStatuses kao u StructureFolder modelu.