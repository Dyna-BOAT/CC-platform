<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiDocument extends Model
{
    protected $table = 'ai_documents';

    protected $fillable = [
        'project_id',
        'tender_id',
        'analiza_id',
        'document_type',
        'source',
        'external_id',
        'title',
        'content',
        'content_hash',
        'mime_type',
        'drive_path',
        'drive_size',
        'drive_modified_at',
        'uploaded_by',
        'version',
        'status',
        'collection_key',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'tender_id' => 'integer',
            'analiza_id' => 'integer',
            'uploaded_by' => 'integer',
            'version' => 'integer',
            'drive_size' => 'integer',
            'drive_modified_at' => 'datetime',
        ];
    }

    public function processingLogs(): HasMany
    {
        return $this->hasMany(AiProcessingLog::class, 'document_id');
    }

    /**
     * True ako dokument još nije uspešno indeksiran, ili je sadržaj promenjen posle poslednjeg indexa.
     */
    public function needsAiIndexing(): bool
    {
        $lastCompleted = $this->processingLogs()
            ->where('status', 'completed')
            ->orderByDesc('id')
            ->first();

        if (! $lastCompleted) {
            return true;
        }

        $finishedAt = $lastCompleted->finished_at ?? $lastCompleted->updated_at ?? null;
        if ($finishedAt === null) {
            return true;
        }

        $updatedAt = $this->updated_at;
        if ($updatedAt === null) {
            return false;
        }

        return $updatedAt->gt($finishedAt);
    }
}
