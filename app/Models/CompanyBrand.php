<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyBrand extends Model
{
    protected $fillable = [
        'display_name',
        'logo_path',
    ];
}
