<?php

namespace App\Models\Concerns;

use App\Models\ProjectCommMailComment;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasProjectCommComments
{
    public function comments(): HasMany
    {
        return $this->hasMany(ProjectCommMailComment::class, 'message_id', 'id')
            ->where('message_table', $this->getTable())
            ->orderBy('id');
    }
}
