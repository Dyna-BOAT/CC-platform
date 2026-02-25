<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanUgovaranjaFile extends Model
{
    protected $fillable = ['plan_ugovaranja_id', 'type', 'filename', 'google_file_id', 'value', 'currency'];

    public function plan()
    {
        return $this->belongsTo(PlanUgovaranja::class, 'plan_ugovaranja_id');
    }
}
