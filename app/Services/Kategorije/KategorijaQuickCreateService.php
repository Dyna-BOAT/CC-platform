<?php

namespace App\Services\Kategorije;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;

class KategorijaQuickCreateService
{
    /**
     * @param  array{nivo:string,naziv:string,sifra?:string|null,grupa_radova_id?:int|null,vrsta_radova_id?:int|null,pozicija_radova_id?:int|null,jedinica_mere?:string|null}  $data
     * @return array{type:string,naziv:string,sifra:?string,label:string,grupa_radova_id:?int,vrsta_radova_id:?int,pozicija_radova_id:?int,podpozicija_radova_id:?int}
     */
    public function create(array $data): array
    {
        $nivo = (string) ($data['nivo'] ?? '');
        $naziv = trim((string) ($data['naziv'] ?? ''));
        $sifra = trim((string) ($data['sifra'] ?? ''));
        if ($sifra !== '') {
            $sifra = rtrim($sifra, '.');
        }

        if ($naziv === '') {
            throw new \InvalidArgumentException('Unesite naziv kategorije.');
        }

        $grupaId = isset($data['grupa_radova_id']) ? (int) $data['grupa_radova_id'] : 0;
        $vrstaId = isset($data['vrsta_radova_id']) ? (int) $data['vrsta_radova_id'] : 0;
        $pozId = isset($data['pozicija_radova_id']) ? (int) $data['pozicija_radova_id'] : 0;
        $podId = 0;

        if ($nivo === 'grupa') {
            if ($sifra === '') {
                throw new \InvalidArgumentException('Za novu grupu je potrebna šifra.');
            }
            if (GrupaRadova::where('sifra', $sifra)->exists()) {
                throw new \InvalidArgumentException('Šifra grupe već postoji: '.$sifra);
            }
            $g = GrupaRadova::create(['sifra' => $sifra, 'naziv' => $naziv]);
            $grupaId = (int) $g->id;
        } elseif ($nivo === 'vrsta') {
            if ($grupaId <= 0) {
                throw new \InvalidArgumentException('Izaberite grupu radova pre dodavanja vrste.');
            }
            if ($sifra === '') {
                $sifra = $this->nextChildSifra(VrstaRadova::class, 'grupa_radova_id', $grupaId);
            }
            $v = VrstaRadova::create([
                'grupa_radova_id' => $grupaId,
                'naziv' => $naziv,
                'sifra' => $sifra,
            ]);
            $vrstaId = (int) $v->id;
        } elseif ($nivo === 'pozicija') {
            if ($vrstaId <= 0) {
                if ($grupaId <= 0) {
                    throw new \InvalidArgumentException('Izaberite grupu (i po mogućstvu vrstu) pre dodavanja pozicije.');
                }
                $v = VrstaRadova::create([
                    'grupa_radova_id' => $grupaId,
                    'naziv' => mb_substr($naziv, 0, 80),
                    'sifra' => $sifra !== '' ? $sifra : $this->nextChildSifra(VrstaRadova::class, 'grupa_radova_id', $grupaId),
                ]);
                $vrstaId = (int) $v->id;
            }
            $p = PozicijaRadova::create([
                'vrsta_radova_id' => $vrstaId,
                'naziv' => $naziv,
                'sifra' => $sifra !== '' ? mb_substr($sifra, 0, 10) : $this->nextChildSifra(PozicijaRadova::class, 'vrsta_radova_id', $vrstaId, 10),
                'jedinica_mere' => $data['jedinica_mere'] ?? null,
            ]);
            $sifra = (string) $p->sifra;
            $pozId = (int) $p->id;
            $vrsta = VrstaRadova::query()->find($vrstaId, ['grupa_radova_id']);
            if ($vrsta) {
                $grupaId = (int) $vrsta->grupa_radova_id;
            }
        } elseif ($nivo === 'podpozicija') {
            if ($pozId <= 0) {
                throw new \InvalidArgumentException('Izaberite poziciju pre dodavanja podpozicije.');
            }
            $pp = PodpozicijaRadova::create([
                'pozicija_radova_id' => $pozId,
                'naziv' => $naziv,
                'sifra' => $sifra !== '' ? mb_substr($sifra, 0, 10) : $this->nextChildSifra(PodpozicijaRadova::class, 'pozicija_radova_id', $pozId, 10),
            ]);
            $sifra = (string) $pp->sifra;
            $podId = (int) $pp->id;
            $poz = PozicijaRadova::query()->with('vrsta:id,grupa_radova_id')->find($pozId);
            $vrstaId = (int) ($poz?->vrsta_radova_id ?? 0);
            $grupaId = (int) ($poz?->vrsta?->grupa_radova_id ?? 0);
        } else {
            throw new \InvalidArgumentException('Nepoznat nivo kategorije.');
        }

        return [
            'type' => $nivo,
            'naziv' => $naziv,
            'sifra' => $sifra !== '' ? $sifra : null,
            'label' => $this->formatLabel($sifra, $naziv),
            'grupa_radova_id' => $grupaId > 0 ? $grupaId : null,
            'vrsta_radova_id' => $vrstaId > 0 ? $vrstaId : null,
            'pozicija_radova_id' => $pozId > 0 ? $pozId : null,
            'podpozicija_radova_id' => $podId > 0 ? $podId : null,
        ];
    }

    private function formatLabel(?string $sifra, ?string $naziv): string
    {
        $sifra = trim((string) $sifra);
        $naziv = trim((string) $naziv);

        return ($sifra !== '' ? $sifra.' - ' : '').$naziv;
    }

    private function nextChildSifra(string $model, string $parentCol, int $parentId, int $maxLen = 64): string
    {
        $count = $model::query()->where($parentCol, $parentId)->count() + 1;

        return mb_substr((string) $count, 0, $maxLen);
    }
}
