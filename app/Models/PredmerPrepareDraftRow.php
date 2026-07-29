<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PredmerPrepareDraftRow extends Model
{
    protected $fillable = [
        'predmer_prepare_draft_id',
        'predmer_prepare_draft_source_id',
        'row_index',
        'sort_index',
        'source_row',
        'row_type',
        'pozicija_predmera',
        'sifra',
        'opis_aktivnosti',
        'jedinica_mere',
        'kolicina',
        'kolicina_predmer',
        'cena',
        'vrednost_izlazna_ponuda',
        'tip_angazovanja',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'podpozicija_radova_id',
        'napomene',
        'planirani_pocetak',
        'planirani_kraj',
        'pocetak_ir',
        'kraj_ir',
        'row_payload',
    ];

    protected $casts = [
        'row_index' => 'integer',
        'sort_index' => 'integer',
        'source_row' => 'integer',
        'kolicina' => 'float',
        'kolicina_predmer' => 'float',
        'cena' => 'float',
        'vrednost_izlazna_ponuda' => 'float',
        'row_payload' => 'array',
    ];

    public function draft(): BelongsTo
    {
        return $this->belongsTo(PredmerPrepareDraft::class, 'predmer_prepare_draft_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(PredmerPrepareDraftSource::class, 'predmer_prepare_draft_source_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(PredmerPrepareDraftRowHistory::class)->latest();
    }
}
