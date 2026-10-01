<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferComparisonViewPref extends Model
{
    protected $fillable = [
        'user_id',
        'offer_comparison_id',
        'prefs',
    ];

    protected $casts = [
        'prefs' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(OfferComparison::class, 'offer_comparison_id');
    }
};
