<?php

namespace App\Services\Finance;

use App\Models\AnexUgovorPodizvodjac;
use App\Models\Project;
use App\Models\SituacijaUlazna;
use App\Models\UgovorPodizvodjac;
use App\Support\UlaznaFakturaUgovorRef;
use App\Support\SrAmountFormat;
use Illuminate\Support\Facades\Schema;

class UlaznaFakturaUgovorOpcijeBuilder
{
    public const GARANTNI_ZADRZAVANJE_PROCENAT = UgovorPodizvodjac::ZADRZAVANJE_PROCENAT;

    /**
     * @return array{
     *   by_partner: array<string, array<int, array<string, mixed>>>,
     *   situacije_by_ref: array<string, array<int, array<string, mixed>>>,
     *   terms_by_ref: array<string, array<string, mixed>>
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
        $termsByRef = [];
        foreach ($ugovori as $ugovor) {
            $partnerId = (int) ($ugovor->poslovni_partner_id ?? 0);
            if ($partnerId <= 0) {
                continue;
            }

            $grupa = $ugovor->planUgovaranja?->grupaRadova?->naziv ?? '';
            $pozicija = $ugovor->planUgovaranja?->pozicijaRadova?->naziv ?? '';
            $stavka = trim($grupa . ($pozicija !== '' ? ' — ' . $pozicija : ''));

            $ugovorRef = UlaznaFakturaUgovorRef::forUgovor($ugovor->id);
            $byPartner[$partnerId] ??= [];
            $byPartner[$partnerId][] = [
                'ref' => $ugovorRef,
                'kind' => 'ugovor',
                'ugovor_id' => $ugovor->id,
                'anex_id' => null,
                'label' => $this->ugovorLabel($ugovor, $stavka),
                'stavka' => $stavka,
            ];
            $termsByRef[$ugovorRef] = $this->buildUgovorTerms($ugovor);

            foreach ($ugovor->aneksi ?? [] as $anex) {
                $anexRef = UlaznaFakturaUgovorRef::forAnex($anex->id);
                $byPartner[$partnerId][] = [
                    'ref' => $anexRef,
                    'kind' => 'anex',
                    'ugovor_id' => $ugovor->id,
                    'anex_id' => $anex->id,
                    'label' => '↳ Aneks #' . $anex->id . ' — ' . ($anex->original_name ?: 'dokument'),
                    'stavka' => $stavka,
                    'parent_ugovor_id' => $ugovor->id,
                ];
                $termsByRef[$anexRef] = array_merge($this->buildUgovorTerms($ugovor), [
                    'anex_id' => $anex->id,
                    'anex_naziv' => $anex->original_name ?: 'dokument',
                    'napomena' => 'Uslovi avansa i zadržavanja važe iz osnovnog ugovora #' . $ugovor->id . '.',
                ]);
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

        foreach ($termsByRef as $ref => &$terms) {
            $sits = $situacijeByRef[$ref] ?? [];
            $avansEvidentirano = 0.0;
            foreach ($sits as $sit) {
                if (strtolower(trim((string) ($sit['tip'] ?? ''))) === 'avans') {
                    $avansEvidentirano += (float) ($sit['vrednost'] ?? 0);
                }
            }
            $terms['avans_evidentirano'] = round($avansEvidentirano, 2);
            if ($terms['avans_predvidjen']) {
                $terms['avans_status'] = $avansEvidentirano > 0 ? 'evidentirano' : 'nije_evidentirano';
            } else {
                $terms['avans_status'] = 'nije_u_ugovoru';
            }
        }
        unset($terms);

        foreach ($ugovori as $ugovor) {
            $ugRef = UlaznaFakturaUgovorRef::forUgovor($ugovor->id);
            if (isset($termsByRef[$ugRef])) {
                $ugSituacije = collect($situacijeByRef[$ugRef] ?? []);
                $termsByRef[$ugRef]['lista_stavki'] = UlaznaFakturaStavkeLista::build($ugovor, $ugSituacije);
                $termsByRef[$ugRef]['saldo'] = UlaznaFakturaUgovorSaldo::izracunaj($ugovor, $ugSituacije);
            }
            foreach ($ugovor->aneksi ?? [] as $anex) {
                $aRef = UlaznaFakturaUgovorRef::forAnex($anex->id);
                if (isset($termsByRef[$aRef])) {
                    $anexSituacije = collect($situacijeByRef[$aRef] ?? []);
                    $termsByRef[$aRef]['lista_stavki'] = UlaznaFakturaStavkeLista::build($ugovor, $anexSituacije);
                    $termsByRef[$aRef]['saldo'] = UlaznaFakturaUgovorSaldo::izracunaj($ugovor, $anexSituacije);
                }
            }
        }

        return [
            'by_partner' => $byPartner,
            'situacije_by_ref' => $situacijeByRef,
            'terms_by_ref' => $termsByRef,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildUgovorTerms(UgovorPodizvodjac $ugovor): array
    {
        $avansProcenat = $ugovor->avansProcenat();
        $avansPredvidjen = (bool) $ugovor->avans && $avansProcenat > 0;
        $dobroIzvrsenje = (bool) $ugovor->dobro_izvrsenje_posla;
        $zadrzProcenat = $dobroIzvrsenje ? self::GARANTNI_ZADRZAVANJE_PROCENAT : 0.0;
        $zadrzIznos = $ugovor->izracunatiZadrzavanjeIznos();

        return [
            'ugovor_id' => $ugovor->id,
            'vrednost_ugovora' => (float) ($ugovor->vrednost ?? 0),
            'valuta' => $ugovor->valuta ?: 'RSD',
            'avans_predvidjen' => $avansPredvidjen,
            'avans_procenat' => $avansProcenat,
            'avans_iznos_ugovor' => $ugovor->izracunatiAvansIznos(),
            'avans_evidentirano' => 0.0,
            'avans_status' => $avansPredvidjen ? 'nije_evidentirano' : 'nije_u_ugovoru',
            'dobro_izvrsenje_posla' => $dobroIzvrsenje,
            'zadrzavanje_procenat' => $zadrzProcenat,
            'zadrzavanje_iznos' => $zadrzIznos,
            'zadrzavanje_opis' => $dobroIzvrsenje
                ? 'Zadržava se ' . number_format($zadrzProcenat, 0, ',', '.') . '% od ugovorene vrednosti'
                . ($zadrzIznos > 0 ? ' (' . SrAmountFormat::format($zadrzIznos) . ' ' . ($ugovor->valuta ?: 'RSD') . ')' : '')
                . ' na ime garancije za dobro izvršenje posla (isplata posle primopredaje).'
                : 'U ugovoru nije označena garancija za dobro izvršenje posla — zadržavanje se ne primenjuje.',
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
            'vrednost_fmt' => SrAmountFormat::format((float) ($s->vrednost ?? 0)),
            'valuta' => $s->valuta ?: 'RSD',
            'procenat' => $s->procenat_izvedenih_radova,
        ];
    }
}
