<?php

namespace App\Services\PlanNabavka;

use App\Models\DinamikaIzvodjenja;
use App\Models\PlanNabavka;
use App\Models\Project;
use App\Support\PredmerPositionKey;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class PlanNabavkaFromDinamikaPredmerGenerator
{
    public const DEFAULT_LEAD_ISPORUKA_DAYS = 14;
    public const DEFAULT_LEAD_UGOVARANJE_DAYS = 21;

    public function __construct(
        private readonly TenderPredmerExcelLoader $predmerLoader,
    ) {}

    /**
     * @return array{verzija_br: int, created: int, skipped: int, unmatched_predmer: int, meta: array}
     */
    public function generate(
        Project $project,
        ?int $dinamikaVerzija = null,
        int $leadIsporukaDays = self::DEFAULT_LEAD_ISPORUKA_DAYS,
        int $leadUgovaranjeDays = self::DEFAULT_LEAD_UGOVARANJE_DAYS,
    ): array {
        $projectId = (int) $project->id;
        $tenderId = $project->tender_id;
        if (!$tenderId) {
            throw new \RuntimeException('Projekat nema tender — predmer se učitava sa Drive ponude.');
        }

        $dinamikaVerzija = $dinamikaVerzija ?? $this->resolveDinamikaVerzija($projectId);
        if ($dinamikaVerzija === null) {
            throw new \RuntimeException('Nema verzije dinamike za ovaj projekat.');
        }

        $dinamikaIndex = $this->buildDinamikaIndex($projectId, $dinamikaVerzija);
        if ($dinamikaIndex === []) {
            throw new \RuntimeException("Dinamika verzija {$dinamikaVerzija} nema stavki sa datumima ili šifrom za uparivanje.");
        }

        $predmerPayload = $this->predmerLoader->loadFromLatestPonuda($project);
        $predmerRows = array_filter(
            $predmerPayload['rows'],
            fn (array $r) => ($r['row_type'] ?? 'stavka') === 'stavka'
                && (($r['kolicina_final'] ?? $r['kolicina'] ?? null) !== null || trim((string) ($r['opis_aktivnosti'] ?? '')) !== '')
        );

        $latest = (int) (PlanNabavka::where('project_id', $projectId)->max('verzija_br') ?? 0);
        $newVersion = $latest + 1;
        $prevVer = $latest;

        $created = 0;
        $skipped = 0;
        $unmatched = 0;
        $now = now();

        DB::transaction(function () use (
            $predmerRows,
            $dinamikaIndex,
            $leadIsporukaDays,
            $leadUgovaranjeDays,
            $projectId,
            $tenderId,
            $newVersion,
            $prevVer,
            $dinamikaVerzija,
            $predmerPayload,
            $now,
            &$created,
            &$skipped,
            &$unmatched,
        ) {
            foreach ($predmerRows as $predmer) {
                $din = $this->matchDinamika($predmer, $dinamikaIndex);
                if ($din === null) {
                    $unmatched++;
                    continue;
                }

                $pocetakIr = $din->pocetak_ir ? Carbon::parse($din->pocetak_ir) : null;
                if (!$pocetakIr) {
                    $skipped++;
                    continue;
                }

                $datumIsporuke = $pocetakIr->copy()->subDays(max(0, $leadIsporukaDays));
                $datumUgovaranja = $pocetakIr->copy()->subDays(max(0, $leadUgovaranjeDays));

                $rbInt = $predmer['pozicija_predmera']
                    ?? PredmerPositionKey::pozicijaPredmeraInt($predmer['redni_broj_pozicije'] ?? null);
                $opis = trim((string) ($predmer['opis_aktivnosti'] ?? ''));
                $kolicina = $predmer['kolicina_final'] ?? $predmer['kolicina'] ?? 0;
                $grupa = $predmer['grupa_radova']
                    ?? ($din->grupaRadova?->naziv ?? $din->grupaRadova?->sifra ?? null);
                $pozicijaLabel = $opis !== '' ? $opis : ($predmer['sifra'] ?? (string) $rbInt);

                $data = [
                    'project_id' => $projectId,
                    'tender_id' => $tenderId,
                    'verzija_br' => $newVersion,
                    'status_verzije' => 'draft',
                    'tip_verzije' => 'generated',
                    'import_file_name' => sprintf(
                        'Generisano: dinamika v%s + predmer %s',
                        $dinamikaVerzija,
                        $predmerPayload['meta']['folder_path'] ?? 'Drive'
                    ),
                    'import_date' => $now,
                    'grupa_radova' => $grupa,
                    'pozicija_predmera' => $rbInt,
                    'pozicija' => (string) $pozicijaLabel,
                    'naziv_materijala' => $opis !== '' ? $opis : null,
                    'opis_materijala' => $this->buildNapomena($predmer, $din),
                    'napomena' => null,
                    'jedinica_mere' => $predmer['jedinica_mere'] ?? null,
                    'proverene_kolicine' => $kolicina,
                    'kolicina' => $kolicina,
                    'datum_isporuke' => $datumIsporuke->toDateString(),
                    'datum_ugovaranja' => $datumUgovaranja->toDateString(),
                    'status' => 'Planirano',
                    'aktuelno' => 1,
                    'poruceno' => 0,
                    'planirano' => 0,
                    'jedinica_cena' => 0,
                    'bez_pdv' => false,
                    'placeno' => 0,
                    'ostalo_za_uplatu' => 0,
                    'copied_from_id' => null,
                    'is_changed' => true,
                ];

                if ($prevVer > 0 && $rbInt !== null) {
                    $prev = PlanNabavka::where('project_id', $projectId)
                        ->where('verzija_br', $prevVer)
                        ->where('pozicija_predmera', $rbInt)
                        ->orderByDesc('id')
                        ->first();
                    if ($prev) {
                        $data['copied_from_id'] = $prev->id;
                    }
                }

                PlanNabavka::create($data);
                $created++;
            }
        });

        if ($created === 0) {
            throw new \RuntimeException(
                'Nije kreirana nijedna stavka. Proverite da predmer i dinamika dele R.br./šifru i da dinamika ima Početak IR.'
            );
        }

        return [
            'verzija_br' => $newVersion,
            'created' => $created,
            'skipped' => $skipped,
            'unmatched_predmer' => $unmatched,
            'dinamika_verzija' => $dinamikaVerzija,
            'meta' => $predmerPayload['meta'],
        ];
    }

    private function resolveDinamikaVerzija(int $projectId): ?int
    {
        $confirmed = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('status_verzije', 'confirmed')
            ->max('verzija_br');
        if ($confirmed) {
            return (int) $confirmed;
        }

        $max = DinamikaIzvodjenja::where('project_id', $projectId)->max('verzija_br');

        return $max ? (int) $max : null;
    }

    /**
     * @return array<string, DinamikaIzvodjenja>
     */
    private function buildDinamikaIndex(int $projectId, int $verzija): array
    {
        $rows = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->with(['grupaRadova:id,naziv,sifra'])
            ->get();

        $index = [];
        foreach ($rows as $row) {
            if ($key = PredmerPositionKey::sifraKey($row->sifra)) {
                $index[$key] = $row;
            }
            if ($key = PredmerPositionKey::sifraKey($row->sifra_ugovaranja)) {
                $index[$key] ??= $row;
            }
            if ($key = PredmerPositionKey::rbKey($row->sifra)) {
                $index[$key] ??= $row;
            }
            $label = $row->label ?? null;
            if ($key = PredmerPositionKey::rbKey($label)) {
                $index[$key] ??= $row;
            }
        }

        return $index;
    }

    /**
     * @param  array<string, DinamikaIzvodjenja>  $index
     */
    private function matchDinamika(array $predmer, array $index): ?DinamikaIzvodjenja
    {
        $keys = array_filter([
            PredmerPositionKey::rbKey($predmer['redni_broj_pozicije'] ?? null),
            PredmerPositionKey::rbKey(isset($predmer['pozicija_predmera']) ? (string) $predmer['pozicija_predmera'] : null),
            PredmerPositionKey::sifraKey($predmer['sifra'] ?? null),
        ]);

        foreach ($keys as $key) {
            if (isset($index[$key])) {
                return $index[$key];
            }
        }

        return null;
    }

    private function buildNapomena(array $predmer, DinamikaIzvodjenja $din): string
    {
        $parts = array_filter([
            $predmer['sifra'] ? 'Šifra predmera: ' . $predmer['sifra'] : null,
            $din->sifra ? 'Dinamika šifra: ' . $din->sifra : null,
            $din->opis_radova ? 'Radovi: ' . \Illuminate\Support\Str::limit($din->opis_radova, 120) : null,
            isset($predmer['_source_file']) ? 'Izvor: ' . $predmer['_source_file'] : null,
        ]);

        return implode(' | ', $parts);
    }
}
