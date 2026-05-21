<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanNabavkaOtpremnica extends Model
{
    protected $table = 'plan_nabavka_otpremnicas';

    protected $fillable = [
        'plan_nabavka_id',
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

    public function planNabavka(): BelongsTo
    {
        return $this->belongsTo(PlanNabavka::class, 'plan_nabavka_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
