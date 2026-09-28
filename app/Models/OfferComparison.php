<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OfferComparison extends Model
{
    protected $fillable = [
        'project_id',
        'tender_id',
        'user_id',
        'title',
        'predmer_drive_file_id',
        'predmer_name',
        'predmer_url',
        'status',
        'error_message',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bids(): HasMany
    {
        return $this->hasMany(OfferComparisonBid::class)->orderBy('sort_order')->orderBy('id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OfferComparisonLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function izlaznaDrafts(): HasMany
    {
        return $this->hasMany(OfferComparisonIzlaznaDraft::class)->orderByDesc('version_no');
    }

    public function sheetStatuses(): HasMany
    {
        return $this->hasMany(OfferComparisonSheetStatus::class);
    }

    public function isReady(): bool
    {
        return $this->status === 'ready';
    }

    /**
     * @return list<string>|null
     */
    public function predmerSheets(): ?array
    {
        $sheets = $this->meta['predmer_sheets'] ?? null;

        return is_array($sheets) && $sheets !== [] ? array_values(array_map('strval', $sheets)) : null;
    }
}
