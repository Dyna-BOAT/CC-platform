<?php

namespace App\Models;

use App\Models\Kategorije\GrupaRadova;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AnexUgovorInvestitor extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'ugovor_investitor_id',
        'poslovni_partner_id',
        'vrednost_ugovora',
        'predmet_ugovora',
        'uslovi_placanja',
        'pocetak',
        'kraj',
        'valuta_placanja',
        'ugovor_dokument_id',
    ];
    protected $casts = [
        'pocetak' => 'datetime',
        'kraj' => 'datetime',
        'valuta_placanja' => 'datetime',
    ];

    public function grupeRadova()
    {
        return $this->belongsToMany(
            GrupaRadova::class,
            'anex_ugovor_investitor_grupa_radova',
            'anex_ugovor_investitor_id',
            'grupa_radova_id'
        )
        ->withPivot('vrsta_radova_id', 'napomena')
        ->withTimestamps();
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function poslovniPartner()
    {
        return $this->belongsTo(PoslovniPartner::class);
    }
        public function ugovorInvestitor()
    {
        return $this->belongsTo(UgovorInvestitor::class);
    }
}
