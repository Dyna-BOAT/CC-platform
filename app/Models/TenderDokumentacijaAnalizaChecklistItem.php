<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenderDokumentacijaAnalizaChecklistItem extends Model
{
    protected $table = 'tender_dokumentacija_analiza_checklist_items';

    protected $fillable = [
        'analiza_id',
        'code',
        'label',
        'is_checked',
        'is_ai_suggested',
        'checked_by',
        'checked_at',
        'sort_order',
    ];

    protected $casts = [
        'is_checked' => 'boolean',
        'is_ai_suggested' => 'boolean',
        'checked_at' => 'datetime',
    ];

    public function analiza(): BelongsTo
    {
        return $this->belongsTo(TenderDokumentacijaAnaliza::class, 'analiza_id');
    }

    public function checkedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
