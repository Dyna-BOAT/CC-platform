<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubcontractorList extends Model
{

    protected $fillable = [
        'project_id',
        'user_id',
        'redni_broj',
        'vrsta_radova',
        'naziv_firme',
        'partner_id'
    ];

    protected $dates = [
        'datum',
    ];
}
