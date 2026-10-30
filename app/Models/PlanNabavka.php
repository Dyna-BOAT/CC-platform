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
        'verzija_br',
        'status_verzije',
        'tip_verzije',
        'copied_from_id',
        'dinamika_izvodjenja_id',
        'is_changed',
        'potvrdjena_verzija_at',
        'potvrdio_user_id',
        'updated_by',
        'import_file_name',
        'import_file_google_id',
        'import_date',
        'grupa_radova',
        'pozicija_predmera',
        'pozicija',
        'jedinica_mere',
        'kolicina',
        'datum_isporuke',
        'datum_ugovaranja',
        'status',
        'napomena',
        'proverene_kolicine',
        'naziv_materijala',
        'opis_materijala',
        'poslovni_partner_id',
        'odobrena_lista_ponuda_id',
        'odobrena_document_id',
        'proizvodjac',
        'poreklo',
        'poruceno',
        'planirano',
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

    protected $casts = [
        'is_changed' => 'boolean',
        'verzija_br' => 'integer',
        'dinamika_izvodjenja_id' => 'integer',
        'import_date' => 'datetime',
        'potvrdjena_verzija_at' => 'datetime',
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

    public function odobrenaListaPonuda()
    {
        return $this->belongsTo(ListaPonuda::class, 'odobrena_lista_ponuda_id');
    }

    public function odobrenaDocument()
    {
        return $this->belongsTo(PonudaDokument::class, 'odobrena_document_id');
    }

    public function copiedFrom()
    {
        return $this->belongsTo(self::class, 'copied_from_id');
    }

    public function dinamikaIzvodjenja()
    {
        return $this->belongsTo(DinamikaIzvodjenja::class, 'dinamika_izvodjenja_id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function payments()
    {
        return $this->hasMany(PlanNabavkaPayment::class, 'plan_nabavka_id');
    }

    public function orders()
    {
        return $this->hasMany(PlanNabavkaOrder::class, 'plan_nabavka_id');
    }

    public function offers()
    {
        return $this->hasMany(PlanNabavkaOffer::class, 'plan_nabavka_id');
    }

    public function collections()
    {
        return $this->hasMany(PlanNabavkaCollection::class, 'plan_nabavka_id');
    }

    public function otpremnice()
    {
        return $this->hasMany(PlanNabavkaOtpremnica::class, 'plan_nabavka_id')->orderByDesc('id');
    }

    public function napomenaLogs()
    {
        return $this->hasMany(PlanNabavkaNapomenaLog::class, 'plan_nabavka_id')->orderByDesc('id');
    }
}
