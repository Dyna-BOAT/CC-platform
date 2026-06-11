<?php

namespace App\Services\PlanNabavka;

use App\Models\DinamikaIzvodjenja;
use App\Models\PlanNabavka;
use App\Models\PlanUgovaranja;
use App\Models\Project;
use App\Support\PredmerPositionKey;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PlanNabavkaFromDinamikaPredmerGenerator
{
    public const DEFAULT_LEAD_ISPORUKA_DAYS = 14;
    public const DEFAULT_LEAD_UGOVARANJE_DAYS = 21;

    public const STATUS_NA_PLANU_NIJE = 'Nije još ubacena na plan ugovaranja';

    public const STATUS_PLANIRANO = 'Planirano';

    public function __construct(
        private readonly TenderPredmerExcelLoader $predmerLoader,
    ) {}

    /**
     * @param  list<\Illuminate\Http\UploadedFile>|null  $uploadedPredmerFiles
     * @return array{verzija_br: int, created: int, skipped: int, bez_plana_ugovaranja: int, unmatched_predmer: int, meta: array}
     */
    public function generate(
        Project $project,
        ?int $dinamikaVerzija = null,
        int $leadIsporukaDays = self::DEFAULT_LEAD_ISPORUKA_DAYS,
        int $leadUgovaranjeDays = self::DEFAULT_LEAD_UGOVARANJE_DAYS,
        ?array $uploadedPredmerFiles = null,
    ): array {
        $projectId = (int) $project->id;
        $tenderId = $project->tender_id ? (int) $project->tender_id : null;

        $dinamikaVerzija = $dinamikaVerzija ?? $this->resolveDinamikaVerzija($projectId);
        if ($dinamikaVerzija === null) {
            throw new \RuntimeException('Nema verzije dinamike za ovaj projekat. Učitajte dinamiku izvođenja pre generisanja.');
        }

        $dinamikaRows = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $dinamikaVerzija)
            ->with(['grupaRadova:id,naziv,sifra'])
            ->orderBy('id')
            ->get();

        $predmerPayload = $this->predmerLoader->loadOptionalForProject($project, $uploadedPredmerFiles);
        $predmerIndex = $this->buildPredmerIndex($predmerPayload['rows'] ?? []);
        $ugovaranjeContext = $this->buildUgovaranjeContext($projectId, $dinamikaRows);

        $latest = (int) (PlanNabavka::where('project_id', $projectId)->max('verzija_br') ?? 0);
        $newVersion = $latest + 1;
        $prevVer = $latest;

        $created = 0;
        $skipped = 0;
        $bezPlanaUgovaranja = 0;
        $unmatched = 0;
        $now = now();
        $importLabel = $this->importLabel($dinamikaVerzija, $predmerPayload);

        DB::transaction(function () use (
            $dinamikaRows,
            $predmerIndex,
            $predmerPayload,
            $ugovaranjeContext,
            $leadIsporukaDays,
            $leadUgovaranjeDays,
            $project,
            $projectId,
            $tenderId,
            $newVersion,
            $prevVer,
            $dinamikaVerzija,
            $importLabel,
            $now,
            &$created,
            &$skipped,
            &$bezPlanaUgovaranja,
            &$unmatched,
        ) {
            if ($dinamikaRows->isNotEmpty()) {
                foreach ($dinamikaRows as $din) {
                    $pocetakIr = $din->pocetak_ir ? Carbon::parse($din->pocetak_ir) : null;
                    if (!$pocetakIr) {
                        $skipped++;
                        continue;
                    }

                    $predmer = $this->matchPredmerRow($din, $predmerIndex);
                    $kolicina = $this->resolveKolicina($din, $predmer);
                    if ($kolicina === null) {
                        $skipped++;
                        continue;
                    }

                    $status = $this->resolveStatusForPlanNabavka($din, $ugovaranjeContext);
                    if ($status === self::STATUS_NA_PLANU_NIJE) {
                        $bezPlanaUgovaranja++;
                    }

                    $this->createStavka(
                        $project,
                        $projectId,
                        $tenderId,
                        $newVersion,
                        $prevVer,
                        $importLabel,
                        $now,
                        $din,
                        $predmer,
                        $kolicina,
                        $pocetakIr,
                        $leadIsporukaDays,
                        $leadUgovaranjeDays,
                        $status,
                    );
                    $created++;
                }
            }

            if ($created === 0 && $predmerPayload !== null) {
                $predmerRows = array_filter(
                    $predmerPayload['rows'],
                    fn (array $r) => ($r['row_type'] ?? 'stavka') === 'stavka'
                        && (($r['kolicina_final'] ?? $r['kolicina'] ?? null) !== null
                            || trim((string) ($r['opis_aktivnosti'] ?? '')) !== '')
                );
                $dinamikaIndex = $this->buildDinamikaIndex($dinamikaRows);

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

                    $kolicina = $this->resolveKolicina($din, $predmer);
                    if ($kolicina === null) {
                        $skipped++;
                        continue;
                    }

                    $status = $this->resolveStatusForPlanNabavka($din, $ugovaranjeContext);
                    if ($status === self::STATUS_NA_PLANU_NIJE) {
                        $bezPlanaUgovaranja++;
                    }

                    $this->createStavka(
                        $project,
                        $projectId,
                        $tenderId,
                        $newVersion,
                        $prevVer,
                        $importLabel,
                        $now,
                        $din,
                        $predmer,
                        $kolicina,
                        $pocetakIr,
                        $leadIsporukaDays,
                        $leadUgovaranjeDays,
                        $status,
                    );
                    $created++;
                }
            }
        });

        if ($created === 0) {
            throw new \RuntimeException(
                'Nije kreirana nijedna stavka. Potrebna je dinamika sa Početak IR i količinom (u dinamici ili Excel predmeru), ili upload Excel predmera uz uparenu dinamiku.'
            );
        }

        return [
            'verzija_br' => $newVersion,
            'created' => $created,
            'skipped' => $skipped,
            'bez_plana_ugovaranja' => $bezPlanaUgovaranja,
            'unmatched_predmer' => $unmatched,
            'dinamika_verzija' => $dinamikaVerzija,
            'meta' => array_merge($predmerPayload['meta'] ?? ['source' => 'dinamika'], [
                'dinamika_rows' => $dinamikaRows->count(),
            ]),
        ];
    }

    private function importLabel(int $dinamikaVerzija, ?array $predmerPayload): string
    {
        $src = $predmerPayload['meta']['source'] ?? null;
        $extra = match ($src) {
            'drive' => ' + predmer Drive',
            'upload' => ' + predmer upload',
            default => '',
        };

        return sprintf('Generisano: dinamika v%s%s', $dinamikaVerzija, $extra);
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
     * @param  list<array>  $predmerRows
     * @return array<string, array>
     */
    private function buildPredmerIndex(array $predmerRows): array
    {
        $index = [];
        foreach ($predmerRows as $row) {
            foreach (array_filter([
                PredmerPositionKey::rbKey($row['redni_broj_pozicije'] ?? null),
                PredmerPositionKey::rbKey(isset($row['pozicija_predmera']) ? (string) $row['pozicija_predmera'] : null),
                PredmerPositionKey::sifraKey($row['sifra'] ?? null),
            ]) as $key) {
                $index[$key] = $row;
            }
        }

        return $index;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, DinamikaIzvodjenja>  $dinamikaRows
     * @return array<string, DinamikaIzvodjenja>
     */
    private function buildDinamikaIndex($dinamikaRows): array
    {
        $index = [];
        foreach ($dinamikaRows as $row) {
            if ($key = PredmerPositionKey::sifraKey($row->pozicija_predmera ?? null)) {
                $index[$key] = $row;
            }
            if ($key = PredmerPositionKey::rbKey($row->pozicija_predmera ?? null)) {
                $index[$key] ??= $row;
            }
            if ($key = PredmerPositionKey::sifraKey($row->sifra)) {
                $index[$key] ??= $row;
            }
            if ($key = PredmerPositionKey::sifraKey($row->sifra_ugovaranja)) {
                $index[$key] ??= $row;
            }
            if ($key = PredmerPositionKey::rbKey($row->sifra)) {
                $index[$key] ??= $row;
            }
            if ($key = PredmerPositionKey::rbKey($row->label)) {
                $index[$key] ??= $row;
            }
        }

        return $index;
    }

    /**
     * @param  array<string, array>  $predmerIndex
     */
    private function matchPredmerRow(DinamikaIzvodjenja $din, array $predmerIndex): ?array
    {
        foreach (array_filter([
            PredmerPositionKey::sifraKey($din->pozicija_predmera ?? null),
            PredmerPositionKey::rbKey($din->pozicija_predmera ?? null),
            PredmerPositionKey::sifraKey($din->sifra),
            PredmerPositionKey::sifraKey($din->sifra_ugovaranja),
            PredmerPositionKey::rbKey($din->sifra),
            PredmerPositionKey::rbKey($din->label),
        ]) as $key) {
            if (isset($predmerIndex[$key])) {
                return $predmerIndex[$key];
            }
        }

        return null;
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

    private function resolveKolicina(DinamikaIzvodjenja $din, ?array $predmer): ?float
    {
        if ($din->kolicina !== null && (float) $din->kolicina > 0) {
            return (float) $din->kolicina;
        }

        if ($predmer !== null) {
            $fromPredmer = $predmer['kolicina_final'] ?? $predmer['kolicina'] ?? null;
            if ($fromPredmer !== null && (float) $fromPredmer > 0) {
                return (float) $fromPredmer;
            }
        }

        if ($din->kolicina !== null) {
            return (float) $din->kolicina;
        }

        if ($predmer !== null) {
            $fromPredmer = $predmer['kolicina_final'] ?? $predmer['kolicina'] ?? null;
            if ($fromPredmer !== null) {
                return (float) $fromPredmer;
            }
        }

        return null;
    }

    private function createStavka(
        Project $project,
        int $projectId,
        ?int $tenderId,
        int $newVersion,
        int $prevVer,
        string $importLabel,
        $now,
        DinamikaIzvodjenja $din,
        ?array $predmer,
        float $kolicina,
        Carbon $pocetakIr,
        int $leadIsporukaDays,
        int $leadUgovaranjeDays,
        string $status = self::STATUS_PLANIRANO,
    ): void {
        $datumIsporuke = $pocetakIr->copy()->subDays(max(0, $leadIsporukaDays));
        $datumUgovaranja = $pocetakIr->copy()->subDays(max(0, $leadUgovaranjeDays));

        $rbInt = $predmer['pozicija_predmera'] ?? null
            ?? PredmerPositionKey::pozicijaPredmeraInt($predmer['redni_broj_pozicije'] ?? null)
            ?? PredmerPositionKey::pozicijaPredmeraInt($din->label)
            ?? PredmerPositionKey::pozicijaPredmeraInt($din->sifra);

        $opisPredmer = trim((string) ($predmer['opis_aktivnosti'] ?? ''));
        $opisDin = trim((string) ($din->opis_radova ?? ''));
        $opis = $opisDin !== '' ? $opisDin : $opisPredmer;
        $grupa = $predmer['grupa_radova'] ?? null
            ?? ($din->grupaRadova?->naziv ?? $din->grupaRadova?->sifra ?? null);
        $pozicijaLabel = $opis !== '' ? $opis : ($predmer['sifra'] ?? $din->sifra ?? (string) $rbInt);
        $jm = $predmer['jedinica_mere'] ?? $din->jedinica_mere ?? null;

        $data = [
            'project_id' => $projectId,
            'tender_id' => $tenderId,
            'verzija_br' => $newVersion,
            'status_verzije' => 'draft',
            'tip_verzije' => 'generated',
            'import_file_name' => $importLabel,
            'import_date' => $now,
            'grupa_radova' => $grupa,
            'pozicija_predmera' => $rbInt,
            'pozicija' => (string) $pozicijaLabel,
            'naziv_materijala' => $opis !== '' ? $opis : null,
            'opis_materijala' => $this->buildNapomena($predmer, $din),
            'napomena' => null,
            'jedinica_mere' => $jm,
            'proverene_kolicine' => $kolicina,
            'kolicina' => $kolicina,
            'datum_isporuke' => $datumIsporuke->toDateString(),
            'datum_ugovaranja' => $datumUgovaranja->toDateString(),
            'status' => $status,
            'aktuelno' => 1,
            'poruceno' => 0,
            'planirano' => 0,
            'jedinica_cena' => 0,
            'bez_pdv' => false,
            'placeno' => 0,
            'ostalo_za_uplatu' => 0,
            'copied_from_id' => null,
            'dinamika_izvodjenja_id' => $din->id,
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
    }

    private function buildNapomena(?array $predmer, DinamikaIzvodjenja $din): string
    {
        $parts = array_filter([
            $din->kolicina !== null ? 'Kol. dinamika: ' . $din->kolicina : null,
            $predmer && ($predmer['kolicina'] ?? $predmer['kolicina_final'] ?? null) !== null
                ? 'Kol. predmer: ' . ($predmer['kolicina_final'] ?? $predmer['kolicina']) : null,
            $predmer && !empty($predmer['sifra']) ? 'Šifra predmera: ' . $predmer['sifra'] : null,
            $din->sifra ? 'Dinamika šifra: ' . $din->sifra : null,
            $din->opis_radova ? 'Radovi: ' . \Illuminate\Support\Str::limit($din->opis_radova, 120) : null,
            $predmer && !empty($predmer['_source_file']) ? 'Izvor: ' . $predmer['_source_file'] : null,
        ]);

        return implode(' | ', $parts);
    }

    /**
     * @param  Collection<int, DinamikaIzvodjenja>  $dinamikaRows
     * @return array{
     *     links_by_dinamika: array<int, array<string, int>>,
     *     plans_by_id: array<int, PlanUgovaranja>
     * }
     */
    private function buildUgovaranjeContext(int $projectId, Collection $dinamikaRows): array
    {
        $linksByDinamika = [];
        $dinamikaIds = $dinamikaRows->pluck('id')->filter()->map(fn ($v) => (int) $v)->all();

        if ($dinamikaIds !== [] && Schema::hasTable('dinamika_plan_links')) {
            $rows = DB::table('dinamika_plan_links')
                ->where('project_id', $projectId)
                ->whereIn('dinamika_id', $dinamikaIds)
                ->get(['dinamika_id', 'plan_id', 'tip_angazovanja']);

            foreach ($rows as $row) {
                $dinId = (int) ($row->dinamika_id ?? 0);
                $planId = (int) ($row->plan_id ?? 0);
                if ($dinId <= 0 || $planId <= 0) {
                    continue;
                }

                $tip = strtolower(trim((string) ($row->tip_angazovanja ?? '')));
                if ($tip === '') {
                    $tip = 'rad';
                }

                $linksByDinamika[$dinId][$tip] = $planId;
            }
        }

        foreach ($dinamikaRows as $din) {
            $dinId = (int) $din->id;
            if ($dinId <= 0) {
                continue;
            }

            if (! empty($din->plan_ugovaranja_id)) {
                $linksByDinamika[$dinId]['rad'] ??= (int) $din->plan_ugovaranja_id;
            }
        }

        $planIds = [];
        foreach ($linksByDinamika as $tips) {
            foreach ($tips as $planId) {
                $planIds[(int) $planId] = (int) $planId;
            }
        }

        $plansById = [];
        if ($planIds !== []) {
            $plansById = PlanUgovaranja::query()
                ->where('project_id', $projectId)
                ->whereIn('id', array_values($planIds))
                ->with('poslednjiUgovorPodizvodjac')
                ->get()
                ->keyBy('id')
                ->all();
        }

        return [
            'links_by_dinamika' => $linksByDinamika,
            'plans_by_id' => $plansById,
        ];
    }

    /**
     * @param  array{
     *     links_by_dinamika: array<int, array<string, int>>,
     *     plans_by_id: array<int, PlanUgovaranja>
     * }  $context
     */
    private function resolveStatusForPlanNabavka(DinamikaIzvodjenja $din, array $context): string
    {
        if ($this->hasUgovorenoRadIMaterijal($din, $context)) {
            return self::STATUS_PLANIRANO;
        }

        return self::STATUS_NA_PLANU_NIJE;
    }

    /**
     * @param  array{
     *     links_by_dinamika: array<int, array<string, int>>,
     *     plans_by_id: array<int, PlanUgovaranja>
     * }  $context
     */
    private function hasUgovorenoRadIMaterijal(DinamikaIzvodjenja $din, array $context): bool
    {
        $dinId = (int) $din->id;
        $tips = $context['links_by_dinamika'][$dinId] ?? [];
        $plansById = $context['plans_by_id'] ?? [];

        if (isset($tips['radimaterijal'])) {
            return $this->planUgovaranjeQualifies($plansById[(int) $tips['radimaterijal']] ?? null);
        }

        $radPlanId = (int) ($tips['rad'] ?? 0);
        $materijalPlanId = (int) ($tips['materijal'] ?? 0);

        if ($radPlanId <= 0 || $materijalPlanId <= 0) {
            return false;
        }

        return $this->planUgovaranjeQualifies($plansById[$radPlanId] ?? null)
            && $this->planUgovaranjeQualifies($plansById[$materijalPlanId] ?? null);
    }

    private function planUgovaranjeQualifies(?PlanUgovaranja $plan): bool
    {
        if (! $plan) {
            return false;
        }

        $status = strtolower(trim((string) ($plan->status ?? '')));
        if (in_array($status, ['ugovoreno', 'u toku ugovaranja'], true)) {
            return true;
        }

        $ugovor = $plan->poslednjiUgovorPodizvodjac;
        if ($ugovor && (! empty($ugovor->google_file_id) || (float) ($ugovor->vrednost ?? 0) > 0)) {
            return true;
        }

        return false;
    }
}
