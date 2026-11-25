<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PredmerPrepareDraft extends Model
{
    protected $fillable = [
        'project_id',
        'user_id',
        'document_type',
        'version_no',
        'status',
        'row_count',
        'source_count',
        'dinamika_verzija_br',
        'confirmed_at',
        'confirmed_by',
        'lista_ponuda_id',
        'ponuda_dokument_id',
        'tender_ponuda_id',
        'payload',
    ];

    protected $casts = [
        'payload' => 'array',
        'version_no' => 'integer',
        'row_count' => 'integer',
        'source_count' => 'integer',
        'dinamika_verzija_br' => 'integer',
        'confirmed_at' => 'datetime',
    ];

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function tenderPonuda(): BelongsTo
    {
        return $this->belongsTo(TenderPonuda::class, 'tender_ponuda_id');
    }

    public function sources(): HasMany
    {
        return $this->hasMany(PredmerPrepareDraftSource::class)->orderBy('sort_order')->orderBy('id');
    }

    public function draftRows(): HasMany
    {
        return $this->hasMany(PredmerPrepareDraftRow::class)->orderBy('row_index')->orderBy('id');
    }

    /** @return list<array<string, mixed>> */
    public function rows(): array
    {
        $draftRows = $this->relationLoaded('draftRows') ? $this->draftRows : $this->draftRows()->get();
        if ($draftRows->isNotEmpty()) {
            return $draftRows
                ->map(fn (PredmerPrepareDraftRow $row) => $this->rowModelToPayload($row))
                ->values()
                ->all();
        }

        return array_values($this->payload['rows'] ?? []);
    }

    public function setRows(array $rows): void
    {
        $payload = $this->payload ?? [];
        $payload['rows'] = array_values($rows);
        $this->payload = $payload;
        $this->row_count = count($rows);
    }

    /** @return array<string, mixed> */
    public function meta(): array
    {
        return (array) ($this->payload['meta'] ?? []);
    }

    public function setMeta(array $meta): void
    {
        $payload = $this->payload ?? [];
        $payload['meta'] = $meta;
        $this->payload = $payload;
    }

    public function syncNormalizedRowsFromPayload(): void
    {
        $rows = array_values($this->payload['rows'] ?? []);
        $meta = $this->meta();
        $sourcesMeta = collect($meta['loaded_sheet_entries'] ?? []);
        $sourcesByKey = [];

        $this->sources()->delete();
        $this->draftRows()->delete();

        foreach ($sourcesMeta as $sortOrder => $src) {
            $source = $this->sources()->create([
                'source_key' => $src['key'] ?? null,
                'source_file' => $src['file_name'] ?? null,
                'source_sheet' => $src['sheet'] ?? null,
                'source_label' => $src['source_label'] ?? null,
                'file_path' => $src['file_path'] ?? null,
                'row_count' => 0,
                'sort_order' => $sortOrder,
                'meta' => $src,
            ]);
            if (! empty($src['key'])) {
                $sourcesByKey[(string) $src['key']] = $source;
            }
        }

        $sourceCounters = [];
        foreach ($rows as $idx => $row) {
            $sourceKey = (($row['file_path'] ?? null) && ($row['source_sheet'] ?? null))
                ? ((string) $row['file_path'].'::'.$row['source_sheet'])
                : null;
            $source = $sourceKey ? ($sourcesByKey[$sourceKey] ?? null) : null;
            if (! $source && ! empty($row['source_sheet'])) {
                $source = $this->sources()
                    ->where('source_sheet', (string) $row['source_sheet'])
                    ->orderBy('id')
                    ->first();
            }
            $sourceId = $source?->id;
            $sortIndex = $sourceId ? (($sourceCounters[$sourceId] ?? 0) + 1) : ($idx + 1);
            if ($sourceId) {
                $sourceCounters[$sourceId] = $sortIndex;
            }

            $this->draftRows()->create([
                'predmer_prepare_draft_source_id' => $sourceId,
                'row_index' => $idx,
                'sort_index' => $sortIndex,
                'source_row' => isset($row['source_row']) ? (int) $row['source_row'] : null,
                'row_type' => (string) ($row['row_type'] ?? 'stavka'),
                'pozicija_predmera' => $row['pozicija_predmera'] ?? $row['redni_broj_pozicije'] ?? null,
                'sifra' => $row['sifra'] ?? null,
                'opis_aktivnosti' => $row['opis_aktivnosti'] ?? null,
                'jedinica_mere' => $row['jedinica_mere'] ?? null,
                'kolicina' => $this->safeDecimal($row['kolicina'] ?? null),
                'kolicina_predmer' => $this->safeDecimal($row['kolicina_predmer'] ?? null),
                'cena' => $this->safeDecimal($row['cena'] ?? null),
                'vrednost_izlazna_ponuda' => $this->safeDecimal($row['vrednost_izlazna_ponuda'] ?? null),
                'tip_angazovanja' => $row['tip_angazovanja'] ?? null,
                'grupa_radova_id' => $row['grupa_radova_id'] ?? null,
                'vrsta_radova_id' => $row['vrsta_radova_id'] ?? null,
                'pozicija_radova_id' => $row['pozicija_radova_id'] ?? null,
                'podpozicija_radova_id' => $row['podpozicija_radova_id'] ?? null,
                'napomene' => $row['napomene'] ?? null,
                'planirani_pocetak' => $row['planirani_pocetak'] ?? null,
                'planirani_kraj' => $row['planirani_kraj'] ?? null,
                'pocetak_ir' => $row['pocetak_ir'] ?? null,
                'kraj_ir' => $row['kraj_ir'] ?? null,
                'row_payload' => $row,
            ]);
        }

        foreach ($this->sources()->get() as $source) {
            $source->row_count = (int) ($sourceCounters[$source->id] ?? 0);
            $source->save();
        }

        $this->source_count = $this->sources()->count();
        $this->row_count = count($rows);
        $this->save();
        $this->load('sources', 'draftRows');
    }

    /**
     * Poslednji draft projekta bez učitavanja ogromnog JSON payload-a
     * (izbegava MySQL "Out of sort memory" pri ORDER BY na full redovima).
     */
    public static function latestSummaryForProject(int $projectId, string $documentType = 'predmer'): ?self
    {
        $latestId = static::query()
            ->where('project_id', $projectId)
            ->where('document_type', $documentType)
            ->max('id');

        if (! $latestId) {
            return null;
        }

        return static::query()->find($latestId, [
            'id',
            'project_id',
            'user_id',
            'document_type',
            'version_no',
            'status',
            'row_count',
            'source_count',
            'dinamika_verzija_br',
            'confirmed_at',
            'confirmed_by',
            'created_at',
            'updated_at',
        ]);
    }

    /** @return array<string, mixed> */
    private function rowModelToPayload(PredmerPrepareDraftRow $row): array
    {
        $payload = (array) ($row->row_payload ?? []);

        return array_merge($payload, [
            '_idx' => $row->row_index,
            'sort_index' => $row->sort_index,
            'source_row' => $row->source_row,
            'row_type' => $row->row_type,
            'pozicija_predmera' => $row->pozicija_predmera,
            'redni_broj_pozicije' => $payload['redni_broj_pozicije'] ?? $row->pozicija_predmera,
            'sifra' => $row->sifra,
            'opis_aktivnosti' => $row->opis_aktivnosti,
            'jedinica_mere' => $row->jedinica_mere,
            'kolicina' => $row->kolicina,
            'kolicina_predmer' => $row->kolicina_predmer,
            'cena' => $row->cena,
            'vrednost_izlazna_ponuda' => $row->vrednost_izlazna_ponuda,
            'tip_angazovanja' => $row->tip_angazovanja ?? ($payload['tip_angazovanja'] ?? null),
            'grupa_radova_id' => $row->grupa_radova_id,
            'vrsta_radova_id' => $row->vrsta_radova_id,
            'pozicija_radova_id' => $row->pozicija_radova_id,
            'podpozicija_radova_id' => $row->podpozicija_radova_id,
            'napomene' => $row->napomene,
            'planirani_pocetak' => $row->planirani_pocetak,
            'planirani_kraj' => $row->planirani_kraj,
            'pocetak_ir' => $row->pocetak_ir,
            'kraj_ir' => $row->kraj_ir,
            'source_sheet' => $payload['source_sheet'] ?? $row->source?->source_sheet,
            'source_file' => $payload['source_file'] ?? $row->source?->source_file,
            'file_path' => $payload['file_path'] ?? $row->source?->file_path,
        ]);
    }

    /**
     * DECIMAL(18,4) max abs value ≈ 1e14. Reject garbage from Excel mis-parses.
     */
    private function safeDecimal(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        $n = (float) $value;
        if (! is_finite($n) || abs($n) >= 1e14) {
            return null;
        }

        return $n;
    }
}
