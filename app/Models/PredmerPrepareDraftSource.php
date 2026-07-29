<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PredmerPrepareDraftSource extends Model
{
    protected $fillable = [
        'predmer_prepare_draft_id',
        'source_key',
        'source_file',
        'source_sheet',
        'source_label',
        'file_path',
        'row_count',
        'sort_order',
        'meta',
    ];

    protected $casts = [
        'row_count' => 'integer',
        'sort_order' => 'integer',
        'meta' => 'array',
    ];

    public function draft(): BelongsTo
    {
        return $this->belongsTo(PredmerPrepareDraft::class, 'predmer_prepare_draft_id');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(PredmerPrepareDraftRow::class)->orderBy('sort_index')->orderBy('id');
    }
}
