<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenderIzvodjenjeDokument extends Model
{
    protected $table = 'tender_izvodjenje_dokumenta';

    protected $fillable = [
        'tender_id',
        'path',
        'name',
        'file_id',
        'za_izvodjenje',
        'je_predmer',
        'marked_by',
    ];

    protected $casts = [
        'za_izvodjenje' => 'boolean',
        'je_predmer' => 'boolean',
    ];

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }
}
