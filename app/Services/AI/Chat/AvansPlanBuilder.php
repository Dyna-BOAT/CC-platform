<?php

namespace App\Services\AI\Chat;

use App\Models\Project;
use App\Models\UgovorPodizvodjac;
use Illuminate\Support\Collection;

/**
 * Structured MySQL data for advance-payment plan proposals (not RAG).
 */
class AvansPlanBuilder
{
    /**
     * @return array{
     *   rows: list<array<string, mixed>>,
     *   totals: array{ugovoreno: float, avans: float, bez_avansa: int, sa_avansom: int},
     *   text: string,
     *   count: int
     * }
     */
    public function build(Project $project): array
    {
        /** @var Collection<int, UgovorPodizvodjac> $ugovori */
        $ugovori = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->with([
                'partner:id,naziv,broj_dana_placanja',
                'planUgovaranja:id,project_id,opis,sifra,sifra_ugovaranja,kooperant,status',
            ])
            ->orderBy('id')
            ->get();

        $rows = [];
        $sumUgovoreno = 0.0;
        $sumAvans = 0.0;
        $saAvansom = 0;
        $bezAvansa = 0;

        foreach ($ugovori as $ug) {
            $vrednost = (float) ($ug->vrednost ?? 0);
            $imaAvans = $ug->imaAvans();
            $procenat = $ug->avansProcenat();
            $avansIznos = $ug->izracunatiAvansIznos();
            $valuta = strtoupper(trim((string) ($ug->valuta ?: 'RSD'))) ?: 'RSD';

            $partner = $ug->partner?->naziv
                ?: ($ug->planUgovaranja?->kooperant ?: '—');

            $stavka = trim(implode(' / ', array_filter([
                $ug->planUgovaranja?->sifra_ugovaranja ?: $ug->planUgovaranja?->sifra,
                $ug->planUgovaranja?->opis,
            ])));

            if ($imaAvans && $avansIznos > 0) {
                $saAvansom++;
            } else {
                $bezAvansa++;
            }

            $sumUgovoreno += $vrednost;
            $sumAvans += $avansIznos;

            $datumZakljucenja = $ug->datum_potpisivanja?->format('d.m.Y');
            $osnova = $ug->avansOsnovaDatuma();
            $paymentDays = (int) ($ug->partner?->broj_dana_placanja ?? 0);
            $predlozeniDatumAvansa = null;
            if ($imaAvans && $osnova === UgovorPodizvodjac::AVANS_OSNOVA_POTPISIVANJE && $ug->datum_potpisivanja) {
                $predlozeniDatumAvansa = $ug->datum_potpisivanja->copy()->addDays($paymentDays)->format('d.m.Y');
            }

            $rows[] = [
                'ugovor_id' => (int) $ug->id,
                'partner' => $partner,
                'stavka' => $stavka !== '' ? $stavka : '—',
                'vrednost' => $vrednost,
                'valuta' => $valuta,
                'avans' => $imaAvans,
                'avans_tip' => $ug->avansTip(),
                'avans_procenat' => $procenat,
                'avans_iznos' => $avansIznos,
                'avans_osnova_datuma' => $osnova,
                'datum_zakljucenja_ugovora' => $datumZakljucenja,
                'predlozeni_datum_avansa' => $predlozeniDatumAvansa,
                'broj_dana_placanja' => $paymentDays,
                'pocetak' => $ug->pocetak?->format('d.m.Y'),
                'kraj' => $ug->kraj?->format('d.m.Y'),
                'uslovi_placanja' => trim((string) ($ug->uslovi_placanja ?? '')),
                'napomene' => trim((string) ($ug->napomene ?? '')),
            ];
        }

        $text = $this->formatText($project, $rows, $sumUgovoreno, $sumAvans, $saAvansom, $bezAvansa);

        return [
            'rows' => $rows,
            'totals' => [
                'ugovoreno' => round($sumUgovoreno, 2),
                'avans' => round($sumAvans, 2),
                'sa_avansom' => $saAvansom,
                'bez_avansa' => $bezAvansa,
            ],
            'text' => $text,
            'count' => count($rows),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function formatText(
        Project $project,
        array $rows,
        float $sumUgovoreno,
        float $sumAvans,
        int $saAvansom,
        int $bezAvansa,
    ): string {
        if ($rows === []) {
            return "Projekat {$project->name} (ID {$project->id}): nema ugovora sa podizvođačima u bazi.";
        }

        $lines = [
            "STRUKTURIRANI PODACI IZ MYSQL — ugovori podizvođača projekta \"{$project->name}\" (ID {$project->id})",
            'Broj ugovora: '.count($rows),
            "Sa avansom: {$saAvansom}; Bez avansa / avans 0: {$bezAvansa}",
            'Zbir ugovorenih vrednosti (napomena: mešane valute nisu preračunate): '.number_format($sumUgovoreno, 2, ',', '.'),
            'Zbir izračunatih avansa: '.number_format($sumAvans, 2, ',', '.'),
            '',
            'Po ugovoru:',
        ];

        foreach ($rows as $i => $row) {
            $n = $i + 1;
            $avansLabel = $row['avans']
                ? (
                    (($row['avans_tip'] ?? 'procenat') === 'iznos')
                        ? sprintf(
                            'DA — fiksni iznos %s %s',
                            number_format((float) $row['avans_iznos'], 2, ',', '.'),
                            $row['valuta']
                        )
                        : sprintf(
                            'DA — %s%% = %s %s',
                            number_format((float) $row['avans_procenat'], 2, ',', '.'),
                            number_format((float) $row['avans_iznos'], 2, ',', '.'),
                            $row['valuta']
                        )
                )
                : 'NE';

            $lines[] = sprintf(
                "%d) Ugovor #%d | Partner: %s | Stavka: %s | Ugovoreno: %s %s | Avans: %s | Period: %s – %s",
                $n,
                $row['ugovor_id'],
                $row['partner'],
                $row['stavka'],
                number_format((float) $row['vrednost'], 2, ',', '.'),
                $row['valuta'],
                $avansLabel,
                $row['pocetak'] ?: '—',
                $row['kraj'] ?: '—'
            );

            if (! empty($row['datum_zakljucenja_ugovora'])) {
                $lines[] = '   Datum zaključenja ugovora: '.$row['datum_zakljucenja_ugovora']
                    .(
                        ($row['avans_osnova_datuma'] ?? '') === 'potpisivanje_ugovora'
                            ? ' (osnova za plan avansa)'
                            : ''
                    );
            }
            if (! empty($row['predlozeni_datum_avansa'])) {
                $lines[] = sprintf(
                    '   Predloženi datum plaćanja avansa: %s (+%d dana)',
                    $row['predlozeni_datum_avansa'],
                    (int) ($row['broj_dana_placanja'] ?? 0)
                );
            }

            if ($row['uslovi_placanja'] !== '') {
                $lines[] = '   Uslovi plaćanja: '.$row['uslovi_placanja'];
            }
            if ($row['napomene'] !== '') {
                $lines[] = '   Napomene: '.$row['napomene'];
            }
        }

        return implode("\n", $lines);
    }
}
