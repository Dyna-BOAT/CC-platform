<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;

class FolderRole extends Model
{
    protected $fillable = ['folder_project_id', 'role_id'];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }
}
