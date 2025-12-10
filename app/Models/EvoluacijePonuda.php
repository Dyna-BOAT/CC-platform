<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EvoluacijePonuda extends Model
{
        use HasFactory;

    protected $fillable = ['lista_ponuda_id', 'naziv', 'komentar', 'ocena'];

    public function listaPonuda()
    {
        return $this->belongsTo(ListaPonuda::class, 'lista_ponuda_id');
    }
}
