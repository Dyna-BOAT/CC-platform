<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnexUgovorPodizvodjac extends Model
{
    use HasFactory;

    protected $table = 'ugovor_podizvodjac_aneksi';

    protected $fillable = [
        'ugovor_podizvodjac_id',
        'original_name',
        'path',
        'storage_disk',
        'user_id'
    ];

    public function ugovor()
    {
        return $this->belongsTo(UgovorPodizvodjac::class, 'ugovor_podizvodjac_id');
    }
}
