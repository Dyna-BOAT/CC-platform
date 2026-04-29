<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KontaktOsoba extends Model
{
    protected $fillable = [
        'partner_id', 'ime', 'prezime', 'email', 'telefon', 'pozicija', 'inactive'
    ];

    public function partner()
    {
        return $this->belongsTo(PoslovniPartner::class, 'partner_id');
    }
}
