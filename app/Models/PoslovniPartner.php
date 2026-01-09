<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PoslovniPartner extends Model
{
    protected $fillable = [
        'naziv',
        'email',
        'pib',
        'identifikacioni_broj',
        'mesto',
        'drzava',
        'tip',
        'user_id',
        'kadrovski_potencijal_id',
        'inostranstvo_opcija_id',
        'fleksibilnost_placanja_opcija_id',
        'subcategory_id'
    ];

    public function ugovoriInvestitora()
    {
        return $this->hasMany(UgovorInvestitor::class);
    }

    /** Prikazan kao nominovani / ugovoreni kooperant u planu nabavke */
    public function planNabavke()
    {
        return $this->hasMany(PlanNabavka::class, 'kooperant');
    }
    // public function planUgovaranja()
    // {
    //     return $this->hasMany(PlanUgovaranja::class, 'poslovni_partner_id');
    // }

    public function isInvestitor(): bool
    {
        return $this->ugovoriInvestitora()->exists();
    }

    public function isKooperant(): bool
    {
        return $this->planNabavke()->exists()
            || $this->planUgovaranja()->exists();
    }
    public function planUgovaranja()
    {
        return $this->hasMany(PlanUgovaranja::class, 'kooperant');
    }
    public function ugovoriKooperant()
    {
        return $this->hasMany(UgovorPodizvodjac::class, 'poslovni_partner_id', 'id')
            ->with('planUgovaranja'); // eager load plana ugovaranja
    }
    public function ponudeKooperant()
    {
        return $this->hasManyThrough(
            \App\Models\PonudaDokument::class, // finalni model
            \App\Models\PlanUgovaranja::class, // posredni model
            'kooperant',   // foreign key u plan_ugovaranja koji pokazuje na poslovnog partnera
            'lista_ponuda_id', // foreign key u PonudaDokument koji pokazuje na ListaPonuda (može trebati prilagoditi)
            'id',          // local key u PoslovniPartner
            'id'           // local key u PlanUgovaranja
        );
    }

    // Broj ukupnih i odobrenih ponuda
    public function ponudeStatistika()
    {
        $ponude = $this->ponudeKooperant()->get();

        return [
            'total' => $ponude->count(),
            'approved' => $ponude->where('approved', true)->count(),
            'odobrene_vrednost' => $ponude->where('approved', true)->sum('vrednost'), // polje vrednost
        ];
    }

    // Period ugovorenih radova
    public function ugovoreniPeriod()
    {
        $planovi = $this->planUgovaranja()->get();
        return [
            'start' => $planovi->min('pocetak_ir'),
            'end' => $planovi->max('kraj_ir'),
        ];
    }
    public function kontakti()
    {
        return $this->hasMany(KontaktOsoba::class, 'partner_id');
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
    public function kategorijeRadova()
    {
        return $this->hasMany(PartnerKategorijeRadova::class, 'partner_id');
    }

    public function kadrovskiPotencijal()
    {
        return $this->belongsTo(KadrovskiPotencijal::class);
    }

    public function inostranstvoOpcija()
    {
        return $this->belongsTo(InostranstvoOpcija::class);
    }

    public function fleksibilnostPlacanjaOpcija()
    {
        return $this->belongsTo(FleksibilnostPlacanjaOpcija::class);
    }

    public function subcategory()
    {
        return $this->belongsTo(PoslovniPartnerSubcategory::class);
    }
}
