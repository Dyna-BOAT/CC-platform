<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Alarm extends Model
{
    protected $fillable = [
        'message',
        'color',
        'project_folder_id',
        'project_id',
        'role_id',
        'user_id',
        'seen_at',
    ];

    // 🔗 Folder kome pripada alarm
    public function structureFolder()
    {
        return $this->belongsTo(StructureFolder::class);
    }

    // 🔗 Folder kome pripada alarm
    public function projectFolder()
    {
        return $this->belongsTo(ProjectFolder::class);
    }

    // 🔗 Projekat kome pripada alarm
    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    // 🔗 Korisnik kome je dodeljen alarm (ako je vezan za usera)
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
