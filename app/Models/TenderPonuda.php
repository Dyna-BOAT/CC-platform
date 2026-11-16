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
        'izlazna_draft_id',
        'mail_za',
        'mail_naslov',
        'mail_poslat_at',
        'mail_user_id',
        'gmail_message_id',
        'gmail_thread_id',
    ];

    protected $casts = [
        'mail_poslat_at' => 'datetime',
    ];

    public function tender()
    {
        return $this->belongsTo(Tender::class);
    }

    public function documents()
    {
        return $this->hasMany(TenderDocument::class, 'tender_ponuda_id');
    }

    public function mailUser()
    {
        return $this->belongsTo(User::class, 'mail_user_id');
    }

    public function izlaznaDraft()
    {
        return $this->belongsTo(OfferComparisonIzlaznaDraft::class, 'izlazna_draft_id');
    }

}
