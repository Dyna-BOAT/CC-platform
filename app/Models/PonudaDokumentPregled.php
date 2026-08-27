<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PonudaDokumentPregled extends Model
{
    public const STATUS_SAGLASAN = 'saglasan';
    public const STATUS_REVIZIJA = 'revizija';
    public const STATUS_ODBIJENA = 'odbijena';

    /** @var array<string, string> */
    public const STATUS_LABELS = [
        self::STATUS_SAGLASAN => 'Saglasan',
        self::STATUS_REVIZIJA => 'Za reviziju',
        self::STATUS_ODBIJENA => 'Odbija',
    ];

    protected $fillable = [
        'ponuda_dokument_id',
        'user_id',
        'status',
        'napomena',
    ];

    public function dokument(): BelongsTo
    {
        return $this->belongsTo(PonudaDokument::class, 'ponuda_dokument_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_SAGLASAN => 'bg-warning text-dark',
            self::STATUS_REVIZIJA => 'bg-warning text-dark',
            self::STATUS_ODBIJENA => 'bg-danger',
            default => 'bg-secondary',
        };
    }
}
