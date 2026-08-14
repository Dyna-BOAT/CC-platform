<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NormativDocument extends Model
{
    protected $fillable = [
        'title',
        'original_name',
        'file_path',
        'file_hash',
        'mime_type',
        'file_size',
        'edition',
        'publication_year',
        'notes',
        'status',
        'page_count',
        'pages_processed',
        'chars_extracted',
        'qdrant_chunks',
        'current_page',
        'error',
        'ai_document_id',
        'uploaded_by',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'publication_year' => 'integer',
            'page_count' => 'integer',
            'pages_processed' => 'integer',
            'chars_extracted' => 'integer',
            'qdrant_chunks' => 'integer',
            'current_page' => 'integer',
            'ai_document_id' => 'integer',
            'uploaded_by' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    public function pages(): HasMany
    {
        return $this->hasMany(NormativDocumentPage::class);
    }

    public function aiDocument(): BelongsTo
    {
        return $this->belongsTo(AiDocument::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function progressPercent(): int
    {
        if (! $this->page_count) {
            return 0;
        }

        return min(100, (int) floor(($this->pages_processed / $this->page_count) * 100));
    }
}
