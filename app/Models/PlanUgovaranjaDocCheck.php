<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanUgovaranjaDocCheck extends Model
{
    public const STATUS_OK = 'ok';

    public const STATUS_NEDOSTAJE = 'nedostaje';

    public const STATUS_NE_VAZHI = 'ne_vazhi';

    protected $fillable = [
        'plan_ugovaranja_id',
        'check_key',
        'status',
        'default_status',
        'overridden',
        'note',
        'checked_by',
        'checked_at',
    ];

    protected $casts = [
        'overridden' => 'boolean',
        'checked_at' => 'datetime',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanUgovaranja::class, 'plan_ugovaranja_id');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function passes(): bool
    {
        return in_array($this->status, [self::STATUS_OK, self::STATUS_NE_VAZHI], true)
            && ($this->status !== self::STATUS_NE_VAZHI || filled($this->note));
    }
}
