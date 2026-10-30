<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanNabavkaNapomenaLog extends Model
{
    protected $table = 'plan_nabavka_napomena_logs';

    protected $fillable = [
        'plan_nabavka_id',
        'lista_ponuda_id',
        'user_id',
        'source',
        'napomena_old',
        'napomena_new',
    ];

    public function planNabavka(): BelongsTo
    {
        return $this->belongsTo(PlanNabavka::class, 'plan_nabavka_id');
    }

    public function listaPonuda(): BelongsTo
    {
        return $this->belongsTo(ListaPonuda::class, 'lista_ponuda_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            'poruceno' => 'Poručeno (lista upita)',
            'plan_edit' => 'Izmena na planu nabavke',
            'analiza' => 'Analiza ponuda',
            default => $this->source ?: 'Izmena',
        };
    }
}
