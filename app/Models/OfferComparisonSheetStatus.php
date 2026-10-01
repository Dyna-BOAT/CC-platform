<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferComparisonSheetStatus extends Model
{
    protected $fillable = [
        'offer_comparison_id',
        'source_key',
        'offer_comparison_bid_id',
        'sheet_name',
        'is_ready',
        'ready_by',
        'ready_at',
        'worked_by',
        'worked_at',
        'worker_ids',
    ];

    protected $casts = [
        'is_ready' => 'boolean',
        'ready_at' => 'datetime',
        'worked_at' => 'datetime',
        'worker_ids' => 'array',
    ];

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(OfferComparison::class, 'offer_comparison_id');
    }

    public function bid(): BelongsTo
    {
        return $this->belongsTo(OfferComparisonBid::class, 'offer_comparison_bid_id');
    }

    public function readyByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ready_by');
    }

    public function workedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'worked_by');
    }

    public static function predmerKey(): string
    {
        return 'predmer';
    }

    public static function bidKey(int $bidId): string
    {
        return 'bid:'.$bidId;
    }

    public static function lookupKey(string $sourceKey, string $sheet): string
    {
        return $sourceKey.'|'.$sheet;
    }
}
