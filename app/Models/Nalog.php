<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Nalog extends Model
{
    use HasFactory;

    protected $table = 'nalogs';

    protected $fillable = [
        'nalog',
        'datum_naloga',
        'projekat',
        'project_id',
        'category',
        'dokument',
        'naziv_konta',
        'opis',
        'status',
        'created_by',
    ];

    protected $casts = [
        'datum_naloga' => 'date',
    ];

    public function racuni()
    {
        return $this->hasMany(RacunNaloga::class, 'nalog_id');
    }

    public function project()
    {
        return $this->belongsTo(\App\Models\Project::class, 'project_id');
    }

    public function otpremnice()
    {
        return $this->hasMany(NalogOtpremnica::class, 'nalog_id');
    }

    public function creator()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}
