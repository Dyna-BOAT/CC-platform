<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlanUgovaranjaFile extends Model
{
    protected $fillable = ['plan_ugovaranja_id', 'type', 'filename', 'google_file_id', 'value', 'currency'];

    protected static function booted(): void
    {
        static::creating(function (self $file) {
            if ($file->getAttribute('value') === null) {
                $file->setAttribute('value', 0);
            }
        });
    }

    public function plan()
    {
        return $this->belongsTo(PlanUgovaranja::class, 'plan_ugovaranja_id');
    }

    /** Veza 1:1: ovaj dokument odobrene ponude može imati najviše jedan ugovor podizvođač. */
    public function ugovorPodizvodjac()
    {
        return $this->hasOne(UgovorPodizvodjac::class, 'odobrena_ponuda_file_id');
    }
}
