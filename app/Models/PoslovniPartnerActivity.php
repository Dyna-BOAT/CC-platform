<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PoslovniPartnerActivity extends Model
{
    protected $fillable = [
        'poslovni_partner_id',
        'kontakt_osoba_id',
        'user_id',
        'action',
        'comment',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }

    public function kontakt(): BelongsTo
    {
        return $this->belongsTo(KontaktOsoba::class, 'kontakt_osoba_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
