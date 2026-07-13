<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskEvent extends Model
{
    protected $table = 'risk_events';

    public const TYPES = [
        'delay',
        'financial',
        'organizational',
        'contractual',
        'quality',
        'safety',
        'other',
    ];

    public const STATUSES = [
        'open',
        'mitigating',
        'closed',
        'accepted',
    ];

    protected $fillable = [
        'project_id',
        'risk_type',
        'title',
        'description',
        'probability',
        'impact',
        'status',
        'source',
        'source_ref',
        'recommended_action',
        'meta',
        'detected_at',
    ];

    protected function casts(): array
    {
        return [
            'project_id' => 'integer',
            'probability' => 'integer',
            'impact' => 'integer',
            'meta' => 'array',
            'detected_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function score(): int
    {
        return (int) ($this->probability ?? 0) * (int) ($this->impact ?? 0);
    }
}
