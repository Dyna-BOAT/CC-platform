<?php

namespace App\Models;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PonudaInvestitoru extends Model
{
    use HasFactory;

    protected $table = 'ponude_investitoru';

    protected $fillable = [
        'project_id',
        'investitor_partner_id',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'dinamika_izvodjenja_id',
        'naslov',
        'predmet',
        'napomene',
        'dopunska_ponuda',
        'vrednost',
        'valuta',
        'rok_vazenja',
        'status',
        'status_napomena',
        'datum_slanja',
        'datum_odgovora',
        'email_to',
        'email_cc',
        'email_subject',
        'email_body',
        'google_drive_file_id',
        'lokalni_attach_path',
        'sent_by_user_id',
        'status_changed_by_user_id',
    ];

    protected $casts = [
        'vrednost' => 'decimal:2',
        'rok_vazenja' => 'date',
        'datum_slanja' => 'datetime',
        'datum_odgovora' => 'datetime',
        'dopunska_ponuda' => 'boolean',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function investitor()
    {
        return $this->belongsTo(PoslovniPartner::class, 'investitor_partner_id');
    }

    public function grupaRadova()
    {
        return $this->belongsTo(GrupaRadova::class, 'grupa_radova_id');
    }

    public function vrstaRadova()
    {
        return $this->belongsTo(VrstaRadova::class, 'vrsta_radova_id');
    }

    public function pozicijaRadova()
    {
        return $this->belongsTo(PozicijaRadova::class, 'pozicija_radova_id');
    }

    public function dinamikaIzvodjenja()
    {
        return $this->belongsTo(DinamikaIzvodjenja::class, 'dinamika_izvodjenja_id');
    }

    public function dinamikeStavke()
    {
        return $this->belongsToMany(
            DinamikaIzvodjenja::class,
            'ponuda_investitoru_dinamika',
            'ponuda_investitoru_id',
            'dinamika_izvodjenja_id'
        )->withTimestamps();
    }

    public function sentBy()
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }

    public function statusChangedBy()
    {
        return $this->belongsTo(User::class, 'status_changed_by_user_id');
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'odobrena' => 'bg-success',
            'odbijena' => 'bg-danger',
            default    => 'bg-warning text-dark',
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            'odobrena' => 'Odobrena',
            'odbijena' => 'Odbijena',
            default    => 'Poslata',
        };
    }
}
