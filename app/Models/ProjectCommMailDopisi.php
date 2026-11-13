<?php

namespace App\Models;

use App\Models\Concerns\HasProjectCommAttachments;
use App\Models\Concerns\HasProjectCommComments;
use App\Models\Concerns\HasProjectCommReminderFields;
use App\Models\Concerns\HasProjectCommSender;
use Illuminate\Database\Eloquent\Model;

class ProjectCommMailDopisi extends Model
{
    use HasProjectCommAttachments;
    use HasProjectCommComments;
    use HasProjectCommReminderFields;
    use HasProjectCommSender;

    protected $table = 'project_comm_mail_dopisi';

    protected $fillable = [
        'project_id',
        'tender_id',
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

