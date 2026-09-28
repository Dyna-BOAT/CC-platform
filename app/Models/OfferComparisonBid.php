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
        'lista_ponuda_id',
        'label',
        'tip_angazovanja',
        'drive_file_id',
        'file_name',
        'file_url',
        'sort_order',
        'selected_sheets',
        'meta',
    ];

    protected $casts = [
        'selected_sheets' => 'array',
        'meta' => 'array',
    ];

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(OfferComparison::class, 'offer_comparison_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }

    public function listaPonuda(): BelongsTo
    {
        return $this->belongsTo(ListaPonuda::class, 'lista_ponuda_id');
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

    public function tipAngazovanja(): ?string
    {
        $tip = $this->tip_angazovanja;
        if (! is_string($tip) || $tip === '') {
            return null;
        }

        return $tip;
    }

    public function tipAngazovanjaLabel(): string
    {
        $tip = $this->tipAngazovanja();
        if ($tip === null) {
            return '';
        }

        return ListaPonuda::tipAngazovanjaOptions()[$tip] ?? $tip;
    }

    public function isRadOnly(): bool
    {
        return $this->tipAngazovanja() === ListaPonuda::TIP_RAD;
    }

    public function isManualEntry(): bool
    {
        return (bool) (($this->meta ?? [])['manual_entry'] ?? false);
    }

    public function tipBadgeClass(): string
    {
        return match ($this->tipAngazovanja()) {
            ListaPonuda::TIP_MATERIJAL => 'text-bg-info',
            ListaPonuda::TIP_RAD_I_MATERIJAL => 'text-bg-success',
            ListaPonuda::TIP_RAD => 'text-bg-warning',
            default => 'text-bg-secondary',
        };
    }

    /** Tekst za hover na ćelijama u analizi. */
    public function hoverTitle(): string
    {
        $parts = ['Kooperant: '.$this->displayLabel()];
        $tip = $this->tipAngazovanjaLabel();
        if ($tip !== '') {
            $parts[] = 'Tip: '.$tip;
        } else {
            $parts[] = 'Tip: nije naveden';
        }

        return implode(' · ', $parts);
    }
}
