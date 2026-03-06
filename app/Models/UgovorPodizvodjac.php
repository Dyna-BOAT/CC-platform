<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UgovorPodizvodjac extends Model
{
    use HasFactory;

    protected $fillable = [
        'plan_ugovaranja_id',
        'poslovni_partner_id',
        'google_file_id',
        'vrednost',
        'bznr',
        'otpad',
        'bankarska_garancija',
        'menica',
        'avans',
        'dobro_izvrsenje_posla',
        'garancija_garantni_rok',
        'depozit'

    ];

    protected $casts = [
        'vrednost' => 'decimal:2',
        'bznr' => 'boolean',
        'otpad' => 'boolean',
        'bankarska_garancija' => 'boolean',
        'menica' => 'boolean',
        'avans' => 'boolean',
        'dobro_izvrsenje_posla' => 'boolean',
        'garancija_garantni_rok' => 'boolean',
        'depozit' => 'boolean',
    ];

    public function planUgovaranja() {
        return $this->belongsTo(PlanUgovaranja::class);
    }

    public function partner() {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }

    public function aneksi()
    {
        return $this->hasMany(AnexUgovorPodizvodjac::class, 'ugovor_podizvodjac_id');
    }
}
