<?php

namespace App\Models;

use App\Models\Kategorije\GrupaRadova;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class UgovorInvestitor extends Model
{
    use HasFactory;

    protected $table = 'ugovor_investitors';

    protected $fillable = [
        'project_id',
        'tender_id',
        'poslovni_partner_id',
        'grupa_radova',
        'vrsta_radova',
        'pocetak_radova',
        'vrednost_ugovora',
        'predmet_ugovora',
        'uslovi_placanja',
        'obaveza_izvodjaca',
        'obaveza_investitora',
        'garantni_rok',
        'primopredaja',
        'raskid_ugovora',
        'resavanje_sporova',
        'izmene_dopune',
        'prelazne_odredbe',
        'zavrsne_odredbe',
        'pocetak',
        'kraj',
        'valuta',
        'valuta_placanja',
        'avans',
        'ugovor_dokument_google_file_id',
        'bznr',
        'otpad',
        'bankarska_garancija',
        'menica',
        'garancija_avans',
        'garancija_dobro_izvrsenje_posla',
        'garancija_garantni_rok',
        'garancija_depozit',
        'retencija_dobro_izvrsenje_procenat',
        'primopredaja_datum',
    ];
    protected $casts = [
        'pocetak' => 'datetime',
        'kraj' => 'datetime',
        'primopredaja_datum' => 'date',
        'retencija_dobro_izvrsenje_procenat' => 'decimal:2',
        'bznr' => 'boolean',
        'otpad' => 'boolean',
        'bankarska_garancija' => 'boolean',
        'menica' => 'boolean',
        'garancija_avans' => 'boolean',
        'garancija_dobro_izvrsenje_posla' => 'boolean',
        'garancija_garantni_rok' => 'boolean',
        'garancija_depozit' => 'boolean',
    ];
    // RELACIJE

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function tender()
    {
        return $this->belongsTo(Tender::class);
    }

    public function poslovniPartner()
    {
        return $this->belongsTo(PoslovniPartner::class);
    }
    // public function grupeRadova()
    // {
    //     return $this->hasMany(GrupaRadova::class, 'ugovor_investitor_id');
    // }
    public function grupeRadova()
    {
        return $this->belongsToMany(
            GrupaRadova::class,
            'ugovor_investitor_grupa_radova',
            'ugovor_investitor_id',
            'grupa_radova_id'
        )
            ->withPivot(['vrsta_radova_id', 'napomena']) // tvoja pivot kolona
            ->withTimestamps();
    }

    public function anexi()
    {
        return $this->hasMany(AnexUgovorInvestitor::class, 'ugovor_investitor_id');
    }

    /** ISO kod valute ugovora (RSD/EUR/USD) — polje valuta, ne uslovi plaćanja. */
    public function valutaKod(): string
    {
        foreach ([$this->valuta, $this->valuta_placanja] as $candidate) {
            $code = strtoupper(trim((string) $candidate));
            if (in_array($code, ['RSD', 'EUR', 'USD'], true)) {
                return $code;
            }
        }

        return 'RSD';
    }

    // Kasnije garantni rok kao posebnu tabelu
    // public function garantniRokovi()
    // {
    //     return $this->hasMany(GarantniRok::class);
    // }
}
