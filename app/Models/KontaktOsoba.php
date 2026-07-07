<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KontaktOsoba extends Model
{
    protected $fillable = [
        'partner_id', 'ime', 'prezime', 'email', 'telefon', 'pozicija', 'inactive',
    ];

    public function punoIme(): string
    {
        $ime = trim((string) ($this->ime ?? ''));
        $prezime = trim((string) ($this->prezime ?? ''));

        if ($prezime === '') {
            return $ime;
        }

        if ($ime === '') {
            return $prezime;
        }

        if (str_contains(mb_strtolower($ime), mb_strtolower($prezime))) {
            return $ime;
        }

        return trim($ime . ' ' . $prezime);
    }

    public function partner()
    {
        return $this->belongsTo(PoslovniPartner::class, 'partner_id');
    }
}
