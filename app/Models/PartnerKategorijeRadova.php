<?php

namespace App\Models;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use Illuminate\Database\Eloquent\Model;

class PartnerKategorijeRadova extends Model
{
    protected $table = 'partner_kategorije_radova';

    protected $fillable = [
        'partner_id',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'podpozicija_radova_id'
    ];

    public function partner()
    {
        return $this->belongsTo(PoslovniPartner::class, 'partner_id');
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

    public function podpozicijaRadova()
    {
        return $this->belongsTo(PodpozicijaRadova::class, 'podpozicija_radova_id');
    }
}
