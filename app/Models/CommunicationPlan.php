<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommunicationPlan extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'project_id',
        'tender_id',
        'user_id',
        'inactive',
        'company_name',
        'contributor_role',
        'position',
        'name',
        'phone',
        'email',
        'poslovni_partner_id',
        'kontakt_osoba_id',
    ];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }
    public function tender()
    {
        return $this->belongsTo(Tender::class);
    }
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function poslovniPartner()
    {
        return $this->belongsTo(PoslovniPartner::class, 'poslovni_partner_id');
    }

    public function kontaktOsoba()
    {
        return $this->belongsTo(KontaktOsoba::class, 'kontakt_osoba_id');
    }
}
