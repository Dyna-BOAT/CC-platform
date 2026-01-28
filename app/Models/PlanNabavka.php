<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlanNabavka extends Model
{
    use HasFactory;

    protected $table = 'plan_nabavkas'; // naziv tabele u bazi

    protected $fillable = [
        'project_id',
        'tender_id',
        'grupa_radova',
        'pozicija',
        'naziv_materijala',
        'opis_materijala',
        'jedinica_mere',
        'kolicina',
        'datum_isporuke',
        'datum_ugovaranja',
        'napomena',
        'proverene_kolicine',
        'poslovni_partner_id',
        'proizvodjac',
        'poreklo',
        'poruceno',
        'planirano',
        'status',
        'aktuelno',
        'datum_izrade',
        'paritet',
        'prevoz_robe',
        'isporuka_gradiliste',
        'jedinica_cena',
        'bez_pdv',
        'valuta',
        'uslovi_placanja',
        'placeno',
        'datum_dospeca',
        'ostalo_za_uplatu',
    ];

    // Relacije
    public function project() {
        return $this->belongsTo(Project::class, 'project_id');
    }

    public function tender() {
        return $this->belongsTo(Tender::class, 'tender_id');
    }

    public function partner() {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }
}
