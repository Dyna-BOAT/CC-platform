<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfferComparisonBid extends Model
{
    protected $fillable = [
        'offer_comparison_id',
        'poslovni_partner_id',
        'label',
        'drive_file_id',
        'file_name',
        'file_url',
        'sort_order',
        'selected_sheets',
    ];

    protected $casts = [
        'selected_sheets' => 'array',
    ];

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(OfferComparison::class, 'offer_comparison_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }

    public function values(): HasMany
    {
        return $this->hasMany(OfferComparisonLineValue::class);
    }

    public function displayLabel(): string
    {
        if (filled($this->label)) {
            return (string) $this->label;
        }
        if ($this->partner) {
            return (string) $this->partner->naziv;
        }

        return (string) ($this->file_name ?: 'Ponuda #'.$this->id);
    }
}
