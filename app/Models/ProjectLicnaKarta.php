<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectLicnaKarta extends Model
{
    protected $fillable = [
        'project_id',
        'op_lokacija',
        'ud_ugovor_broj',
        'ud_datum_potpisivanja',
        'ud_predmet_ugovora',
        'ud_tip_ugovora',
        'ud_ukupna_vrednost',
        'ud_avans',
        'ud_rok',
        'ud_garantni_period',
        'ud_ugovorne_kazne',
        'ud_garancija_za_avans',
        'ud_garancije',
        'pd_stadijum_i_datumi',
        'pd_status_pzi',
        'pd_razrada_projekta',
        'odobrenja_gradjevinska_dozvola',
        'tep0_osnovni_parametri',
        'tep0_ocekivani_prihod',
        'tep0_ocekivani_trosak',
        'tep0_planirani_pokazatelji',
        'tep0_opsti_trosak_gradilista',
        'tep0_marza_percent',
        'kor_dinamika_i_rokovi',
        'kor_rizici_i_korektivne',
        'kor_plan_realizacija_i_troskova',
        'kor_cash_flow',
        'kor_medjurokovi',
        'elem_korekcija_tehnologije',
        'elem_izmena_materijalizacije',
        'stanje_bzo',
        'stanje_kontrola_kvaliteta',
        'stanje_dinamika_planirano_izvrseno',
        'updated_by',
    ];

    protected $casts = [
        'ud_datum_potpisivanja' => 'date',
        'ud_garancije' => 'array',
        'tep0_marza_percent' => 'float',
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

