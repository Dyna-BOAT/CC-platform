<?php

namespace App\Models\Concerns;

trait HasProjectCommReminderFields
{
    public function initializeHasProjectCommReminderFields(): void
    {
        $this->fillable = array_values(array_unique(array_merge($this->fillable ?? [], [
            'status',
            'reminder_at',
            'reminder_sent_at',
        ])));

        $this->casts = array_merge($this->casts ?? [], [
            'reminder_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
        ]);
    }
}
