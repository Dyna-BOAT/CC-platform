<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PlanNabavkaCollection extends Model
{
    use HasFactory;

    protected $table = 'plan_nabavka_collections';

    protected $fillable = [
        'plan_nabavka_id', 'amount', 'currency', 'collected_at', 'method', 'note', 'poslovni_partner_id',
    ];

    public function plan()
    {
        return $this->belongsTo(PlanNabavka::class, 'plan_nabavka_id');
    }

    public function partner()
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }
}
