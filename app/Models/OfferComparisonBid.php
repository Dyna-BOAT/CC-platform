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
        'comment',
        'worked_by',
        'worked_at',
    ];

    protected $casts = [
        'selected_sheets' => 'array',
        'meta' => 'array',
        'worked_at' => 'datetime',
    ];

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(OfferComparison::class, 'offer_comparison_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }

    public function workedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'worked_by');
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
        if (is_string($tip) && $tip !== '') {
            return $tip;
        }

        $lista = $this->relationLoaded('listaPonuda') ? $this->listaPonuda : null;
        if ($lista) {
            return $lista->tipAngazovanja();
        }

        return null;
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

    public function isMaterijalOnly(): bool
    {
        return $this->tipAngazovanja() === ListaPonuda::TIP_MATERIJAL;
    }

    public function isManualEntry(): bool
    {
        return (bool) (($this->meta ?? [])['manual_entry'] ?? false);
    }

    public function isRucnaKalkulacija(): bool
    {
        return (bool) (($this->meta ?? [])['rucna_kalkulacija'] ?? false);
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

    /** Naziv poslovnog partnera za ovu ponudu (sa fallback-ovima). */
    public function partnerDisplayName(): string
    {
        if ($this->partner && filled($this->partner->naziv)) {
            return (string) $this->partner->naziv;
        }

        $lista = $this->relationLoaded('listaPonuda') ? $this->listaPonuda : null;
        if ($lista) {
            if ($lista->relationLoaded('poslovniPartner') && $lista->poslovniPartner && filled($lista->poslovniPartner->naziv)) {
                return (string) $lista->poslovniPartner->naziv;
            }
            if (filled($lista->poslovni_partner_name ?? null)) {
                return (string) $lista->poslovni_partner_name;
            }
            if (filled($lista->naziv_ponudjaca ?? null)) {
                return (string) $lista->naziv_ponudjaca;
            }
        }

        if (filled($this->label)) {
            return (string) $this->label;
        }

        return (string) ($this->file_name ?: 'Ponuda #'.$this->id);
    }

    /** Tekst za hover na ćelijama u analizi. */
    public function hoverTitle(): string
    {
        $parts = ['Poslovni partner: '.$this->partnerDisplayName()];
        $tip = $this->tipAngazovanjaLabel();
        if ($tip !== '') {
            $parts[] = 'Tip: '.$tip;
        } else {
            $parts[] = 'Tip: nije naveden';
        }
        if (filled($this->label) && (string) $this->label !== $this->partnerDisplayName()) {
            $parts[] = 'Oznaka: '.$this->label;
        }

        return implode(' · ', $parts);
    }
}
