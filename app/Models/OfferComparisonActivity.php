<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferComparisonActivity extends Model
{
    protected $fillable = [
        'offer_comparison_id',
        'project_id',
        'tender_id',
        'user_id',
        'action',
        'comment',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(OfferComparison::class, 'offer_comparison_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
