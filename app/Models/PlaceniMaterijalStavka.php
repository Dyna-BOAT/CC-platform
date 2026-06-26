<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlaceniMaterijalStavka extends Model
{
    protected $table = 'placeni_materijali_stavke';

    protected $fillable = [
        'import_id',
        'project_id',
        'sifra_artikla',
        'naziv_artikla',
        'kolicina',
        'jedinica_mere',
        'sifra_partnera',
        'naziv_partnera',
        'broj_dokumenta',
        'rok_placanja',
        'datum_izdavanja',
        'datum_prometa',
        'iznos_bez_pdv',
        'iznos_sa_pdv',
    ];

    protected $casts = [
        'kolicina' => 'decimal:4',
        'rok_placanja' => 'date',
        'datum_izdavanja' => 'date',
        'datum_prometa' => 'date',
        'iznos_bez_pdv' => 'decimal:2',
        'iznos_sa_pdv' => 'decimal:2',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(PlaceniMaterijalImport::class, 'import_id');
    }
}
