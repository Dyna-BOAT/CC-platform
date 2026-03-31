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
        'signed_filename',
        'signed_google_file_id',
        'signed_uploaded_at',
        'status',
        'created_by',
    ];

    protected $casts = [
        'datum_naloga' => 'date',
        'signed_uploaded_at' => 'datetime',
    ];

    public function racuni()
    {
        return $this->hasMany(RacunNaloga::class, 'nalog_id');
    }

    public function project()
    {
        return $this->belongsTo(\App\Models\Project::class, 'projekat');
    }

    public function otpremnice()
    {
        return $this->hasMany(NalogOtpremnica::class, 'nalog_id');
    }

    public function items()
    {
        return $this->hasMany(\App\Models\NalogItem::class, 'nalog_id')->orderBy('rb');
    }

    public function creator()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}
