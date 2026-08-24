<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UgovorGkKolicinaRealizacija extends Model
{
    protected $table = 'ugovor_gk_kolicina_realizacijas';

    protected $fillable = [
        'ugovor_gk_kolicina_id',
        'mesec',
        'kolicina',
    ];

    protected $casts = [
        'kolicina' => 'decimal:4',
    ];

    public function gkKolicina(): BelongsTo
    {
        return $this->belongsTo(UgovorGkKolicina::class, 'ugovor_gk_kolicina_id');
    }
}
