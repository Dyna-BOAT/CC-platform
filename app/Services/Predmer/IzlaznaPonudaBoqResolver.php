<?php

namespace App\Services\Predmer;

use App\Models\OfferComparisonIzlaznaDraft;
use App\Models\Project;
use App\Models\Tender;
use App\Models\TenderPonuda;
use App\Support\TenderIzvodjenjeDocs;
use Illuminate\Support\Facades\Storage;

class IzlaznaPonudaBoqResolver
{
    /**
     * @return array{
     *   tender:?Tender,
     *   ponuda:?TenderPonuda,
     *   draft:?OfferComparisonIzlaznaDraft,
     *   drive_prefix:?string,
     *   predmer:?array{relative:?string,absolute:?string,original_name:?string,exists:bool},
     *   predracun:?array{relative:?string,absolute:?string,original_name:?string,exists:bool},
     *   zip:?array{relative:?string,exists:bool}
     * }
     */
    public function resolve(Project $project): array
    {
        $tender = $project->tender_id
            ? Tender::query()->find($project->tender_id)
            : null;

        $empty = [
            'tender' => $tender,
            'ponuda' => null,
            'draft' => null,
            'drive_prefix' => null,
            'predmer' => null,
            'predracun' => null,
            'zip' => null,
        ];

        if (! $tender) {
            return $empty;
        }

        $ponuda = TenderPonuda::query()
            ->where('tender_id', $tender->id)
            ->where('prihvacena', 'da')
            ->orderByDesc('verzija_br')
            ->orderByDesc('id')
            ->first();

        if (! $ponuda) {
            return $empty + ['drive_prefix' => TenderIzvodjenjeDocs::finalOfferPrefix($tender)];
        }

        $draft = null;
        if ($ponuda->izlazna_draft_id) {
            $draft = OfferComparisonIzlaznaDraft::query()->find($ponuda->izlazna_draft_id);
        }
        if (! $draft) {
            $draft = OfferComparisonIzlaznaDraft::query()
                ->where('tender_ponuda_id', $ponuda->id)
                ->orderByDesc('id')
                ->first();
        }

        $predmer = $this->fileInfo($draft?->predmer_disk_path, $draft?->predmer_original_name);
        $predracun = $this->fileInfo($draft?->predracun_disk_path, $draft?->predracun_original_name);

        $zipRel = is_array($draft?->snapshot_json)
            ? ($draft->snapshot_json['izlazna_zip_path'] ?? null)
            : null;
        $zip = $zipRel
            ? ['relative' => $zipRel, 'exists' => Storage::disk('local')->exists($zipRel)]
            : null;

        $package = TenderIzvodjenjeDocs::approvedZipPackage($tender);

        return [
            'tender' => $tender,
            'ponuda' => $ponuda,
            'draft' => $draft,
            'drive_prefix' => TenderIzvodjenjeDocs::finalOfferPrefix($tender),
            'predmer' => $predmer,
            'predracun' => $predracun,
            'zip' => $zip ?? [
                'relative' => $package['relative'] ?? null,
                'exists' => (bool) ($package['available'] ?? false),
            ],
        ];
    }

    /**
     * @return array{relative:?string,absolute:?string,original_name:?string,exists:bool}|null
     */
    private function fileInfo(?string $relative, ?string $originalName): ?array
    {
        if (! filled($relative)) {
            return null;
        }

        $absolute = Storage::disk('local')->path($relative);

        return [
            'relative' => $relative,
            'absolute' => is_file($absolute) ? $absolute : null,
            'original_name' => $originalName,
            'exists' => is_file($absolute),
        ];
    }
}
