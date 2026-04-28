<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectCommAttachment extends Model
{
    protected $table = 'project_comm_attachments';

    protected $fillable = [
        'message_table',
        'message_id',
        'source',
        'doc_type',
        'drive_file_id',
        'drive_folder_id',
        'original_name',
        'mime',
        'size',
        'storage_disk',
        'path',
        'url',
    ];

    protected $casts = [
        'size' => 'integer',
    ];
}

