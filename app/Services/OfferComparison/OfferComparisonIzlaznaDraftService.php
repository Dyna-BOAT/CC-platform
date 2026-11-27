<?php

namespace App\Services\OfferComparison;

use App\Http\Adapter\TenderStorage;
use App\Models\OfferComparison;
use App\Models\OfferComparisonIzlaznaDraft;
use App\Models\TenderDocument;
use App\Models\TenderPonuda;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class OfferComparisonIzlaznaDraftService
{
    public function __construct(
        private readonly OfferComparisonComposer $composer,
    ) {}

    public function tablesReady(): bool
    {
        return Schema::hasTable('offer_comparison_izlazna_drafts');
    }

    public function saveDraft(OfferComparison $comparison, float $marginPercent = 0): OfferComparisonIzlaznaDraft
    {
        if (! $this->tablesReady()) {
            throw new \RuntimeException('Tabela draftova nije migrirana.');
        }

        $comparison->load(['bids.partner:id,naziv', 'lines.values']);
        $composed = $this->composer->compose($comparison);
        $marginPercent = round($marginPercent, 4);

        $nextVersion = (int) ($comparison->izlaznaDrafts()->max('version_no') ?? 0) + 1;
        $lineCount = $comparison->lines->count();
        $filledCount = $comparison->lines->filter(fn ($l) => $comparison->lineIsFullyCovered($l))->count();

        $metaNow = is_array($comparison->meta) ? $comparison->meta : [];
        $snapshotMetaKeys = [
            'pecat_linije',
            'nulta_fi',
            'price_slot_picks',
            'jc_izmena_pick',
            'jc_izmena_amount',
            'predmer_jc_izmena',
        ];
        $snapshotMeta = [];
        foreach ($snapshotMetaKeys as $key) {
            if (array_key_exists($key, $metaNow)) {
                $snapshotMeta[$key] = $metaNow[$key];
            }
        }

        $snapshot = [
            'lines' => $comparison->lines->map(fn ($line) => [
                'line_id' => (int) $line->id,
                'match_key' => $line->match_key,
                'sifra' => $line->sifra,
                'opis' => $line->opis,
                'kolicina' => $line->predmer_kolicina,
                'selected_bid_id' => $line->selected_bid_id ? (int) $line->selected_bid_id : null,
                'selected_rad_bid_id' => $line->selected_rad_bid_id ? (int) $line->selected_rad_bid_id : null,
                'selected_materijal_bid_id' => $line->selected_materijal_bid_id ? (int) $line->selected_materijal_bid_id : null,
            ])->values()->all(),
            'selected_count' => $composed['selected_count'] ?? 0,
            'total_lines' => $lineCount,
            'filled_lines' => $filledCount,
            'fill_percent' => $lineCount > 0 ? (int) round(100 * $filledCount / $lineCount) : 0,
            'margin_percent' => $marginPercent,
            'predmer_sheets' => $comparison->predmerSheets(),
            'bid_sheets' => $comparison->bids->mapWithKeys(
                fn ($b) => [(string) $b->id => $b->selected_sheets]
            )->all(),
            'meta' => $snapshotMeta,
        ];

        $meta = $comparison->meta ?? [];
        $meta['margin_percent'] = $marginPercent;
        $meta['obrada_saved_at'] = now()->toIso8601String();
        $comparison->update(['meta' => $meta]);

        return OfferComparisonIzlaznaDraft::create([
            'offer_comparison_id' => $comparison->id,
            'version_no' => $nextVersion,
            'status' => 'draft',
            'snapshot_json' => $snapshot,
            'total' => $composed['total'] ?? null,
            'created_by' => Auth::id(),
        ]);
    }

    public function copyDraft(OfferComparison $comparison, OfferComparisonIzlaznaDraft $source): OfferComparisonIzlaznaDraft
    {
        if ((int) $source->offer_comparison_id !== (int) $comparison->id) {
            throw new \RuntimeException('Draft ne pripada ovoj analizi.');
        }

        $nextVersion = (int) ($comparison->izlaznaDrafts()->max('version_no') ?? 0) + 1;
        $payload = [
            'offer_comparison_id' => $comparison->id,
            'version_no' => $nextVersion,
            'status' => 'draft',
            'snapshot_json' => is_array($source->snapshot_json) ? $source->snapshot_json : [],
            'total' => $source->total,
            'created_by' => Auth::id(),
        ];
        if (Schema::hasColumn('offer_comparison_izlazna_drafts', 'comment')) {
            $payload['comment'] = $source->comment;
        }
        $predmerPath = $this->duplicateStoredFile($source->predmer_disk_path, (int) $comparison->id, $nextVersion, 'predmer');
        $predracunPath = $this->duplicateStoredFile($source->predracun_disk_path, (int) $comparison->id, $nextVersion, 'predracun');
        if ($predmerPath) {
            $payload['predmer_disk_path'] = $predmerPath;
            $payload['predmer_original_name'] = $source->predmer_original_name;
        }
        if ($predracunPath) {
            $payload['predracun_disk_path'] = $predracunPath;
            $payload['predracun_original_name'] = $source->predracun_original_name;
        }

        return OfferComparisonIzlaznaDraft::create($payload);
    }

    public function deleteDraft(OfferComparison $comparison, OfferComparisonIzlaznaDraft $draft): void
    {
        if ((int) $draft->offer_comparison_id !== (int) $comparison->id) {
            throw new \RuntimeException('Draft ne pripada ovoj analizi.');
        }

        $zipPath = is_array($draft->snapshot_json) ? ($draft->snapshot_json['izlazna_zip_path'] ?? null) : null;
        foreach ([$draft->predmer_disk_path, $draft->predracun_disk_path, $zipPath] as $relative) {
            if (is_string($relative) && $relative !== '' && Storage::disk('local')->exists($relative)) {
                Storage::disk('local')->delete($relative);
            }
        }

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $changed = false;
        foreach (['opened_draft_id', 'izlazna_draft_id'] as $key) {
            if ((int) ($meta[$key] ?? 0) === (int) $draft->id) {
                unset($meta[$key]);
                $changed = true;
            }
        }
        if ($changed) {
            $comparison->update(['meta' => $meta]);
        }

        $draft->delete();
    }

    public function openDraft(OfferComparison $comparison, OfferComparisonIzlaznaDraft $source): void
    {
        if ((int) $source->offer_comparison_id !== (int) $comparison->id) {
            throw new \RuntimeException('Draft ne pripada ovoj analizi.');
        }

        $comparison->load(['bids', 'lines']);
        $bidIds = $comparison->bids->pluck('id')->map(fn ($id) => (int) $id)->flip();
        $snapshot = is_array($source->snapshot_json) ? $source->snapshot_json : [];
        $linesByKey = $comparison->lines->keyBy(fn ($line) => (string) $line->match_key);
        $linesById = $comparison->lines->keyBy(fn ($line) => (int) $line->id);
        $keepBid = function ($id) use ($bidIds): ?int {
            $id = $id ? (int) $id : 0;

            return $id > 0 && $bidIds->has($id) ? $id : null;
        };

        // Ne briši ništa iz analize — samo prepiši izbore za linije iz snapshota.
        foreach ($snapshot['lines'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $line = null;
            $key = trim((string) ($row['match_key'] ?? ''));
            if ($key !== '' && $linesByKey->has($key)) {
                $line = $linesByKey->get($key);
            } elseif (! empty($row['line_id']) && $linesById->has((int) $row['line_id'])) {
                $line = $linesById->get((int) $row['line_id']);
            }
            if (! $line) {
                continue;
            }
            $line->update([
                'selected_bid_id' => $keepBid($row['selected_bid_id'] ?? null),
                'selected_rad_bid_id' => $keepBid($row['selected_rad_bid_id'] ?? null),
                'selected_materijal_bid_id' => $keepBid($row['selected_materijal_bid_id'] ?? null),
            ]);
        }

        $meta = is_array($comparison->meta) ? $comparison->meta : [];
        $meta['margin_percent'] = round((float) ($snapshot['margin_percent'] ?? ($meta['margin_percent'] ?? 0)), 4);
        $meta['opened_draft_id'] = (int) $source->id;
        $snapshotMeta = is_array($snapshot['meta'] ?? null) ? $snapshot['meta'] : [];
        foreach ([
            'pecat_linije',
            'nulta_fi',
            'price_slot_picks',
            'jc_izmena_pick',
            'jc_izmena_amount',
            'predmer_jc_izmena',
        ] as $key) {
            if (array_key_exists($key, $snapshotMeta)) {
                $meta[$key] = $snapshotMeta[$key];
            }
        }
        $comparison->update(['meta' => $meta]);
    }

    private function duplicateStoredFile(?string $relative, int $comparisonId, int $version, string $kind): ?string
    {
        if (! is_string($relative) || $relative === '' || ! Storage::disk('local')->exists($relative)) {
            return null;
        }
        $ext = pathinfo($relative, PATHINFO_EXTENSION) ?: 'xlsx';
        $dest = 'offer-comparisons/'.$comparisonId.'/drafts/v'.$version.'-'.$kind.'.'.$ext;
        Storage::disk('local')->copy($relative, $dest);

        return $dest;
    }

    public function absolutePath(OfferComparisonIzlaznaDraft $draft, string $kind): ?string
    {
        $rel = $kind === 'predracun' ? $draft->predracun_disk_path : $draft->predmer_disk_path;
        if (! $rel) {
            return null;
        }
        $full = Storage::disk('local')->path($rel);

        return is_file($full) ? $full : null;
    }

    public function publish(
        OfferComparison $comparison,
        OfferComparisonIzlaznaDraft $draft
    ): TenderPonuda {
        if ((int) $draft->offer_comparison_id !== (int) $comparison->id) {
            throw new \RuntimeException('Draft ne pripada ovoj analizi.');
        }
        if ($draft->isPublished()) {
            throw new \RuntimeException('Ovaj draft je već objavljen.');
        }
        if (! $comparison->tender_id) {
            throw new \RuntimeException('Izlazna ponuda se formira samo kada je analiza vezana za tender.');
        }

        $tender = $comparison->tender;
        if (! $tender) {
            throw new \RuntimeException('Tender nije pronađen.');
        }

        $predmerAbs = $this->absolutePath($draft, 'predmer');
        if (! $predmerAbs) {
            throw new \RuntimeException('Nedostaje Excel predmer u draftu.');
        }

        $filename = $draft->predmer_original_name ?: ('izlazna-ponuda-v'.$draft->version_no.'.xlsx');
        $lastVersion = TenderPonuda::where('tender_id', $tender->id)->max('verzija_br') ?? 0;
        $nextVersion = (int) $lastVersion + 1;
        $folderPath = 'Tenderi/'.$tender->name.'/Tenderske Ponude/Ponuda_'.$nextVersion;

        $uploaded = (new TenderStorage)->uploadFile(
            $folderPath,
            new UploadedFile($predmerAbs, $filename, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true)
        );

        $ponuda = TenderPonuda::create([
            'tender_id' => $tender->id,
            'user_id' => Auth::id(),
            'prihvacena' => 'ne',
            'vrednost' => $draft->total,
            'valuta' => 'RSD',
            'verzija_br' => $nextVersion,
            'napomene' => 'Formirano iz analize #'.$comparison->id.' draft v'.$draft->version_no,
        ]);

        TenderDocument::create([
            'tender_id' => $tender->id,
            'tender_ponuda_id' => $ponuda->id,
            'folder_id' => $uploaded['folder_id'],
            'file_id' => $uploaded['file_id'],
            'name' => $uploaded['name'],
            'path' => $folderPath,
            'link' => 'https://drive.google.com/file/d/'.$uploaded['file_id'].'/view',
        ]);

        $draft->update([
            'status' => 'published',
            'tender_ponuda_id' => $ponuda->id,
        ]);

        $meta = $comparison->meta ?? [];
        $meta['izlazna_ponuda_id'] = $ponuda->id;
        $meta['izlazna_ponuda_file_id'] = $uploaded['file_id'];
        $meta['izlazna_draft_id'] = $draft->id;
        $comparison->update(['meta' => $meta]);

        return $ponuda;
    }
}
