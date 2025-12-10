<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class File extends Model
{
    public $fillable = ['name', 'path', 'mime_type', 'structure_folder_id'];

    /**
     * File pripada jednom folderu
     */
    public function folder()
    {
        return $this->belongsTo(StructureFolder::class, 'structure_folder_id');
    }

    /**
     * Status fajla po korisniku (pivot tabela file_user_status)
     * Kolone: id, file_id, user_id, status, color, timestamps
     */
    public function statuses()
    {
        return $this->hasMany(FileUserStatus::class, 'file_id');
    }

    /**
     * Status fajla za određenog korisnika
     */
    public function statusForUser($userId)
    {
        return $this->statuses()->where('user_id', $userId)->first();
    }

    /**
     * Role pristupa fajlu preko foldera
     */
    public function roles()
    {
        return $this->folder->roles();
    }

    /**
     * Alarmi fajla preko foldera
     */
    public function alarms()
    {
        return $this->folder->alarms();
    }
}
