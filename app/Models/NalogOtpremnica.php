<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NalogOtpremnica extends Model
{
    use HasFactory;

    protected $table = 'nalog_otpremnicas';

    protected $fillable = [
        'nalog_id',
        'broj_otpremnice',
        'datum_otpremnice',
        'dobavljac',
        'filename',
        'google_file_id',
        'path',
        'napomena',
        'created_by',
    ];

    protected $casts = [
        'datum_otpremnice' => 'date',
    ];

    public function nalog()
    {
        return $this->belongsTo(Nalog::class, 'nalog_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
