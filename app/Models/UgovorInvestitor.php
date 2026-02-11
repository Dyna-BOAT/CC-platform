<?php

namespace App\Models;

use App\Models\Kategorije\GrupaRadova;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class UgovorInvestitor extends Model
{
    use HasFactory;

    protected $table = 'ugovor_investitors';

    protected $fillable = [
        'project_id',
        'tender_id',
        'poslovni_partner_id',
        'bank_garancije',
        'menica',
        'avans_procenat',
        'privremena_situacija_dana',
        'okoncana_situacija_dana',
        'polisa_osiguranja',
        'bank_garancija_dokument_google_file_id',
        'grupa_radova',
        'vrsta_radova',
        'pocetak_radova',
        'vrednost_ugovora',
        'predmet_ugovora',
        'uslovi_placanja',
        'obaveza_izvodjaca',
        'obaveza_investitora',
        'garantni_rok',
        'primopredaja',
        'raskid_ugovora',
        'resavanje_sporova',
        'izmene_dopune',
        'prelazne_odredbe',
        'zavrsne_odredbe',
        'pocetak',
        'kraj',
        'valuta',
        'valuta_placanja',
        'ugovor_dokument_google_file_id'
    ];
    protected $casts = [
        'pocetak' => 'datetime',
        'kraj' => 'datetime',
    ];
    // RELACIJE

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function tender()
    {
        return $this->belongsTo(Tender::class);
    }

    public function poslovniPartner()
    {
        return $this->belongsTo(PoslovniPartner::class);
    }
    // public function grupeRadova()
    // {
    //     return $this->hasMany(GrupaRadova::class, 'ugovor_investitor_id');
    // }
    public function grupeRadova()
    {
        return $this->belongsToMany(
            GrupaRadova::class,
            'ugovor_investitor_grupa_radova',
            'ugovor_investitor_id',
            'grupa_radova_id'
        )
            ->withPivot(['vrsta_radova_id', 'napomena']) // tvoja pivot kolona
            ->withTimestamps();
    }

    public function anexi()
    {
        return $this->hasMany(AnexUgovorInvestitor::class, 'ugovor_investitor_id');
    }

    // Kasnije garantni rok kao posebnu tabelu
    // public function garantniRokovi()
    // {
    //     return $this->hasMany(GarantniRok::class);
    // }
}
