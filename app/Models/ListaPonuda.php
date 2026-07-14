<?php

namespace App\Models;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ListaPonuda extends Model
{
    use HasFactory;
    use \App\Traits\ParsesLocalizedNumbers;

    protected $table = 'lista_ponudas';

    protected $fillable = [
        'tender_id',
        'project_id',
        'user_id',
        'odobrio_user_id',
        'finalna',
        'revidovanje',
        'revidovanje_comment',
        'revidovanje_comment_user_id',
        'revidovanje_comment_at',
        'plan_ugovaranja_id',
        'poslovni_partner_id',
        'poslovni_partner_name',
        'naziv_ponudjaca',
        'grupa_radova',
        'grupa_radova_id',
        'razlog_odbijanja',
        'dinamika_placanja',
        'datum_slanja_ponude',
        'datum_ponude',
        'ponuda_odbijena',
        'vrednost_radova',
        'valuta_placanja',
        'materijal',
        'radimaterijal',
        'rad',
    ];

    protected $casts = [
        'materijal' => 'boolean',
        'radimaterijal' => 'boolean',
        'rad' => 'boolean',
        'revidovanje' => 'boolean',
        'revidovanje_comment_at' => 'datetime',
        'vrednost_radova' => 'decimal:2',
        'datum_ponude' => 'date',
        // ostaje string u starijim redovima; cast date lomi nevalidne vrednosti
    ];

    public function setVrednostRadovaAttribute($value)
    {
        $this->attributes['vrednost_radova'] = $this->parseLocalizedNumber($value);
    }

    public function planUgovaranja()
    {
        return $this->belongsTo(PlanUgovaranja::class, 'plan_ugovaranja_id');
    }

    public function poslovniPartner()
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function odobrioUser()
    {
        return $this->belongsTo(User::class, 'odobrio_user_id');
    }

    public function project()
    {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function tender()
    {
        return $this->belongsTo(Tender::class, 'tender_id');
    }

    public function evoluacije()
    {
        return $this->hasMany(EvoluacijePonuda::class, 'lista_ponuda_id');
    }

    public function dinamikaIzvodjenja()
    {
        return $this->hasMany(DinamikaIzvodjenja::class, 'lista_ponuda_id');
    }

    public function documents()
    {
        return $this->hasMany(PonudaDokument::class, 'lista_ponuda_id');
    }

    public function grupaRadova()
    {
        return $this->belongsTo(GrupaRadova::class, 'grupa_radova_id');   
    }

    public function grupeRadova()
    {
        return $this->belongsToMany(
            GrupaRadova::class,
            'lista_ponuda_grupe_radova',
            'lista_ponuda_id',
            'grupa_radova_id'
        );
    }
    public function vrstaRadova()
    {
        return $this->belongsToMany(
            VrstaRadova::class, 
            'lista_ponuda_vrste_radova', 
            'lista_ponuda_id', 
            'vrsta_radova_id');   
    }
    public function pozicijaRadova()
    {
        return $this->belongsToMany(
            PozicijaRadova::class, 
            'lista_ponuda_pozicije_radova', 
            'lista_ponuda_id', 
            'pozicija_radova_id'); 
    }

    public function materijali()
    {
        return $this->hasMany(ListaPonudaMaterijal::class, 'lista_ponuda_id');
    }

    public function analizaFiles()
    {
        return $this->belongsToMany(AnalizaFile::class, 'analiza_file_ponuda', 'lista_ponuda_id', 'analiza_file_id');
    }
}
