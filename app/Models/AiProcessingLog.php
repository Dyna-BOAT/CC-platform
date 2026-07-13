<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiProcessingLog extends Model
{
    protected $table = 'ai_processing_logs';

    protected $fillable = [
        'document_id',
        'project_id',
        'status',
        'started_at',
        'finished_at',
        'error',
        'chunks',
        'tokens',
        'duration',
    ];

    protected function casts(): array
    {
        return [
            'document_id' => 'integer',
            'project_id' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'chunks' => 'integer',
            'tokens' => 'integer',
            'duration' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(AiDocument::class, 'document_id');
    }
}
