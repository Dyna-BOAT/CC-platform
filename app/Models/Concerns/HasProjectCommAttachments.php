<?php

namespace App\Models\Concerns;

use App\Models\ProjectCommAttachment;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasProjectCommAttachments
{
    public function attachments(): HasMany
    {
        return $this->hasMany(ProjectCommAttachment::class, 'message_id', 'id')
            ->where('message_table', $this->getTable())
            ->orderBy('id');
    }
}

