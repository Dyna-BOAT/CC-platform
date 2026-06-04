<?php

namespace App\Services\Finance;

use App\Models\AnexUgovorPodizvodjac;
use App\Models\Project;
use App\Models\SituacijaUlazna;
use App\Models\UgovorPodizvodjac;
use App\Support\UlaznaFakturaUgovorRef;
use Illuminate\Support\Facades\Schema;

class UlaznaFakturaUgovorOpcijeBuilder
{
    /**
     * @return array{
     *   by_partner: array<string, array<int, array<string, mixed>>>,
     *   situacije_by_ref: array<string, array<int, array<string, mixed>>>
     * }
     */
    public function build(Project $project): array
    {
        $ugovori = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->with([
                'partner:id,naziv',
                'aneksi' => fn ($q) => $q->orderBy('id'),
                'planUgovaranja:id,grupa_radova_id,pozicija_radova_id',
                'planUgovaranja.grupaRadova:id,naziv',
                'planUgovaranja.pozicijaRadova:id,naziv',
            ])
            ->orderBy('poslovni_partner_id')
            ->orderBy('pocetak')
            ->orderBy('id')
            ->get();

        $byPartner = [];
        foreach ($ugovori as $ugovor) {
            $partnerId = (int) ($ugovor->poslovni_partner_id ?? 0);
            if ($partnerId <= 0) {
                continue;
            }

            $grupa = $ugovor->planUgovaranja?->grupaRadova?->naziv ?? '';
            $pozicija = $ugovor->planUgovaranja?->pozicijaRadova?->naziv ?? '';
            $stavka = trim($grupa . ($pozicija !== '' ? ' — ' . $pozicija : ''));

            $byPartner[$partnerId] ??= [];
            $byPartner[$partnerId][] = [
                'ref' => UlaznaFakturaUgovorRef::forUgovor($ugovor->id),
                'kind' => 'ugovor',
                'ugovor_id' => $ugovor->id,
                'anex_id' => null,
                'label' => $this->ugovorLabel($ugovor, $stavka),
                'stavka' => $stavka,
            ];

            foreach ($ugovor->aneksi ?? [] as $anex) {
                $byPartner[$partnerId][] = [
                    'ref' => UlaznaFakturaUgovorRef::forAnex($anex->id),
                    'kind' => 'anex',
                    'ugovor_id' => $ugovor->id,
                    'anex_id' => $anex->id,
                    'label' => '↳ Aneks #' . $anex->id . ' — ' . ($anex->original_name ?: 'dokument'),
                    'stavka' => $stavka,
                    'parent_ugovor_id' => $ugovor->id,
                ];
            }
        }

        $situacije = SituacijaUlazna::query()
            ->where('project_id', $project->id)
            ->orderByRaw('COALESCE(datum_izdavanja, datum, created_at) ASC')
            ->orderBy('id')
            ->get();

        $situacijeByRef = [];
        foreach ($situacije as $s) {
            $ref = $this->refForSituacija($s);
            if ($ref === null) {
                continue;
            }
            $situacijeByRef[$ref] ??= [];
            $situacijeByRef[$ref][] = $this->situacijaPayload($s);
        }

        return [
            'by_partner' => $byPartner,
            'situacije_by_ref' => $situacijeByRef,
        ];
    }

    private function ugovorLabel(UgovorPodizvodjac $ugovor, string $stavka): string
    {
        $v = number_format((float) ($ugovor->vrednost ?? 0), 2, ',', '.');
        $valuta = $ugovor->valuta ?? '—';
        $period = '';
        if ($ugovor->pocetak || $ugovor->kraj) {
            $period = ' (' . ($ugovor->pocetak?->format('d.m.Y') ?? '—') . '–' . ($ugovor->kraj?->format('d.m.Y') ?? '—') . ')';
        }
        $stavkaPart = $stavka !== '' ? ' · ' . $stavka : '';

        return 'Ugovor #' . $ugovor->id . ' — ' . $v . ' ' . $valuta . $period . $stavkaPart;
    }

    private function refForSituacija(SituacijaUlazna $s): ?string
    {
        if (Schema::hasColumn('situacija_ulazna', 'anex_ugovor_podizvodjac_id')
            && !empty($s->anex_ugovor_podizvodjac_id)) {
            return UlaznaFakturaUgovorRef::forAnex((int) $s->anex_ugovor_podizvodjac_id);
        }
        if (!empty($s->ugovor_podizvodjac_id)) {
            return UlaznaFakturaUgovorRef::forUgovor((int) $s->ugovor_podizvodjac_id);
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function situacijaPayload(SituacijaUlazna $s): array
    {
        $datum = $s->datum_izdavanja ?? $s->datum;
        $tipLabels = ['avans' => 'Avans', 'privremena' => 'Privremena', 'konacna' => 'Konačna'];
        $tipKey = strtolower(trim((string) ($s->tip ?? '')));

        return [
            'id' => $s->id,
            'tip' => $s->tip,
            'tip_label' => $tipLabels[$tipKey] ?? ($s->tip ?: '—'),
            'naziv' => $s->naziv,
            'bar' => $s->bar,
            'datum' => $datum?->format('d.m.Y'),
            'vrednost' => (float) ($s->vrednost ?? 0),
            'valuta' => $s->valuta ?: 'RSD',
            'procenat' => $s->procenat_izvedenih_radova,
        ];
    }
}
