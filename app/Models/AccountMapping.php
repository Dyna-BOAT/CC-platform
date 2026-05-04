<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountMapping extends Model
{
    protected $table = 'account_mappings';

    protected $fillable = [
        'account_group',
        'aop_code',
        'description',
        'report_type',
    ];

    public function scopeBilansUspeha($query)
    {
        return $query->where('report_type', 'bilans_uspeha');
    }

    public function scopeBilansStanja($query)
    {
        return $query->where('report_type', 'bilans_stanja');
    }
}
