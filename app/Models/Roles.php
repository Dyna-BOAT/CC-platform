<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Roles extends Model
{
    protected $fillable = [
        'name',
        'gurad_name',
        'created_at',
        'updated_at'
    ];
}
