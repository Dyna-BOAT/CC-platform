<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformTranslationImport extends Model
{
    protected $fillable = [
        'platform_language_id',
        'version',
        'filename',
        'row_count',
        'imported_by',
    ];

    public function language(): BelongsTo
    {
        return $this->belongsTo(PlatformLanguage::class, 'platform_language_id');
    }
}
