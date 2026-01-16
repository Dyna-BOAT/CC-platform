<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TenderPonuda extends Model
{
    use HasFactory;

    protected $table = 'tender_ponudas';
    protected $fillable = [
        'tender_id',
        'user_id',
        'prihvacena',
        'vrednost',
        'valuta',
        'verzija_br',
        'pocetak_radova',
        'datum_sastanka',
        'zapisnik_sastanka_google_id',
        'datum_predavanja',
        'rok_izvodjenja',
        'napomene',
    ];

    public function tender()
    {
        return $this->belongsTo(Tender::class);
    }

    public function documents()
    {
        return $this->hasMany(TenderDocument::class, 'tender_ponuda_id');
    }

}
