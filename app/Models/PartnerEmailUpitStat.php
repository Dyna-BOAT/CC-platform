<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PartnerEmailUpitStat extends Model
{
    protected $fillable = [
        'poslovni_partner_id',
        'email',
        'sent_count',
        'last_sent_at',
    ];

    protected $casts = [
        'sent_count' => 'integer',
        'last_sent_at' => 'datetime',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }
}
