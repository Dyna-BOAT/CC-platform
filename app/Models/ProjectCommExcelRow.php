<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProjectCommExcelRow extends Model
{
    protected $table = 'project_comm_excel_rows';

    protected $fillable = [
        'upit_id',
        'row_index',
        'status',
        'cells',
    ];

    protected $casts = [
        'cells' => 'array',
    ];

    public function upit(): BelongsTo
    {
        return $this->belongsTo(ProjectCommExcelUpit::class, 'upit_id');
    }
}
