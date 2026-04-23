<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectLicnaKarta extends Model
{
    protected $fillable = [
        'project_id',
        'pd_stadijum_i_datumi',
        'pd_status_pzi',
        'pd_razrada_projekta',
        'odobrenja_gradjevinska_dozvola',
        'tep0_osnovni_parametri',
        'tep0_ocekivani_prihod',
        'tep0_ocekivani_trosak',
        'tep0_planirani_pokazatelji',
        'tep0_opsti_trosak_gradilista',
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

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}

