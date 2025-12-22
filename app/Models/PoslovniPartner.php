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
        return $this->planUgovaranja()
            ->with(['project'])
            ->select(['id', 'kooperant', 'project_id', 'pocetak_ir', 'kraj_ir', 'vrednost_radova']);
    }
}
