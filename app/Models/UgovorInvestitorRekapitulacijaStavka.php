<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UgovorInvestitorRekapitulacijaStavka extends Model
{
    protected $table = 'ugovor_investitor_rekapitulacija_stavkas';

    protected $fillable = [
        'ugovor_investitor_id',
        'sort_order',
        'naziv',
        'iznos',
        'procenat',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'iznos' => 'decimal:2',
        'procenat' => 'decimal:2',
    ];

    public function ugovorInvestitor(): BelongsTo
    {
        return $this->belongsTo(UgovorInvestitor::class, 'ugovor_investitor_id');
    }
}
