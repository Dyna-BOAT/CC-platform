<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PredmerPrepareDraft extends Model
{
    protected $fillable = [
        'project_id',
        'user_id',
        'status',
        'row_count',
        'dinamika_verzija_br',
        'payload',
    ];

    protected $casts = [
        'payload' => 'array',
        'row_count' => 'integer',
        'dinamika_verzija_br' => 'integer',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        return array_values($this->payload['rows'] ?? []);
    }

    public function setRows(array $rows): void
    {
        $payload = $this->payload ?? [];
        $payload['rows'] = array_values($rows);
        $this->payload = $payload;
        $this->row_count = count($rows);
    }

    /**
     * Poslednji draft projekta bez učitavanja ogromnog JSON payload-a
     * (izbegava MySQL "Out of sort memory" pri ORDER BY na full redovima).
     */
    public static function latestSummaryForProject(int $projectId): ?self
    {
        $latestId = static::query()
            ->where('project_id', $projectId)
            ->max('id');

        if (! $latestId) {
            return null;
        }

        return static::query()->find($latestId, [
            'id',
            'project_id',
            'user_id',
            'status',
            'row_count',
            'dinamika_verzija_br',
            'created_at',
            'updated_at',
        ]);
    }
}
