<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenderDokumentacijaAnalizaFinding extends Model
{
    protected $table = 'tender_dokumentacija_analiza_findings';

    protected $fillable = [
        'analiza_id',
        'severity',
        'category',
        'work_group',
        'title',
        'reason',
        'source_quote',
        'suggestion',
        'sort_order',
    ];

    public function analiza(): BelongsTo
    {
        return $this->belongsTo(TenderDokumentacijaAnaliza::class, 'analiza_id');
    }
}
