<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectCommExcelUpit extends Model
{
    protected $table = 'project_comm_excel_upiti';

    protected $fillable = [
        'project_id',
        'user_id',
        'title',
        'list_key',
        'headers',
        'with_status',
        'drive_file_id',
        'drive_url',
        'message_table',
        'message_id',
    ];

    protected $casts = [
        'headers' => 'array',
        'with_status' => 'boolean',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ProjectCommExcelRow::class, 'upit_id')->orderBy('row_index')->orderBy('id');
    }
}
