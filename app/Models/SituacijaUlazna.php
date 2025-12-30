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
        'project_id',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'file_path',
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
