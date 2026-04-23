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
        'email'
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
}
