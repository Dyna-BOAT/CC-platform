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
        'vrednost',
        'verzija_br',
        'pocetak_radova',
        'datum_predavanja',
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
