<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportPhotoAttachment extends Model
{
    protected $fillable = [
        'user_id',
        'project_id',
        'google_media_id',
        'filename',
        'mime',
        'disk_path',
        'week_start',
        'is_report_attachment',
        'picked_at',
        'taken_at',
        'ai_status',
        'ai_sequence',
        'ai_description',
        'ai_diary_entry',
        'ai_processed_at',
        'ai_error',
        'qdrant_point_id',
    ];

    protected $casts = [
        'week_start' => 'date',
        'is_report_attachment' => 'boolean',
        'picked_at' => 'datetime',
        'taken_at' => 'datetime',
        'ai_processed_at' => 'datetime',
        'ai_sequence' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
