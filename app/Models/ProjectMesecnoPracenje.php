<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectMesecnoPracenje extends Model
{
    protected $table = 'project_mesecna_pracenjas';

    protected $fillable = [
        'project_id',
        'year',
        'month',
        'tim_struktura',
        'datum_pocetka_radova',
        'medjurokovi',
        'kasnjenje_dana',
        'kriticne_pozicije',
        'plan_realizacija_i_troskova',
        'cash_flow_planirana',
        'cash_flow_ostvarena',
        'b_dinamika_korekcija_tehnologije',
        'b_dinamika_izmena_materijalizacije',
        'b_dinamika_broj_izvrsilaca_pozicija',
        'b_dinamika_broj_izvrsilaca',
        'c_poslovni_korekcija_tehnologije',
        'c_poslovni_izmena_materijalizacije',
        'c_poslovni_prevremeno_ugovaranje',
        'period_od',
        'period_do',
        'd_bzo_pracenje',
        'd_kvalitet_vrsta_broj_smernice',
        'd_dinamika_status_kriticne',
        'e_note',
        'updated_by',
    ];

    protected $casts = [
        'datum_pocetka_radova' => 'date',
        'period_od' => 'date',
        'period_do' => 'date',
        'kasnjenje_dana' => 'integer',
        'b_dinamika_broj_izvrsilaca' => 'integer',
        'year' => 'integer',
        'month' => 'integer',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}

