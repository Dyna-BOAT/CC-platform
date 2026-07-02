<?php

namespace App\Services\Predmer;

use App\Http\Adapter\TenderStorage;
use App\Models\Tender;
use App\Models\TenderPonuda;

class TenderLatestPonudaPathResolver
{
    public function __construct(private readonly TenderStorage $storage) {}

    /**
     * Primarni folder (nazad kompatibilno) — prioritet: prihvaćena ponuda, zatim poslednja.
     *
     * @return array{
     *     folder_path: string,
     *     verzija_br: int,
     *     ponuda_id: int|null,
     *     source_label: string,
     *     prihvacena: bool
     * }
     */
    public function resolve(Tender $tender): array
    {
        $sources = $this->resolveSources($tender);
        $primary = $sources['primary'];

        return [
            'folder_path' => $primary['path'],
            'verzija_br' => (int) ($primary['verzija_br'] ?? 0),
            'ponuda_id' => $primary['ponuda_id'] ?? null,
            'source_label' => $primary['label'],
            'prihvacena' => (bool) ($primary['prihvacena'] ?? false),
        ];
    }

    /**
     * Svi izvori predmera: tenderska dokumentacija (ulazna) + prihvaćena ponuda.
     *
     * @return array{
     *     scan_paths: list<array{
     *         path: string,
     *         label: string,
     *         verzija_br?: int,
     *         ponuda_id?: int,
     *         prihvacena?: bool,
     *         exclude_dirs?: list<string>
     *     }>,
     *     primary: array<string, mixed>,
     *     prihvacena_ponuda: TenderPonuda|null
     * }
     */
    public function resolveSources(Tender $tender): array
    {
        $base = 'Tenderi/'.$tender->name;
        $approved = TenderPonuda::query()
            ->where('tender_id', $tender->id)
            ->where('prihvacena', 'da')
            ->orderByDesc('verzija_br')
            ->first();

        $scanPaths = [
            [
                'path' => $base,
                'label' => 'tenderska_dokumentacija',
                'exclude_dirs' => ['Tenderske Ponude', 'ZapisniciSastanaka'],
            ],
        ];

        if ($approved) {
            $scanPaths[] = [
                'path' => $base.'/Tenderske Ponude/Ponuda_'.$approved->verzija_br,
                'label' => 'prihvacena_ponuda',
                'verzija_br' => (int) $approved->verzija_br,
                'ponuda_id' => (int) $approved->id,
                'prihvacena' => true,
            ];
            $primary = $scanPaths[1];
        } else {
            $latestVerzija = $this->resolveLatestVerzijaBr($tender);
            if ($latestVerzija > 0) {
                $ponuda = TenderPonuda::query()
                    ->where('tender_id', $tender->id)
                    ->where('verzija_br', $latestVerzija)
                    ->first();
                $scanPaths[] = [
                    'path' => $base.'/Tenderske Ponude/Ponuda_'.$latestVerzija,
                    'label' => 'poslednja_ponuda',
                    'verzija_br' => $latestVerzija,
                    'ponuda_id' => $ponuda?->id,
                    'prihvacena' => false,
                ];
                $primary = $scanPaths[1];
            } else {
                $primary = $scanPaths[0];
            }
        }

        return [
            'scan_paths' => $scanPaths,
            'primary' => $primary,
            'prihvacena_ponuda' => $approved,
        ];
    }

    private function resolveLatestVerzijaBr(Tender $tender): int
    {
        $verzija = (int) (TenderPonuda::query()
            ->where('tender_id', $tender->id)
            ->max('verzija_br') ?: 0);

        if ($verzija > 0) {
            return $verzija;
        }

        $base = 'Tenderi/'.$tender->name.'/Tenderske Ponude';
        try {
            foreach ($this->storage->listContents($base, false) as $item) {
                if (method_exists($item, 'type') && $item->type() === 'dir' && preg_match('/^Ponuda_(\d+)$/i', basename($item->path()), $m)) {
                    $verzija = max($verzija, (int) $m[1]);
                }
            }
        } catch (\Throwable) {
            // folder možda ne postoji
        }

        return $verzija;
    }
}
