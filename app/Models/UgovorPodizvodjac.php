<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UgovorPodizvodjac extends Model
{
    use HasFactory;

    protected $fillable = [
        'plan_ugovaranja_id',
        'odobrena_ponuda_file_id',
        'poslovni_partner_id',
        'google_file_id',
        'vrednost',
        'valuta',
        'uslovi_placanja',
        'bznr',
        'otpad',
        'bankarska_garancija',
        'menica',
        'avans',
        'avans_iznos',
        'pocetak',
        'kraj',
        'dobro_izvrsenje_posla',
        'garancija_garantni_rok',
        'depozit',
        'napomene',

    ];

    protected $casts = [
        'vrednost' => 'decimal:2',
        'bznr' => 'boolean',
        'otpad' => 'boolean',
        'bankarska_garancija' => 'boolean',
        'menica' => 'boolean',
        'avans' => 'boolean',
        'avans_iznos' => 'decimal:2',
        'pocetak' => 'date',
        'kraj' => 'date',
        'dobro_izvrsenje_posla' => 'boolean',
        'garancija_garantni_rok' => 'boolean',
        'depozit' => 'boolean',
    ];

    public function planUgovaranja()
    {
        return $this->belongsTo(PlanUgovaranja::class);
    }

    /** Veza 1:1 sa dokumentom odobrene ponude (plan_ugovaranja_files, type=odobrena_ponuda). */
    public function odobrenaPonudaFile()
    {
        return $this->belongsTo(PlanUgovaranjaFile::class, 'odobrena_ponuda_file_id');
    }

    public function partner()
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }

    public function aneksi()
    {
        return $this->hasMany(AnexUgovorPodizvodjac::class, 'ugovor_podizvodjac_id');
    }
}
