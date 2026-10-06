<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserPhoto extends Model
{
    protected $fillable = [
        'album_id',
        'user_id',
        'google_media_id',
        'filename',
        'mime',
        'disk_path',
        'picked_at',
        'taken_at',
    ];

    protected $casts = [
        'picked_at' => 'datetime',
        'taken_at' => 'datetime',
    ];

    public function album(): BelongsTo
    {
        return $this->belongsTo(UserPhotoAlbum::class, 'album_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
