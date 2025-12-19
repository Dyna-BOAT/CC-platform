<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnalizaFile extends Model
{
    use HasFactory;

    protected $fillable = [
        'filename',
        'google_file_id',
        'tender_id',
        'grupa_radova_id',
    ];

    public function ponude()
    {
        return $this->belongsToMany(ListaPonuda::class, 'analiza_file_ponuda', 'analiza_file_id', 'lista_ponuda_id');
    }
}