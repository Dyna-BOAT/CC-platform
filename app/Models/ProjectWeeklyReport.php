<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectWeeklyReport extends Model
{
    protected $fillable = [
        'project_id',
        'week_start',
        'week_end',
        'rezime_nedelje',
        'vreme_uslovi',
        'odstupanja',
        'bznr_kvalitet',
        'plan_naredne_nedelje',
        'sections',
        'percent_overrides',
        'drive_file_path',
        'updated_by',
    ];

    protected $casts = [
        'week_start' => 'date',
        'week_end' => 'date',
        'sections' => 'array',
        'percent_overrides' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
