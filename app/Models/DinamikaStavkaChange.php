<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DinamikaStavkaChange extends Model
{
    protected $fillable = [
        'dinamika_izvodjenja_id',
        'project_id',
        'verzija_br',
        'action',
        'user_id',
        'changes',
        'snapshot',
        'meta',
    ];

    protected $casts = [
        'verzija_br' => 'integer',
        'changes' => 'array',
        'snapshot' => 'array',
        'meta' => 'array',
    ];

    public function dinamika(): BelongsTo
    {
        return $this->belongsTo(DinamikaIzvodjenja::class, 'dinamika_izvodjenja_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            'created' => 'Kreirana stavka',
            'updated' => 'Izmena',
            'imported' => 'Import',
            'version_copied' => 'Kopija u novu verziju',
            'pin_updated' => 'Pin na planu',
            'version_confirmed' => 'Potvrda verzije',
            default => $this->action,
        };
    }
}
