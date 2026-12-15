<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class OfferComparison extends Model
{
    protected $fillable = [
        'project_id',
        'tender_id',
        'user_id',
        'title',
        'predmer_drive_file_id',
        'predmer_name',
        'predmer_url',
        'status',
        'error_message',
        'meta',
    ];

    protected $casts = [
        'meta' => 'array',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function tender(): BelongsTo
    {
        return $this->belongsTo(Tender::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bids(): HasMany
    {
        return $this->hasMany(OfferComparisonBid::class)->orderBy('sort_order')->orderBy('id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(OfferComparisonLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function izlaznaDrafts(): HasMany
    {
        return $this->hasMany(OfferComparisonIzlaznaDraft::class)->orderByDesc('version_no');
    }

    public function sheetStatuses(): HasMany
    {
        return $this->hasMany(OfferComparisonSheetStatus::class);
    }

    public function sheetBlobs(): HasMany
    {
        return $this->hasMany(OfferComparisonSheetBlob::class);
    }

    public function isReady(): bool
    {
        return $this->status === 'ready';
    }

    /**
     * @return list<string>|null  null = nije eksplicitno birano (default: svi osim rekapa)
     */
    public function predmerSheets(): ?array
    {
        if (! $this->predmerSheetsExplicit()) {
            $sheets = $this->meta['predmer_sheets'] ?? null;
            if (! is_array($sheets) || $sheets === []) {
                return null;
            }

            return array_values(array_map('strval', $sheets));
        }

        $sheets = $this->meta['predmer_sheets'] ?? [];

        return is_array($sheets)
            ? array_values(array_filter(array_map('strval', $sheets), static fn ($s) => $s !== ''))
            : [];
    }

    public function predmerSheetsExplicit(): bool
    {
        return (bool) (($this->meta ?? [])['predmer_sheets_explicit'] ?? false);
    }

    /**
     * Izrada izlazne je u toku ako postoji neobjavljen draft ili
     * bar jedan sheet označen kao spreman, a još nema objavljene izlazne.
     */
    public function izlaznaInProgress(): bool
    {
        if ($this->izlaznaPublished()) {
            return false;
        }

        if ($this->relationLoaded('izlaznaDrafts')) {
            if ($this->izlaznaDrafts->contains(fn (OfferComparisonIzlaznaDraft $d) => ! $d->isPublished())) {
                return true;
            }
        } elseif (Schema::hasTable('offer_comparison_izlazna_drafts')) {
            if ($this->izlaznaDrafts()->where('status', '!=', 'published')->exists()) {
                return true;
            }
        }

        if (isset($this->open_izlazna_drafts_count) && (int) $this->open_izlazna_drafts_count > 0) {
            return true;
        }

        if (isset($this->ready_sheets_count)) {
            return (int) $this->ready_sheets_count > 0;
        }

        if ($this->relationLoaded('sheetStatuses')) {
            return $this->sheetStatuses->contains(fn ($s) => (bool) $s->is_ready);
        }

        if (Schema::hasTable('offer_comparison_sheet_statuses')) {
            return $this->sheetStatuses()->where('is_ready', true)->exists();
        }

        return false;
    }

    public function izlaznaPublished(): bool
    {
        if (! empty($this->meta['izlazna_ponuda_id'])) {
            return true;
        }

        if (isset($this->published_izlazna_drafts_count)) {
            return (int) $this->published_izlazna_drafts_count > 0;
        }

        if ($this->relationLoaded('izlaznaDrafts')) {
            return $this->izlaznaDrafts->contains(fn (OfferComparisonIzlaznaDraft $d) => $d->isPublished());
        }

        if (Schema::hasTable('offer_comparison_izlazna_drafts')) {
            return $this->izlaznaDrafts()->where('status', 'published')->exists();
        }

        return false;
    }

    /** @var array<string, string> */
    public const SHEET_ROLES = [
        'materijal' => 'Samo materijal',
        'opis' => 'OPIS',
        'legenda' => 'LEGENDA',
        'prilog' => 'Prilog',
        'rekapitulacija' => 'Rekapitulacija — formule kao predmer',
    ];

    /** @var list<string> */
    public const SHEET_ROLES_OUTSIDE_OBRADA = ['opis', 'legenda', 'prilog', 'rekapitulacija'];

    /** @var list<string> Nisu u listi sheetova grida. Rekapitulacija ostaje u gridu. */
    public const SHEET_ROLES_OUTSIDE_GRID = ['opis', 'legenda', 'prilog'];

    public function lineIsFullyCovered(OfferComparisonLine $line): bool
    {
        if ($this->sheetExcludedFromObrada($line->source_file, $line->source_sheet) || ! $line->isObradaPosition()) {
            return true;
        }
        $bids = $this->relationLoaded('bids') ? $this->bids : $this->bids()->get();

        return $line->isFullyCovered(
            $bids,
            $this->sheetIsMaterialOnly($line->source_file, $line->source_sheet),
            $this
        );
    }

    public function sheetRole(?string $file, ?string $sheet): ?string
    {
        $roles = $this->meta['sheet_roles'] ?? [];
        $role = is_array($roles) ? $this->matchSheetFlag($roles, $file, $sheet) : null;
        if (is_string($role) && isset(self::SHEET_ROLES[$role])) {
            return $role;
        }
        $legacy = $this->meta['material_only_sheets'] ?? [];
        if (is_array($legacy) && $this->matchSheetFlag($legacy, $file, $sheet)) {
            return 'materijal';
        }

        return null;
    }

    public function sheetIsMaterialOnly(?string $file, ?string $sheet): bool
    {
        return $this->sheetRole($file, $sheet) === 'materijal';
    }

    public function sheetExcludedFromObrada(?string $file, ?string $sheet): bool
    {
        if (in_array($this->fileGridRole($file), ['opis', 'prilog'], true)) {
            return true;
        }

        return in_array($this->sheetRole($file, $sheet), self::SHEET_ROLES_OUTSIDE_OBRADA, true);
    }

    public function sheetExcludedFromObradaGrid(?string $file, ?string $sheet): bool
    {
        return in_array($this->sheetRole($file, $sheet), self::SHEET_ROLES_OUTSIDE_GRID, true);
    }

    /**
     * Oznaka celog dokumenta pri izboru za analizu: opis ili prilog.
     * Predmer i predračun ostaju u gridu.
     */
    public function fileGridRole(?string $fileName): ?string
    {
        $stored = $this->meta['predmer_file_roles']['by_name'] ?? null;
        if (! is_array($stored) || $stored === []) {
            return null;
        }
        $name = mb_strtolower(trim((string) $fileName));
        if ($name === '') {
            return null;
        }
        $base = mb_strtolower(trim((string) basename(str_replace('\\', '/', (string) $fileName))));
        foreach ($stored as $label => $role) {
            if (! in_array($role, ['opis', 'prilog'], true)) {
                continue;
            }
            $candidate = mb_strtolower(trim((string) $label));
            if ($candidate === $name || $candidate === $base) {
                return $role;
            }
        }

        return null;
    }

    public function excludedFromPredmerGrid(?string $file, ?string $sheet): bool
    {
        if (in_array($this->fileGridRole($file), ['opis', 'prilog'], true)) {
            return true;
        }

        return $this->sheetExcludedFromObradaGrid($file, $sheet);
    }

    public function lineCountsForObrada(OfferComparisonLine $line): bool
    {
        return ! $this->sheetExcludedFromObrada($line->source_file, $line->source_sheet)
            && $line->isObradaPosition();
    }

    private function matchSheetFlag(array $flags, ?string $file, ?string $sheet): mixed
    {
        if ($flags === []) {
            return null;
        }
        $file = trim((string) $file);
        $sheet = trim((string) $sheet);
        $short = preg_match('/^F\d+:\s*(.+)$/u', $sheet, $m) ? $m[1] : $sheet;
        foreach ($flags as $key => $value) {
            if ($value === false || $value === null || $value === '' || $value === 0 || $value === '0') {
                continue;
            }
            $parts = explode('||', (string) $key, 2);
            $storedFile = trim((string) ($parts[0] ?? ''));
            $storedSheet = trim((string) ($parts[1] ?? ''));
            if ($storedFile !== '' && $file !== '' && $storedFile !== $file) {
                continue;
            }
            $storedShort = preg_match('/^F\d+:\s*(.+)$/u', $storedSheet, $sm) ? $sm[1] : $storedSheet;
            if ($storedSheet === $sheet || $storedSheet === $short || $storedShort === $sheet || $storedShort === $short) {
                return $value === true ? true : $value;
            }
        }

        return null;
    }
}
