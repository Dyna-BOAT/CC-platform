<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OsnovneVrsteRadova extends Model
{
    use HasFactory;

    protected $table = 'osnovne_vrste_radovas';

    protected $fillable = ['naziv'];
}
