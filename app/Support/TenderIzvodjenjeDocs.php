<?php

namespace App\Support;

use App\Models\Tender;
use App\Models\TenderPonuda;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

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

    public static function finalOfferPrefix(Tender $tender): ?string
    {
        if (! Schema::hasTable('tender_ponudas')) {
            return null;
        }

        $approved = TenderPonuda::query()
            ->where('tender_id', $tender->id)
            ->where('prihvacena', 'da')
            ->orderByDesc('verzija_br')
            ->first();

        if (! $approved) {
            return null;
        }

        return 'Tenderi/'.$tender->name.'/Tenderske Ponude/Ponuda_'.$approved->verzija_br;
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
