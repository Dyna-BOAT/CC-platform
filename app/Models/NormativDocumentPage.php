<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NormativDocumentPage extends Model
{
    protected $fillable = [
        'normativ_document_id',
        'page_number',
        'content',
        'char_count',
        'status',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'normativ_document_id' => 'integer',
            'page_number' => 'integer',
            'char_count' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(NormativDocument::class, 'normativ_document_id');
    }
}
