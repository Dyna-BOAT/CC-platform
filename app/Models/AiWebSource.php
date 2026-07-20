<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiWebSource extends Model
{
    protected $fillable = [
        'url',
        'url_hash',
        'domain',
        'title',
        'project_id',
        'collection_key',
        'enabled',
        'last_fetched_at',
        'last_error',
        'content_hash',
        'ai_document_id',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'enabled' => 'boolean',
            'last_fetched_at' => 'datetime',
            'ai_document_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    public static function hashUrl(string $url): string
    {
        return hash('sha256', trim($url));
    }

    protected static function booted(): void
    {
        static::saving(function (self $source) {
            if ($source->url) {
                $source->url_hash = self::hashUrl($source->url);
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function aiDocument(): BelongsTo
    {
        return $this->belongsTo(AiDocument::class, 'ai_document_id');
    }
}
