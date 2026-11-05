<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OfferComparisonSheetBlob extends Model
{
    protected $fillable = [
        'offer_comparison_id',
        'source_file',
        'source_sheet',
        'payload',
    ];

    protected $casts = [
        'payload' => 'array',
    ];

    public function comparison(): BelongsTo
    {
        return $this->belongsTo(OfferComparison::class, 'offer_comparison_id');
    }

    public static function packKey(string $file, string $sheet): string
    {
        return trim($file).'||'.trim($sheet);
    }

    /**
     * @return array{0: string, 1: string}
     */
    public static function unpackKey(string $key): array
    {
        $parts = explode('||', $key, 2);

        return [trim((string) ($parts[0] ?? '')), trim((string) ($parts[1] ?? ''))];
    }
}
