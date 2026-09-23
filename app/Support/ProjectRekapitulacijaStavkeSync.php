<?php

namespace App\Support;

use App\Models\Project;
use App\Models\ProjectRekapitulacijaRed;
use App\Models\SituacijaIzlazna;
use Illuminate\Support\Facades\DB;

class ProjectRekapitulacijaStavkeSync
{
    /**
     * @return list<array{naziv: string, iznos: string|float, locked: bool}>
     */
    public static function rowsForForm(Project $project, ?SituacijaIzlazna $situacija = null): array
    {
        $project->loadMissing('rekapitulacijaRedovi');

        $iznosByNaziv = [];
        if ($situacija) {
            $situacija->loadMissing('rekapitulacijaStavke');
            foreach ($situacija->rekapitulacijaStavke as $stavka) {
                $key = self::nazivKey($stavka->naziv);
                if ($key !== '') {
                    $iznosByNaziv[$key] = (float) $stavka->iznos;
                }
            }
        }

        $rows = [];
        foreach ($project->rekapitulacijaRedovi as $red) {
            $key = self::nazivKey($red->naziv);
            $iznos = $iznosByNaziv[$key] ?? 0.0;
            $rows[] = [
                'naziv' => (string) $red->naziv,
                'iznos' => $iznos > 0 ? $iznos : '',
                'locked' => true,
            ];
        }

        return $rows;
    }

    /**
     * Dodaje samo nove nazive na projekat (postojeći se ne brišu ni ne menjaju).
     *
     * @param  list<array{naziv: string, iznos?: float}>  $rows
     */
    public static function mergeAppend(Project $project, array $rows): void
    {
        $project->loadMissing('rekapitulacijaRedovi');

        $existing = [];
        foreach ($project->rekapitulacijaRedovi as $red) {
            $key = self::nazivKey($red->naziv);
            if ($key !== '') {
                $existing[$key] = true;
            }
        }

        $maxOrder = (int) $project->rekapitulacijaRedovi->max('sort_order');
        $toCreate = [];

        foreach ($rows as $row) {
            $naziv = trim((string) ($row['naziv'] ?? ''));
            if ($naziv === '') {
                continue;
            }

            $key = self::nazivKey($naziv);
            if (isset($existing[$key])) {
                continue;
            }

            $existing[$key] = true;
            $maxOrder++;
            $toCreate[] = [
                'project_id' => $project->id,
                'sort_order' => $maxOrder,
                'naziv' => $naziv,
                'procenat' => null,
            ];
        }

        if ($toCreate === []) {
            return;
        }

        foreach ($toCreate as $payload) {
            ProjectRekapitulacijaRed::create($payload);
        }

        $project->unsetRelation('rekapitulacijaRedovi');
        $project->load('rekapitulacijaRedovi');
    }

    /**
     * Iznosi po situaciji (nazivi moraju postojati na projektu).
     *
     * @param  list<array{naziv: string, iznos: float}>  $rows
     */
    public static function persistSituacijaIznosi(SituacijaIzlazna $situacija, array $rows): void
    {
        if (! SituacijaRekapitulacijaStavkeSync::supportsRekapitulacija($situacija->tip)) {
            $situacija->rekapitulacijaStavke()->delete();

            return;
        }

        if ($situacija->relationLoaded('project') && $situacija->project) {
            $situacija->project->unsetRelation('rekapitulacijaRedovi');
        }
        $situacija->load('project.rekapitulacijaRedovi');
        $projectKeys = [];
        foreach ($situacija->project?->rekapitulacijaRedovi ?? [] as $red) {
            $key = self::nazivKey($red->naziv);
            if ($key !== '') {
                $projectKeys[$key] = (string) $red->naziv;
            }
        }

        DB::transaction(function () use ($situacija, $rows, $projectKeys): void {
            $situacija->rekapitulacijaStavke()->delete();

            $sort = 0;
            foreach ($rows as $row) {
                $key = self::nazivKey($row['naziv'] ?? '');
                if ($key === '' || ! isset($projectKeys[$key])) {
                    continue;
                }

                $iznos = round(max(0, (float) ($row['iznos'] ?? 0)), 4);
                if ($iznos <= 0) {
                    continue;
                }

                $situacija->rekapitulacijaStavke()->create([
                    'sort_order' => $sort++,
                    'naziv' => $projectKeys[$key],
                    'iznos' => $iznos,
                ]);
            }
        });
    }

    /**
     * @param  list<array{naziv: string, iznos?: mixed, locked?: bool}>  $input
     * @return list<array{naziv: string, iznos: float, locked: bool}>
     */
    public static function normalizeFormInput(array $input): array
    {
        $rows = [];
        foreach (array_values($input) as $row) {
            $naziv = trim((string) ($row['naziv'] ?? ''));
            if ($naziv === '') {
                continue;
            }

            $iznos = SituacijaObracunHelper::parseVrednostInput($row['iznos'] ?? null) ?? 0.0;
            $rows[] = [
                'naziv' => $naziv,
                'iznos' => round(max(0, (float) $iznos), 4),
                'locked' => ! empty($row['locked']),
            ];
        }

        return $rows;
    }

    /**
     * Samo novi nazivi iz forme (bez zaključanih postojećih redova projekta).
     *
     * @param  array<int, array{naziv?: string, locked?: mixed}>  $input
     * @return list<array{naziv: string}>
     */
    public static function newNaziviFromFormInput(array $input): array
    {
        $rows = [];
        foreach (array_values($input) as $row) {
            if (! empty($row['locked'])) {
                continue;
            }
            $naziv = trim((string) ($row['naziv'] ?? ''));
            if ($naziv !== '') {
                $rows[] = ['naziv' => $naziv];
            }
        }

        return $rows;
    }

    public static function nazivKey(?string $naziv): string
    {
        return mb_strtolower(trim((string) $naziv));
    }
}
