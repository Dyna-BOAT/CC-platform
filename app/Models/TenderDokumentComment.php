<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenderDokumentComment extends Model
{
    protected $table = 'tender_dokument_comments';

    protected $fillable = [
        'tender_id',
        'source_path',
        'user_id',
        'body',
    ];

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
