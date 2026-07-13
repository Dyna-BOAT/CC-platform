<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiDocument extends Model
{
    protected $table = 'ai_documents';

    protected $fillable = [
        'project_id',
        'document_type',
        'source',
        'external_id',
        'title',
        'content',
        'uploaded_by',
        'version',
        'status',
        'collection_key',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'uploaded_by' => 'integer',
            'version' => 'integer',
        ];
    }

    public function processingLogs(): HasMany
    {
        return $this->hasMany(AiProcessingLog::class, 'document_id');
    }
}
