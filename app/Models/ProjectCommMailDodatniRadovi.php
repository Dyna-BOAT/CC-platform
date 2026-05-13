<?php

namespace App\Models;

use App\Models\Concerns\HasProjectCommAttachments;
use Illuminate\Database\Eloquent\Model;

class ProjectCommMailDodatniRadovi extends Model
{
    use HasProjectCommAttachments;

    protected $table = 'project_comm_mail_dodatni_radovi';

    protected $fillable = [
        'project_id',
        'sent_by',
        'to_email',
        'to_name',
        'to_position',
        'subject',
        'status',
        'body',
        'meta',
        'reminder_at',
        'reminder_sent_at',
    ];

    protected $casts = [
        'meta' => 'array',
        'reminder_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
    ];
}
