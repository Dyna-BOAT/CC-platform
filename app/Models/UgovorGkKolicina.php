<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UgovorGkKolicina extends Model
{
    protected $table = 'ugovor_gk_kolicinas';

    protected $fillable = [
        'project_id',
        'plan_ugovaranja_id',
        'ugovor_podizvodjac_id',
        'mesec',
        'sifra',
        'opis',
        'jedinica',
        'kolicina',
        'izvor',
        'napomena',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'podpozicija_radova_id',
        'kat_label',
        'kat_score',
        'zatvorena',
        'zatvorena_at',
    ];

    protected $casts = [
        'kolicina' => 'decimal:4',
        'zatvorena' => 'boolean',
        'zatvorena_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function planUgovaranja(): BelongsTo
    {
        return $this->belongsTo(PlanUgovaranja::class, 'plan_ugovaranja_id');
    }

    public function ugovorPodizvodjac(): BelongsTo
    {
        return $this->belongsTo(UgovorPodizvodjac::class, 'ugovor_podizvodjac_id');
    }

    public function realizacije(): HasMany
    {
        return $this->hasMany(UgovorGkKolicinaRealizacija::class, 'ugovor_gk_kolicina_id');
    }
}
