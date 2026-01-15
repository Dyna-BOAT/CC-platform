<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenderFolder extends Model
{
    protected $fillable = ['tender_id', 'name', 'path'];

    public function tender()
    {
        return $this->belongsTo(Tender::class);
    }

    public function roles()
    {
        return $this->hasMany(FolderRole::class);
    }

    public function alarms()
    {
        return $this->hasMany(FolderAlarm::class);
    }

    public function structureFolder()
    {
        return $this->belongsTo(StructureFolder::class, 'structure_folder_id');
    }
}