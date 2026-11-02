<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectCommMailComment extends Model
{
    protected $table = 'project_comm_mail_comments';

    protected $fillable = [
        'project_id',
        'message_table',
        'message_id',
        'user_id',
        'body',
        'signature_name',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function displaySignature(): string
    {
        $sig = trim((string) ($this->signature_name ?? ''));
        if ($sig !== '') {
            return $sig;
        }

        return trim((string) ($this->user?->name ?? 'Nepoznat'));
    }
}
