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
        'drzava'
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
            PonudaDokument::class,        // konačni model
            PlanUgovaranja::class,        // posredni model
            'kooperant',                  // FK u PlanUgovaranja prema PoslovniPartner
            'ponuda_id',                  // FK u PonudaDokument prema PlanUgovaranja (ili prilagodi)
            'id',                         // lokalni PK PoslovniPartner
            'id'                          // lokalni PK PlanUgovaranja
        );
    }
}
