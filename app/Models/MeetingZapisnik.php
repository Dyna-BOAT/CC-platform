<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingZapisnik extends Model
{
    protected $table = 'meeting_zapisnici';

    protected $fillable = [
        'project_id',
        'user_id',
        'title',
        'meeting_date',
        'location',
        'participants',
        'transcript',
        'transcript_raw',
        'agenda',
        'conclusions',
        'action_items',
        'whisper_job_id',
        'whisper_status',
        'ai_status',
        'ai_error',
        'audio_path',
        'audio_original_name',
        'attachments',
        'export_format',
        'status',
    ];

    protected $casts = [
        'meeting_date' => 'date',
        'attachments' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
