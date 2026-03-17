<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NalogItem extends Model
{
    use HasFactory;

    protected $table = 'nalog_items';

    protected $fillable = [
        'nalog_id',
        'rb',
        'naziv',
        'jedinica',
        'kolicina',
        'napomena',
        'obradjena',
        'napomena_obrade',
        'created_by',
    ];

    protected $casts = [
        'obradjena' => 'boolean',
    ];

    public function nalog()
    {
        return $this->belongsTo(Nalog::class, 'nalog_id');
    }
}

