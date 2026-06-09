<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SituacijaUlazna extends Model
{
    protected $table = 'situacija_ulazna';

    protected $fillable = [
        'tip',
        'naziv',
        'broj_projekta',
        'opis',
        'bar',
        'datum',
        'datum_izdavanja',
        'datum_naplate',
        'valuta',
        'procenat_izvedenih_radova',
        'vrednost',
        'project_id',
        'kooperant_id',
        'ugovor_podizvodjac_id',
        'anex_ugovor_podizvodjac_id',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'file_path',
        'obracun_json',
    ];

    protected $casts = [
        'datum' => 'date',
        'datum_izdavanja' => 'date',
        'datum_naplate' => 'date',
        'procenat_izvedenih_radova' => 'decimal:2',
        'vrednost' => 'decimal:2',
        'obracun_json' => 'array',
    ];

    /**
     * Scope to filter by broj_projekta, tip and datum_izdavanja
     */
    public function scopeRelated($query, $broj_projekta = null, $tip = null, $datum_izdavanja = null)
    {
        if ($broj_projekta) {
            $query->where('broj_projekta', $broj_projekta);
        }

        if ($tip) {
            $query->where('tip', $tip);
        }

        if ($datum_izdavanja) {
            $query->whereDate('datum_izdavanja', $datum_izdavanja);
        }

        return $query;
    }

    /**
     * Fetch related records across both ulazna and izlazna by given keys.
     * Controller may call this static helper to merge results from both tables.
     */
    public static function fetchRelatedAcross($projectId, $broj_projekta = null, $tip = null, $datum_izdavanja = null)
    {
        $ulaz = self::where('project_id', $projectId)
            ->related($broj_projekta, $tip)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'kooperant'])
            ->get();

        return $ulaz;
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function grupaRadova()
    {
        return $this->belongsTo(\App\Models\Kategorije\GrupaRadova::class);
    }

    public function vrstaRadova()
    {
        return $this->belongsTo(\App\Models\Kategorije\VrstaRadova::class);
    }

    public function pozicijaRadova()
    {
        return $this->belongsTo(\App\Models\Kategorije\PozicijaRadova::class);
    }
    public function kooperant()
    {
        return $this->belongsTo(PoslovniPartner::class, 'kooperant_id');
    }

    public function ugovorPodizvodjac()
    {
        return $this->belongsTo(UgovorPodizvodjac::class, 'ugovor_podizvodjac_id');
    }

    public function anexUgovorPodizvodjac()
    {
        return $this->belongsTo(AnexUgovorPodizvodjac::class, 'anex_ugovor_podizvodjac_id');
    }

}
