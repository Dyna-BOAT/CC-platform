<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RacunNaloga extends Model
{
    use HasFactory;

    protected $table = 'racuni_naloga';

    protected $fillable = [
        'nalog_id',
        'broj_racuna',
        'datum_racuna',
        'iznos',
        'dobavljac',
        'attachment',
        'created_by',
    ];

    protected $casts = [
        'datum_racuna' => 'date',
        'iznos' => 'decimal:2',
    ];

    public function nalog()
    {
        return $this->belongsTo(Nalog::class, 'nalog_id');
    }
}
