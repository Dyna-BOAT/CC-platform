<?php

namespace App\Support;

use App\Models\Tender;
use App\Models\TenderPonuda;
use App\Models\User;
use App\Services\OfferComparison\OfferComparisonStyledIzlaznaExporter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Koordinator projekta bira dokumenta tenderske dokumentacije za izvođenje. Folder finalne ponude ostaje fiksan. */
class TenderIzvodjenjeDocs
{
    public static function canDefine(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole([
            'admin',
            'superadmin',
            'Koordinator projekta',
        ]);
    }

    public static function approvedPonuda(Tender $tender): ?TenderPonuda
    {
        if (! Schema::hasTable('tender_ponudas')) {
            return null;
        }

        return TenderPonuda::query()
            ->where('tender_id', $tender->id)
            ->where('prihvacena', 'da')
            ->orderByDesc('verzija_br')
            ->first();
    }

    public static function finalOfferPrefix(Tender $tender): ?string
    {
        $approved = self::approvedPonuda($tender);
        if (! $approved) {
            return null;
        }

        return 'Tenderi/'.$tender->name.'/Tenderske Ponude/Ponuda_'.$approved->verzija_br;
    }

    /**
     * Lokalni ZIP odobrene izlazne ponude. Original ostaje sa cenama; pregled bez cena ide preko kopije.
     *
     * @return array{verzija: ?int, files: list<string>, available: bool, name: string, relative: ?string}
     */
    public static function approvedZipPackage(Tender $tender): array
    {
        $empty = ['verzija' => null, 'files' => [], 'available' => false, 'name' => '', 'relative' => null];
        $ponuda = self::approvedPonuda($tender);
        if (! $ponuda) {
            return $empty;
        }

        $name = 'Ponuda_'.$ponuda->verzija_br.'.zip';
        $relative = null;
        $files = [];
        if ($ponuda->izlazna_draft_id && Schema::hasTable('offer_comparison_izlazna_drafts')) {
            $draft = $ponuda->relationLoaded('izlaznaDraft')
                ? $ponuda->izlaznaDraft
                : $ponuda->izlaznaDraft()->first();
            $snapshot = is_array($draft?->snapshot_json) ? $draft->snapshot_json : [];
            $path = $snapshot['izlazna_zip_path'] ?? null;
            if (is_string($path) && $path !== '') {
                $relative = $path;
            }
            if (is_string($snapshot['izlazna_zip_name'] ?? null) && $snapshot['izlazna_zip_name'] !== '') {
                $name = $snapshot['izlazna_zip_name'];
            }
            if (is_array($snapshot['izlazna_zip_files'] ?? null)) {
                $files = array_values(array_filter($snapshot['izlazna_zip_files'], 'is_string'));
            }
        }

        $available = is_string($relative) && $relative !== '' && Storage::disk('local')->exists($relative);
        if ($available && $files === []) {
            $files = app(OfferComparisonStyledIzlaznaExporter::class)->entryNames(
                Storage::disk('local')->path($relative)
            );
        }

        return [
            'verzija' => (int) $ponuda->verzija_br,
            'files' => $files,
            'available' => $available,
            'name' => $name,
            'relative' => $available ? $relative : null,
        ];
    }

    public static function isInsideFinalOffer(string $path, ?string $prefix): bool
    {
        if ($prefix === null || $prefix === '') {
            return false;
        }

        $path = trim($path, '/');
        $prefix = trim($prefix, '/');

        return $path === $prefix || str_starts_with($path, $prefix.'/');
    }
}
