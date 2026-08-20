<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ListaPonudaActivity extends Model
{
    protected $fillable = [
        'lista_ponuda_id',
        'ponuda_dokument_id',
        'project_id',
        'tender_id',
        'user_id',
        'action',
        'comment',
        'meta',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'meta' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function ponuda(): BelongsTo
    {
        return $this->belongsTo(ListaPonuda::class, 'lista_ponuda_id');
    }

    public function dokument(): BelongsTo
    {
        return $this->belongsTo(PonudaDokument::class, 'ponuda_dokument_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
