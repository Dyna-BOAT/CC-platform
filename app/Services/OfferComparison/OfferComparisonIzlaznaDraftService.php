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
        private readonly OfferComparisonExcelWriter $writer,
    ) {}

    public function tablesReady(): bool
    {
        return Schema::hasTable('offer_comparison_izlazna_drafts');
    }

    public function saveDraft(OfferComparison $comparison): OfferComparisonIzlaznaDraft
    {
        if (! $this->tablesReady()) {
            throw new \RuntimeException('Tabela draftova nije migrirana.');
        }

        $comparison->load(['bids.partner:id,naziv', 'lines.values']);
        $composed = $this->composer->compose($comparison);

        $nextVersion = (int) ($comparison->izlaznaDrafts()->max('version_no') ?? 0) + 1;
        $dir = 'offer-comparison-drafts/'.$comparison->id;
        Storage::disk('local')->makeDirectory($dir);

        $predmerPath = $this->writer->write($comparison, $composed, 'Predmer');
        $predracunPath = $this->writer->write($comparison, $composed, 'Predracun');

        $predmerName = 'izlazna-v'.$nextVersion.'-predmer.xlsx';
        $predracunName = 'izlazna-v'.$nextVersion.'-predracun.xlsx';
        $predmerRel = $dir.'/'.$predmerName;
        $predracunRel = $dir.'/'.$predracunName;

        Storage::disk('local')->put($predmerRel, file_get_contents($predmerPath));
        Storage::disk('local')->put($predracunRel, file_get_contents($predracunPath));
        @unlink($predmerPath);
        @unlink($predracunPath);

        $lineCount = $comparison->lines->count();
        $filledCount = $comparison->lines->filter(fn ($l) => $l->hasChosenPrice())->count();

        $snapshot = [
            'lines' => collect($composed['lines'])->map(fn ($l) => [
                'line_id' => $l['line_id'] ?? null,
                'sifra' => $l['sifra'] ?? null,
                'opis' => $l['opis'] ?? null,
                'kolicina' => $l['kolicina'] ?? null,
                'cena' => $l['cena'] ?? null,
                'ukupno' => $l['ukupno'] ?? null,
                'source' => $l['source'] ?? null,
                'source_bid_id' => $l['source_bid_id'] ?? null,
                'included' => $l['included'] ?? false,
            ])->values()->all(),
            'selected_count' => $composed['selected_count'] ?? 0,
            'total_lines' => $lineCount,
            'filled_lines' => $filledCount,
            'fill_percent' => $lineCount > 0 ? (int) round(100 * $filledCount / $lineCount) : 0,
            'predmer_sheets' => $comparison->predmerSheets(),
            'bid_sheets' => $comparison->bids->mapWithKeys(
                fn ($b) => [(string) $b->id => $b->selected_sheets]
            )->all(),
        ];

        return OfferComparisonIzlaznaDraft::create([
            'offer_comparison_id' => $comparison->id,
            'version_no' => $nextVersion,
            'status' => 'draft',
            'snapshot_json' => $snapshot,
            'predmer_disk_path' => $predmerRel,
            'predracun_disk_path' => $predracunRel,
            'predmer_original_name' => $predmerName,
            'predracun_original_name' => $predracunName,
            'total' => $composed['total'] ?? null,
            'created_by' => Auth::id(),
        ]);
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
