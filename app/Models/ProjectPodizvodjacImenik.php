<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectPodizvodjacImenik extends Model
{
    protected $table = 'project_podizvodjac_imenici';

    protected $fillable = [
        'project_id',
        'partner_id',
        'kontakt_id',
    ];
}
