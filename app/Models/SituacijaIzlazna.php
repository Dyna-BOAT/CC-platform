<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use \App\Traits\ParsesLocalizedNumbers;

class SituacijaIzlazna extends Model
{
    use ParsesLocalizedNumbers;
    protected $table = 'situacija_izlazna';

    protected $fillable = [
        'tip',
        'tip_racuna',
        'broj_projekta',
        'naziv',
        'opis',
        'bar',
        'datum',
        'datum_izdavanja',
        'datum_prometa',
        'datum_naplate',
        'valuta',
        'procenat_izvedenih_radova',
        'project_id',
        'investitor_id',
        'ugovor_investitor_id',
        'anex_ugovor_investitor_id',
        'dinamika_izvodjenja_id',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'file_path',
        'vrednost',
        'vrednost_izvor',
        'obracun_excel_drive_path',
        'obracun_json',
    ];

    protected $casts = [
        'datum' => 'date',
        'datum_izdavanja' => 'date',
        'datum_prometa' => 'date',
        'datum_naplate' => 'date',
        'procenat_izvedenih_radova' => 'decimal:2',
        'vrednost' => 'decimal:2',
        'obracun_json' => 'array',
    ];

    public function setVrednostAttribute($value)
    {
        $this->attributes['vrednost'] = $this->parseLocalizedNumber($value);
    }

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
     * Fetch related records across izlazna by given keys.
     * Controller may call this static helper to retrieve izlazna results.
     */
    public static function fetchRelatedAcross($projectId, $broj_projekta = null, $tip = null, $datum_izdavanja = null)
    {
        $izlaz = self::where('project_id', $projectId)
            ->related($broj_projekta, $tip)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'investitor'])
            ->get();

        return $izlaz;
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function investitor()
    {
        return $this->belongsTo(PoslovniPartner::class, 'investitor_id');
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

    public function dinamikaIzvodjenja()
    {
        return $this->belongsTo(DinamikaIzvodjenja::class, 'dinamika_izvodjenja_id');
    }

    public function rekapitulacijaStavke()
    {
        return $this->hasMany(SituacijaIzlaznaRekapitulacijaStavka::class, 'situacija_izlazna_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function resolvedTipRacuna(): ?string
    {
        if (!empty($this->tip_racuna)) {
            return (string) $this->tip_racuna;
        }
        if (!empty($this->anex_ugovor_investitor_id)) {
            return 'anex';
        }
        if (!empty($this->dinamika_izvodjenja_id)) {
            return 'dopunska_ponuda';
        }
        if (!empty($this->ugovor_investitor_id)) {
            return 'ugovor';
        }

        return null;
    }

    public function tipRacunaLabel(): string
    {
        return match ((string) ($this->tip ?? '')) {
            'avans' => 'Avans',
            'privremena' => 'Privremena',
            'konacna' => 'Konačna',
            'racun' => 'Račun',
            default => $this->tip ? (string) $this->tip : '—',
        };
    }

    public function tipObligacijeLabel(): string
    {
        return match ($this->resolvedTipRacuna()) {
            'ugovor' => 'Ugovor',
            'anex' => 'Aneks',
            'dopunska_ponuda' => 'Dopunska ponuda',
            default => '—',
        };
    }
}
