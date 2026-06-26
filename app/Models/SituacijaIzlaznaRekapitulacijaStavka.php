<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SituacijaIzlaznaRekapitulacijaStavka extends Model
{
    protected $table = 'situacija_izlazna_rekapitulacija_stavkas';

    protected $fillable = [
        'situacija_izlazna_id',
        'sort_order',
        'naziv',
        'iznos',
    ];

    protected $casts = [
        'iznos' => 'decimal:4',
    ];

    public function situacija()
    {
        return $this->belongsTo(SituacijaIzlazna::class, 'situacija_izlazna_id');
    }
}
