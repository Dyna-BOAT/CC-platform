<?php

namespace App\Models\Kategorije;

use App\Models\ListaPonuda;
use Illuminate\Database\Eloquent\Model;

class VrstaRadova extends Model
{
    protected $table = 'vrsta_radovas';

    protected $fillable = ['grupa_radova_id', 'naziv', 'opis', 'sifra'];

    public function grupa()
    {
        return $this->belongsTo(GrupaRadova::class, 'grupa_radova_id');
    }

    public function pozicije()
    {
        return $this->hasMany(PozicijaRadova::class);
    }

    public function listePonuda()
    {
    return $this->belongsToMany(
        ListaPonuda::class,
        'lista_ponuda_vrste_radova',
        'lista_ponuda_id',
        'vrsta_radova_id'
    );
    }
}
