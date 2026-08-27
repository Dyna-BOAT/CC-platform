<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DinamikaZavisnost extends Model
{
    protected $table = 'dinamika_zavisnosti';

    protected $fillable = [
        'from_dinamika_id',
        'to_dinamika_id',
        'type',
        'lag_days',
    ];

    protected $casts = [
        'from_dinamika_id' => 'integer',
        'to_dinamika_id' => 'integer',
        'lag_days' => 'integer',
    ];

    public function fromDinamika()
    {
        return $this->belongsTo(DinamikaIzvodjenja::class, 'from_dinamika_id');
    }

    public function toDinamika()
    {
        return $this->belongsTo(DinamikaIzvodjenja::class, 'to_dinamika_id');
    }
}
