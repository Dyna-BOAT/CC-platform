<?php

namespace App\Services\Predmer;

use App\Models\ListaPonuda;
use App\Models\OfferComparison;
use App\Models\OfferComparisonBid;
use App\Models\OfferComparisonLine;
use App\Models\Project;
use App\Models\UgovorPodizvodjac;
use Illuminate\Support\Collection;

/**
 * Stavke predmera iz obrade analize ponuda, po kooperantu.
 * Jedna stavka može biti rad, materijal ili oba.
 */
class OfferComparisonKooperantStavke
{
    public const IZVOR = 'analiza_obrada';

    /**
     * @return array{rows: list<array<string, mixed>>, source: ?string, comparison_title: ?string, reason: ?string}
     */
    public function rowsForUgovor(Project $project, UgovorPodizvodjac $ugovor): array
    {
        $plan = $ugovor->relationLoaded('planUgovaranja')
            ? $ugovor->planUgovaranja
            : $ugovor->planUgovaranja()->first();

        $partnerId = (int) ($ugovor->poslovni_partner_id ?: $plan?->poslovni_partner_id ?: 0);
        $name = trim((string) ($plan?->kooperant ?? ''));

        $comparison = $this->comparisonForProject($project);
        if (! $comparison) {
            return [
                'rows' => [],
                'source' => null,
                'comparison_title' => null,
                'reason' => $this->hasOpenComparison($project)
                    ? 'Obrada analize još nije gotova. Izlazna ponuda nije objavljena.'
                    : 'Nema sačuvane obrade analize ponuda za ovaj projekat.',
            ];
        }

        $comparison->load(['bids.partner', 'bids.listaPonuda', 'lines']);
        $rows = $this->rowsForPartner($comparison->lines, $comparison->bids, $partnerId, $name);

        return [
            'rows' => $rows,
            'source' => 'offer_comparison:'.$comparison->id,
            'comparison_title' => $comparison->title ?: ('Obrada #'.$comparison->id),
            'reason' => $rows === []
                ? 'U obradi analize nema izabranih stavki za ovog kooperanta.'
                : null,
        ];
    }

    public function comparisonForProject(Project $project): ?OfferComparison
    {
        $query = OfferComparison::query()
            ->where('status', 'ready')
            ->where(function ($q) use ($project) {
                $q->where('project_id', $project->id);
                if ($project->tender_id) {
                    $q->orWhere('tender_id', $project->tender_id);
                }
            })
            ->orderByDesc('id');

        $candidates = $query->get();
        if ($candidates->isEmpty()) {
            return null;
        }

        return $candidates->first(fn (OfferComparison $c) => $c->izlaznaPublished());
    }

    private function hasOpenComparison(Project $project): bool
    {
        return OfferComparison::query()
            ->where('status', 'ready')
            ->where(function ($q) use ($project) {
                $q->where('project_id', $project->id);
                if ($project->tender_id) {
                    $q->orWhere('tender_id', $project->tender_id);
                }
            })
            ->exists();
    }

    /**
     * @param  Collection<int, OfferComparisonLine>  $lines
     * @param  Collection<int, OfferComparisonBid>  $bids
     * @return list<array{sifra: ?string, opis: ?string, jedinica: ?string, kolicina: float, napomena: string, tip: string}>
     */
    public function rowsForPartner(Collection $lines, Collection $bids, int $partnerId, string $name): array
    {
        $bidsById = $bids->keyBy(fn (OfferComparisonBid $bid) => (int) $bid->id);
        $rows = [];

        foreach ($lines as $line) {
            if ($line->predmer_kolicina === null) {
                continue;
            }

            $coverage = $line->priceCoverage($bids);
            $tip = $this->tipForPartner($coverage, $bidsById, $partnerId, $name);
            if ($tip === null) {
                continue;
            }

            $sifra = trim((string) ($line->sifra ?: $line->redni_broj ?: ''));
            $opis = trim((string) ($line->opis ?? ''));
            $rows[] = [
                'sifra' => $sifra !== '' ? mb_substr($sifra, 0, 100) : null,
                'opis' => $opis !== '' ? mb_substr($opis, 0, 1000) : null,
                'jedinica' => trim((string) ($line->jm ?? '')) !== '' ? mb_substr(trim((string) $line->jm), 0, 50) : null,
                'kolicina' => (float) $line->predmer_kolicina,
                'tip' => $tip,
                'napomena' => 'Obrada analize · '.$this->tipLabel($tip),
            ];
        }

        return $rows;
    }

    /**
     * @param  array{combined: ?int, rad: ?int, materijal: ?int}  $coverage
     * @param  Collection<int|string, OfferComparisonBid>  $bidsById
     */
    private function tipForPartner(array $coverage, Collection $bidsById, int $partnerId, string $name): ?string
    {
        $combined = $this->matchingBid($bidsById->get((int) ($coverage['combined'] ?? 0)), $partnerId, $name);
        if ($combined) {
            $tip = $combined->tipAngazovanja();
            if ($tip === ListaPonuda::TIP_RAD) {
                return 'rad';
            }
            if ($tip === ListaPonuda::TIP_MATERIJAL) {
                return 'materijal';
            }

            return 'radimaterijal';
        }

        $rad = $this->matchingBid($bidsById->get((int) ($coverage['rad'] ?? 0)), $partnerId, $name);
        $mat = $this->matchingBid($bidsById->get((int) ($coverage['materijal'] ?? 0)), $partnerId, $name);
        if ($rad && $mat) {
            return 'radimaterijal';
        }
        if ($rad) {
            return 'rad';
        }
        if ($mat) {
            return 'materijal';
        }

        return null;
    }

    private function matchingBid(?OfferComparisonBid $bid, int $partnerId, string $name): ?OfferComparisonBid
    {
        if (! $bid) {
            return null;
        }
        if ($partnerId > 0 && (int) $bid->getAttribute('poslovni_partner_id') === $partnerId) {
            return $bid;
        }
        if ($partnerId > 0 && $bid->relationLoaded('listaPonuda')
            && (int) ($bid->listaPonuda?->poslovni_partner_id ?? 0) === $partnerId) {
            return $bid;
        }

        $name = mb_strtolower(trim($name));
        if ($name === '') {
            return null;
        }

        $partnerName = $bid->relationLoaded('partner')
            ? (string) ($bid->partner?->naziv ?? '')
            : '';
        $listaName = $bid->relationLoaded('listaPonuda')
            ? (string) ($bid->listaPonuda?->naziv_ponudjaca ?? '')
            : '';
        $candidates = array_filter([
            mb_strtolower(trim($partnerName)),
            mb_strtolower(trim((string) $bid->getAttribute('label'))),
            mb_strtolower(trim($listaName)),
        ]);
        foreach ($candidates as $candidate) {
            if ($candidate === $name) {
                return $bid;
            }
        }

        return null;
    }

    private function tipLabel(string $tip): string
    {
        return match ($tip) {
            'rad' => 'rad',
            'materijal' => 'materijal',
            default => 'rad i materijal',
        };
    }
}
