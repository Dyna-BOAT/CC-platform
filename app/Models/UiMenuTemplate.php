<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UiMenuTemplate extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'is_enabled',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
