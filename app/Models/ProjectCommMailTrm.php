<?php

namespace App\Models;

use App\Models\Concerns\HasProjectCommAttachments;
use Illuminate\Database\Eloquent\Model;

class ProjectCommMailTrm extends Model
{
    use HasProjectCommAttachments;

    protected $table = 'project_comm_mail_trm';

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
    ];

    protected $casts = [
        'meta' => 'array',
    ];
}

