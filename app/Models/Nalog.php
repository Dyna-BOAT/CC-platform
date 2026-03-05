<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Nalog extends Model
{
    use HasFactory;

    protected $table = 'nalogs';

    protected $fillable = [
        'nalog',
        'datum_naloga',
        'projekat',
        'dokument',
        'naziv_konta',
        'opis',
        'created_by',
    ];

    protected $casts = [
        'datum_naloga' => 'date',
    ];
}
