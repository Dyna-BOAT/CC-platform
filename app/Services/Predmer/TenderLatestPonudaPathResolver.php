<?php

namespace App\Services\Predmer;

use App\Http\Adapter\TenderStorage;
use App\Models\Tender;
use App\Models\TenderPonuda;

class TenderLatestPonudaPathResolver
{
    public function __construct(private readonly TenderStorage $storage) {}

    /** @return array{folder_path: string, verzija_br: int, ponuda_id: int|null} */
    public function resolve(Tender $tender): array
    {
        $verzija = (int) (TenderPonuda::where('tender_id', $tender->id)->max('verzija_br') ?: 0);
        if ($verzija <= 0) {
            $base = 'Tenderi/' . $tender->name . '/Tenderske Ponude';
            foreach ($this->storage->listContents($base, false) as $item) {
                if (method_exists($item, 'type') && $item->type() === 'dir' && preg_match('/^Ponuda_(\d+)$/i', basename($item->path()), $m)) {
                    $verzija = max($verzija, (int) $m[1]);
                }
            }
        }
        if ($verzija <= 0) {
            throw new \RuntimeException('Nema foldera Ponuda_N za tender.');
        }
        $ponuda = TenderPonuda::where('tender_id', $tender->id)->where('verzija_br', $verzija)->first();
        return [
            'folder_path' => 'Tenderi/' . $tender->name . '/Tenderske Ponude/Ponuda_' . $verzija,
            'verzija_br' => $verzija,
            'ponuda_id' => $ponuda?->id,
        ];
    }
}
