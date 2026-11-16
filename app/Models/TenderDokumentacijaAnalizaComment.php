<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenderDokumentacijaAnalizaComment extends Model
{
    protected $table = 'tender_dokumentacija_analiza_comments';

    protected $fillable = [
        'analiza_id',
        'source_path',
        'user_id',
        'body',
    ];

    public function analiza(): BelongsTo
    {
        return $this->belongsTo(TenderDokumentacijaAnaliza::class, 'analiza_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
