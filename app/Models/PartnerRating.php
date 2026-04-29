<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartnerRating extends Model
{
    protected $table = 'partner_ratings';

    protected $fillable = [
        'partner_id',
        'user_id',
        'stars',
        'comment',
    ];

    protected $casts = [
        'stars' => 'integer',
    ];

    public function partner()
    {
        return $this->belongsTo(PoslovniPartner::class, 'partner_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}

