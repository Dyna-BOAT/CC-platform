<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DinamikaPlanLink extends Model
{
    protected $table = 'dinamika_plan_links';

    protected $fillable = [
        'project_id',
        'dinamika_id',
        'plan_id',
        'tip_angazovanja',
    ];

    protected $casts = [
        'project_id' => 'integer',
        'dinamika_id' => 'integer',
        'plan_id' => 'integer',
    ];

    public function dinamika()
    {
        return $this->belongsTo(DinamikaIzvodjenja::class, 'dinamika_id');
    }

    public function plan()
    {
        return $this->belongsTo(PlanUgovaranja::class, 'plan_id');
    }
}

