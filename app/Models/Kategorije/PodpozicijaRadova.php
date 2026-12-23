<?php

namespace App\Models\Kategorije;

use App\Models\ListaPonuda;
use Illuminate\Database\Eloquent\Model;

class PodpozicijaRadova extends Model
{
    protected $table = 'podpozicija_radovas';

    protected $fillable = [
        'vrsta_radova_id',
        'pozicija_radova_id',
        'sifra',
        'naziv',
    ];

    public function vrsta()
    {
        return $this->belongsTo(VrstaRadova::class, 'vrsta_radova_id');
    }

    public function pozicija()
    {
        return $this->belongsTo(PozicijaRadova::class, 'pozicija_radova_id');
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
