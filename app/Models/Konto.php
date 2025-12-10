<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Konto extends Model
{
    use HasFactory;

    protected $table = 'kontos';

    /**
     * Polja koja se mogu masovno popunjavati
     */
    protected $fillable = [
        'broj_konta',
        'naziv_konta',
        'nalog',
        'skraceni_naziv',
        'dokument',
        'datum_naloga',
        'datum_promene',
        'rok_placanja',
        'datum_nastanka_dpo',
        'opis',
        'poslovni_partner',
        'org_jedinice',
        'projekat',
        'duguje',
        'potrazuje',
        'saldo',
    ];

    /**
     * Casts za datum i decimalne vrednosti (opciono)
     */
    protected $casts = [
        'datum_naloga' => 'date',
        'datum_promene' => 'date',
        'rok_placanja' => 'date',
        'datum_nastanka_dpo' => 'date',
        'duguje' => 'decimal:2',
        'potrazuje' => 'decimal:2',
        'saldo' => 'decimal:2',
    ];
}
