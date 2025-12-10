<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FileUserStatus extends Model
{
    protected $table = 'file_user_status';

    public $fillable = [
        'file_id',
        'user_id',
        'status',
        'color'
    ];

    /**
     * Status pripada fajlu
     */
    public function file()
    {
        return $this->belongsTo(File::class, 'file_id');
    }

    /**
     * Status pripada korisniku
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
