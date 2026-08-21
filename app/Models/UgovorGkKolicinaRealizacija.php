<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UgovorGkKolicinaRealizacija extends Model
{
    protected $table = 'ugovor_gk_kolicina_realizacijas';

    protected $fillable = [
        'ugovor_gk_kolicina_id',
        'situacija_ulazna_id',
        'kolicina',
    ];

    protected $casts = [
        'kolicina' => 'decimal:4',
    ];

    public function gkKolicina(): BelongsTo
    {
        return $this->belongsTo(UgovorGkKolicina::class, 'ugovor_gk_kolicina_id');
    }

    public function situacijaUlazna(): BelongsTo
    {
        return $this->belongsTo(SituacijaUlazna::class, 'situacija_ulazna_id');
    }
}
