<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

class FolderRole extends Model
{
    protected $fillable = ['path', 'role_id', 'project_id', 'folder_id', 'role_group'];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }
}
