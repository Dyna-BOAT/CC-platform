<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PredmerPrepareDraftRowHistory extends Model
{
    protected $fillable = [
        'predmer_prepare_draft_row_id',
        'user_id',
        'field_name',
        'old_value',
        'new_value',
        'change_reason',
    ];

    public function row(): BelongsTo
    {
        return $this->belongsTo(PredmerPrepareDraftRow::class, 'predmer_prepare_draft_row_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
