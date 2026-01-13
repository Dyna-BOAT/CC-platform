<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SituacijaUlazna extends Model
{
    protected $table = 'situacija_ulazna';

    protected $fillable = [
        'naziv',
        'opis',
        'bar',
        'datum',
        'datum_izdavanja',
        'datum_naplate',
        'valuta',
        'procenat_izvedenih_radova',
        'project_id',
        'kooperant_id',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'file_path',
    ];

    protected $casts = [
        'datum' => 'date',
        'datum_izdavanja' => 'date',
        'datum_naplate' => 'date',
        'procenat_izvedenih_radova' => 'decimal:2',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function grupaRadova()
    {
        return $this->belongsTo(\App\Models\Kategorije\GrupaRadova::class);
    }

    public function vrstaRadova()
    {
        return $this->belongsTo(\App\Models\Kategorije\VrstaRadova::class);
    }

    public function pozicijaRadova()
    {
        return $this->belongsTo(\App\Models\Kategorije\PozicijaRadova::class);
    }
    public function kooperant()
    {
        return $this->belongsTo(PoslovniPartner::class, 'kooperant_id');
    }
}
