<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PodugovaranjeDocument extends Model
{
    protected $table = 'podugovaranja_documents';

    protected $fillable = [
        'project_id', 'supplier_id', 'user_id', 'type', 'original_name', 'path', 'storage_disk', 'version'
    ];

    public function dinamika()
    {
        return $this->belongsToMany(DinamikaIzvodjenja::class, 'podugovaranja_dinamika', 'document_id', 'dinamika_stavka_id');
    }
}
