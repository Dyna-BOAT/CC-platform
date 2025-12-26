<?php

namespace App\Models\Kategorije;

use App\Models\ListaPonuda;
use Illuminate\Database\Eloquent\Model;

class PozicijaRadova extends Model
{
    protected $table = 'pozicija_radovas';

    protected $fillable = [
        'vrsta_radova_id',
        'naziv',
        'sifra',
        'opis',
        'jedinica_mere'
    ];

    public function vrsta()
    {
        return $this->belongsTo(VrstaRadova::class, 'vrsta_radova_id');
    }

    public function listePonuda()
    {
        return $this->belongsToMany(
            ListaPonuda::class,
            'lista_ponuda_pozicije_radova',
            'lista_ponuda_id', 
            'pozicija_radova_id'
        );
    }

}
