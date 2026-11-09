<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferComparisonLineValue extends Model
{
    public const STATUS_OK = 'ok';
    public const STATUS_CHANGED = 'changed';
    public const STATUS_MISSING = 'missing';
    public const STATUS_ADDED = 'added';

    protected $fillable = [
        'offer_comparison_line_id',
        'offer_comparison_bid_id',
        'status',
        'kolicina',
        'cena',
        'ukupno',
        'opis',
        'isporuka',
        'excel_headers',
        'excel_cells',
    ];

    protected $casts = [
        'kolicina' => 'float',
        'cena' => 'float',
        'ukupno' => 'float',
        'excel_headers' => 'array',
        'excel_cells' => 'array',
    ];

    public function line(): BelongsTo
    {
        return $this->belongsTo(OfferComparisonLine::class, 'offer_comparison_line_id');
    }

    public function bid(): BelongsTo
    {
        return $this->belongsTo(OfferComparisonBid::class, 'offer_comparison_bid_id');
    }

    public function cssClass(): string
    {
        return match ($this->status) {
            self::STATUS_CHANGED => 'oc-cell-changed',
            self::STATUS_MISSING => 'oc-cell-missing',
            self::STATUS_ADDED => 'oc-cell-added',
            default => 'oc-cell-ok',
        };
    }
}
