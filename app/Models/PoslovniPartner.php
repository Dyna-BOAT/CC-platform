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
        return PonudaDokument::whereHas('ponuda', function ($q) {
            $q->whereHas('planUgovaranja', function ($q2) {
                $q2->where('kooperant', $this->id);
            });
        });
    }

    // Broj ukupnih i odobrenih ponuda
    public function ponudeStatistika()
    {
        $ponude = $this->ponudeKooperant()->get();
        return [
            'total' => $ponude->count(),
            'approved' => $ponude->where('approved', true)->count(),
            'odobrene_vrednost' => $ponude->where('approved', true)->sum('vrednost_radova') // ako postoji polje vrednost_radova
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
}
