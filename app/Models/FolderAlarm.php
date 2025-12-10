<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FolderAlarm extends Model
{
    protected $fillable = ['tender_folder_id', 'name', 'description', 'active'];

    // Veza prema tender folderu
    public function tenderFolder()
    {
        return $this->belongsTo(TenderFolder::class);
    }
}