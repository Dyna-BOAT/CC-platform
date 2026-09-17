<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlatformLanguage extends Model
{
    protected $fillable = [
        'code',
        'name',
        'is_enabled',
        'is_active',
        'current_version',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_active' => 'boolean',
            'current_version' => 'integer',
        ];
    }

    public function imports(): HasMany
    {
        return $this->hasMany(PlatformTranslationImport::class)->orderByDesc('version');
    }
}
