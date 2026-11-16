<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TenderDokumentacijaAnaliza extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_DONE = 'done';

    public const STATUS_ERROR = 'error';

    protected $table = 'tender_dokumentacija_analizas';

    protected $fillable = [
        'tender_id',
        'created_by',
        'status',
        'selected_sources',
        'position_comparison',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'selected_sources' => 'array',
        'position_comparison' => 'array',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(TenderDokumentacijaAnalizaFinding::class, 'analiza_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(TenderDokumentacijaAnalizaChecklistItem::class, 'analiza_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(TenderDokumentacijaAnalizaComment::class, 'analiza_id')
            ->orderBy('created_at')
            ->orderBy('id');
    }
}
