<?php

namespace App\Models;

use App\Models\Concerns\HasProjectCommAttachments;
use App\Models\Concerns\HasProjectCommComments;
use App\Models\Concerns\HasProjectCommReminderFields;
use Illuminate\Database\Eloquent\Model;

class ProjectCommMailObavestenja extends Model
{
    use HasProjectCommAttachments;
    use HasProjectCommComments;
    use HasProjectCommReminderFields;

    protected $table = 'project_comm_mail_obavestenja';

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

