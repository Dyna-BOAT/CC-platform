<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DriveNotification extends Model
{
    protected $fillable = [
        'project_id',
        'folder_id',
        'file_name',
        'file_id',
        'type',
        'sent_at'
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function folder()
    {
        return $this->belongsTo(StructureFolder::class, 'folder_id');
    }
}
