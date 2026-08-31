<?php

namespace App\Services\Kategorije;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use InvalidArgumentException;

/**
 * First unused hierarchical sifra (X.Y.Z[.W]) under the selected parent.
 */
class KategorijaNextSifraService
{
    /**
     * @param  list<string>  $usedChildSifre
     */
    public function nextFromUsedSifre(string $level, array $usedChildSifre, ?string $parentSifra = null): string
    {
        $used = $this->usedIndexes($usedChildSifre, $this->childSegmentIndex($level));
        $next = $this->firstAvailableIndex($used);

        if ($level === 'grupa') {
            return $this->format('grupa', $next);
        }

        $g = $this->segment($parentSifra, 0) ?? 0;
        $v = $this->segment($parentSifra, 1) ?? 0;
        $p = $this->segment($parentSifra, 2) ?? 0;

        return match ($level) {
            'vrsta' => $this->format('vrsta', $g, $next),
            'pozicija' => $this->format('pozicija', $g, $v, $next),
            'podpozicija' => $this->format('podpozicija', $g, $v, $p, $next),
            default => throw new InvalidArgumentException('Nepoznat nivo: '.$level),
        };
    }

    public function next(string $level, ?int $grupaId = null, ?int $vrstaId = null, ?int $pozicijaId = null): string
    {
        if (! in_array($level, ['grupa', 'vrsta', 'pozicija', 'podpozicija'], true)) {
            throw new InvalidArgumentException('Nepoznat nivo: '.$level);
        }

        if ($level === 'grupa') {
            $used = GrupaRadova::query()->pluck('sifra')->filter()->values()->all();

            return $this->nextFromUsedSifre('grupa', $used);
        }

        if ($level === 'vrsta') {
            if (! $grupaId) {
                throw new InvalidArgumentException('grupa_id required');
            }
            $grupa = GrupaRadova::query()->find($grupaId);
            if (! $grupa) {
                throw new InvalidArgumentException('grupa not found');
            }
            $used = VrstaRadova::query()->where('grupa_radova_id', $grupaId)->pluck('sifra')->filter()->values()->all();

            return $this->nextFromUsedSifre('vrsta', $used, (string) $grupa->sifra);
        }

        if ($level === 'pozicija') {
            if (! $vrstaId) {
                throw new InvalidArgumentException('vrsta_id required');
            }
            $vrsta = VrstaRadova::query()->find($vrstaId);
            if (! $vrsta) {
                throw new InvalidArgumentException('vrsta not found');
            }
            $used = PozicijaRadova::query()->where('vrsta_radova_id', $vrstaId)->pluck('sifra')->filter()->values()->all();

            return $this->nextFromUsedSifre('pozicija', $used, (string) $vrsta->sifra);
        }

        if (! $pozicijaId) {
            throw new InvalidArgumentException('pozicija_id required');
        }
        $poz = PozicijaRadova::query()->find($pozicijaId);
        if (! $poz) {
            throw new InvalidArgumentException('pozicija not found');
        }
        $used = PodpozicijaRadova::query()->where('pozicija_radova_id', $pozicijaId)->pluck('sifra')->filter()->values()->all();

        return $this->nextFromUsedSifre('podpozicija', $used, (string) $poz->sifra);
    }

    /**
     * @param  list<int>  $used
     */
    public function firstAvailableIndex(array $used, int $start = 1): int
    {
        $set = [];
        foreach ($used as $i) {
            $n = (int) $i;
            if ($n >= $start) {
                $set[$n] = true;
            }
        }
        $n = $start;
        while (isset($set[$n])) {
            $n++;
        }

        return $n;
    }

    /**
     * @param  list<string>  $sifre
     * @return list<int>
     */
    private function usedIndexes(array $sifre, int $segmentIndex): array
    {
        $out = [];
        foreach ($sifre as $s) {
            $seg = $this->segment((string) $s, $segmentIndex);
            if ($seg !== null) {
                $out[] = $seg;
            }
        }

        return $out;
    }

    private function childSegmentIndex(string $level): int
    {
        return match ($level) {
            'grupa' => 0,
            'vrsta' => 1,
            'pozicija' => 2,
            'podpozicija' => 3,
            default => 0,
        };
    }

    private function segment(?string $sifra, int $index): ?int
    {
        if ($sifra === null || trim($sifra) === '') {
            return null;
        }
        $parts = preg_split('/\./', trim($sifra, '.')) ?: [];
        if (! isset($parts[$index]) || ! is_numeric($parts[$index])) {
            return null;
        }

        return (int) $parts[$index];
    }

    private function format(string $level, int $g, int $v = 0, int $p = 0, int $pp = 0): string
    {
        return match ($level) {
            'grupa' => "{$g}.0.0.",
            'vrsta' => "{$g}.{$v}.0.",
            'pozicija' => "{$g}.{$v}.{$p}.",
            'podpozicija' => "{$g}.{$v}.{$p}.{$pp}",
            default => (string) $g,
        };
    }
}
