<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListaPonudaMaterijal extends Model
{
    protected $table = 'lista_ponuda_materijali';

    protected $fillable = [
        'lista_ponuda_id',
        'naziv',
        'plan_nabavka_id',
    ];

    public function listaPonuda(): BelongsTo
    {
        return $this->belongsTo(ListaPonuda::class, 'lista_ponuda_id');
    }

    public function planNabavka(): BelongsTo
    {
        return $this->belongsTo(PlanNabavka::class, 'plan_nabavka_id');
    }
}
