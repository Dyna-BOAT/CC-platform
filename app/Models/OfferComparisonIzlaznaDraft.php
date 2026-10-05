<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferComparisonIzlaznaDraft extends Model
{
    protected $table = 'offer_comparison_izlazna_drafts';

    protected $fillable = [
        'offer_comparison_id',
        'version_no',
        'status',
        'snapshot_json',
        'predmer_disk_path',
        'predracun_disk_path',
        'predmer_original_name',
        'predracun_original_name',
        'total',
        'tender_ponuda_id',
        'created_by',
        'comment',
    ];

    protected $casts = [
        'snapshot_json' => 'array',
        'total' => 'float',
        'version_no' => 'integer',
    ];

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(OfferComparison::class, 'offer_comparison_id');
    }

    public function tenderPonuda(): BelongsTo
    {
        return $this->belongsTo(TenderPonuda::class, 'tender_ponuda_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /**
     * Lista i bedževi. Bez snapshot_json, da ORDER BY ne sortira ceo snimak obrade.
     */
    public function scopeForList($query)
    {
        return $query->select([
            'id',
            'offer_comparison_id',
            'version_no',
            'status',
            'tender_ponuda_id',
            'total',
            'created_at',
        ]);
    }
}
