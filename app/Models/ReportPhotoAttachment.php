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
    ];

    protected $casts = [
        'week_start' => 'date',
        'is_report_attachment' => 'boolean',
        'picked_at' => 'datetime',
        'taken_at' => 'datetime',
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
