<?php

namespace App\Services;

use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Procenat izvedenosti po vremenu (kao Excel „Tabela planirane procentualne izvedenosti”).
 * Realni %: preklapanje [realni_pocetak, realni_kraj] sa periodom.
 * Planirani % napred: preklapanje [pocetak_ir, kraj_ir] sa budućim intervalom.
 */
class ProjectWeeklyReportPercentTableService
{
  public const BUCKET_DAYS = 15;

  /**
   * @return array<string, mixed>
   */
  public function build(Project $project, int $verzija, Carbon $asOf, Carbon $reportWeekStart, Carbon $reportWeekEnd): array
  {
    $asOf = $asOf->copy()->endOfDay();
    $reportWeekStart = $reportWeekStart->copy()->startOfDay();
    $reportWeekEnd = $reportWeekEnd->copy()->endOfDay();

    $stavke = $this->loadStavke($project, $verzija);

    $buckets = $this->defineBuckets($asOf);
    $rows = [];
    $groups = [];

    foreach ($stavke as $s) {
      $row = $this->mapStavkaRow($s, $asOf, $reportWeekStart, $reportWeekEnd, $buckets);
      $rows[] = $row;

      $grupaKey = $row['is_dopunska'] ? 'RADOVI – DODATNE PONUDE' : $row['grupa_key'];
      $vrstaKey = $row['vrsta_key'];
      if (! isset($groups[$grupaKey])) {
        $groups[$grupaKey] = [
          'label' => $row['is_dopunska'] ? 'RADOVI – DODATNE PONUDE' : $row['grupa'],
          'is_dopunska_section' => $row['is_dopunska'],
          'vrste' => [],
          'stavke' => [],
        ];
      }
      if ($vrstaKey !== '') {
        if (! isset($groups[$grupaKey]['vrste'][$vrstaKey])) {
          $groups[$grupaKey]['vrste'][$vrstaKey] = [
            'label' => $row['vrsta'],
            'stavke' => [],
          ];
        }
        $groups[$grupaKey]['vrste'][$vrstaKey]['stavke'][] = $row;
      } else {
        $groups[$grupaKey]['stavke'][] = $row;
      }
    }

    $summary = $this->summarizeWeighted($rows);

    return [
      'as_of' => $asOf->format('d.m.Y'),
      'as_of_iso' => $asOf->toDateString(),
      'report_week_label' => $reportWeekStart->format('d.m.Y').' – '.$reportWeekEnd->format('d.m.Y'),
      'buckets' => $buckets,
      'rows' => $rows,
      'groups' => $this->normalizeGroups($groups),
      'summary' => $summary,
      'method_note' => 'Kumulativno (do datuma): udeo realnog trajanja do datuma izveštaja. '
        .'Poslednjih '.self::BUCKET_DAYS.' dana: deo realizovan u tom intervalu. '
        .'Plan +15/+30 dana: deo planiranog trajanja u narednom periodu (IR datumi). '
        .'Stavka bez realnih datuma koristi plan za procenu; status „završeno“ = 100%.',
    ];
  }

  /**
   * @return Collection<int, DinamikaIzvodjenja>
   */
  private function loadStavke(Project $project, int $verzija): Collection
  {
    if ($verzija <= 0) {
      return collect();
    }

    return DinamikaIzvodjenja::query()
      ->where('project_id', $project->id)
      ->where('verzija_br', $verzija)
      ->where('opis_radova', 'not like', '(privremena stavka%')
      ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
      ->orderBy('grupa_radova_id')
      ->orderBy('vrsta_radova_id')
      ->orderBy('pocetak_ir')
      ->get();
  }

  /**
   * @return list<array{key: string, label: string, start: string, end: string, type: string}>
   */
  private function defineBuckets(Carbon $asOf): array
  {
    $d = self::BUCKET_DAYS;
    $lastStart = $asOf->copy()->subDays($d - 1)->startOfDay();
    $next1Start = $asOf->copy()->addDay()->startOfDay();
    $next1End = $asOf->copy()->addDays($d)->endOfDay();
    $next2Start = $asOf->copy()->addDays($d + 1)->startOfDay();
    $next2End = $asOf->copy()->addDays($d * 2)->endOfDay();
    $next3Start = $asOf->copy()->addDays($d * 2 + 1)->startOfDay();
    $next3End = $asOf->copy()->addDays($d * 3)->endOfDay();

    return [
      [
        'key' => 'last_15',
        'label' => "0–{$d} dana (realizovano)\n".$lastStart->format('d.m').'–'.$asOf->format('d.m'),
        'start' => $lastStart->toDateString(),
        'end' => $asOf->toDateString(),
        'type' => 'real',
      ],
      [
        'key' => 'plan_15',
        'label' => "{$d}–".($d * 2)." dana (plan)\n".$next1Start->format('d.m').'–'.$next1End->format('d.m'),
        'start' => $next1Start->toDateString(),
        'end' => $next1End->toDateString(),
        'type' => 'plan',
      ],
      [
        'key' => 'plan_30',
        'label' => ($d * 2).'–'.($d * 3)." dana (plan)\n".$next2Start->format('d.m').'–'.$next2End->format('d.m'),
        'start' => $next2Start->toDateString(),
        'end' => $next2End->toDateString(),
        'type' => 'plan',
      ],
      [
        'key' => 'plan_45',
        'label' => ($d * 3).'–'.($d * 4)." dana (plan)\n".$next3Start->format('d.m').'–'.$next3End->format('d.m'),
        'start' => $next3Start->toDateString(),
        'end' => $next3End->toDateString(),
        'type' => 'plan',
      ],
    ];
  }

  /**
   * @param  list<array{key: string, start: string, end: string, type: string}>  $buckets
   * @return array<string, mixed>
   */
  private function mapStavkaRow(
    DinamikaIzvodjenja $s,
    Carbon $asOf,
    Carbon $reportWeekStart,
    Carbon $reportWeekEnd,
    array $buckets
  ): array {
    $status = strtolower(trim((string) ($s->status_aktivnosti ?? '')));
    $isDone = $status === 'zavrseno';

    $planStart = $s->pocetak_ir ? Carbon::parse($s->pocetak_ir)->startOfDay() : null;
    $planEnd = $s->kraj_ir ? Carbon::parse($s->kraj_ir)->endOfDay() : null;
    $realStart = $s->realni_pocetak ? Carbon::parse($s->realni_pocetak)->startOfDay() : null;
    $realEnd = $s->realni_kraj ? Carbon::parse($s->realni_kraj)->endOfDay() : null;

    $grupa = $s->grupaRadova
      ? trim($s->grupaRadova->sifra.' '.$s->grupaRadova->naziv)
      : 'Bez grupe';
    $vrsta = $s->vrstaRadova
      ? trim($s->vrstaRadova->sifra.' '.$s->vrstaRadova->naziv)
      : '';

    $label = trim($s->opis_radova ?? '') ?: ($s->sifra_ugovaranja ?? $s->sifra ?? 'Stavka #'.$s->id);
    $weight = max(0.0, (float) ($s->planirana_vrednost_radova ?? 0));
    if ($weight <= 0) {
      $weight = 1.0;
    }

    $cumulative = $isDone
      ? ['pct' => 100.0, 'display' => 'Završena']
      : $this->cumulativeRealPercent($realStart, $realEnd, $planStart, $planEnd, $asOf);

    $bucketValues = [];
    foreach ($buckets as $bucket) {
      $bStart = Carbon::parse($bucket['start'])->startOfDay();
      $bEnd = Carbon::parse($bucket['end'])->endOfDay();
      if ($bucket['type'] === 'real') {
        $pct = $this->incrementalPercent($realStart, $realEnd, $planStart, $planEnd, $bStart, $bEnd, true);
      } else {
        $pct = $this->incrementalPercent($planStart, $planEnd, $planStart, $planEnd, $bStart, $bEnd, false);
      }
      $bucketValues[$bucket['key']] = $pct;
    }

    $reportPeriodPct = $this->incrementalPercent(
      $realStart,
      $realEnd,
      $planStart,
      $planEnd,
      $reportWeekStart,
      $reportWeekEnd,
      true
    );

    $planNext15 = $this->incrementalPercent(
      $planStart,
      $planEnd,
      $planStart,
      $planEnd,
      Carbon::parse($buckets[1]['start'])->startOfDay(),
      Carbon::parse($buckets[1]['end'])->endOfDay(),
      false
    );
    $planNext30 = $this->incrementalPercent(
      $planStart,
      $planEnd,
      $planStart,
      $planEnd,
      Carbon::parse($buckets[1]['start'])->startOfDay(),
      Carbon::parse($buckets[2]['end'])->endOfDay(),
      false
    );

    return [
      'id' => $s->id,
      'label' => $label,
      'grupa' => $grupa,
      'grupa_key' => $grupa,
      'vrsta' => $vrsta,
      'vrsta_key' => $vrsta,
      'is_dopunska' => (bool) $s->dopunska_ponuda,
      'status' => $status ?: 'planirano',
      'weight' => $weight,
      'plan_od' => $planStart?->format('d.m.Y'),
      'plan_do' => $planEnd?->format('d.m.Y'),
      'real_od' => $realStart?->format('d.m.Y'),
      'real_do' => $realEnd?->format('d.m.Y'),
      'cumulative' => $cumulative,
      'cumulative_calc' => $cumulative,
      'buckets' => $bucketValues,
      'buckets_calc' => $bucketValues,
      'report_period_pct' => $reportPeriodPct,
      'plan_next_15_pct' => $planNext15,
      'plan_next_30_pct' => $planNext30,
    ];
  }

  /**
   * @return array{pct: float, display: string}
   */
  private function cumulativeRealPercent(
    ?Carbon $realStart,
    ?Carbon $realEnd,
    ?Carbon $planStart,
    ?Carbon $planEnd,
    Carbon $asOf
  ): array {
    [$start, $end] = $this->resolveRealRange($realStart, $realEnd, $planStart, $planEnd);
    if (! $start || ! $end) {
      return ['pct' => 0.0, 'display' => '—'];
    }

    $totalDays = $this->inclusiveDays($start, $end);
    if ($totalDays <= 0) {
      return ['pct' => 0.0, 'display' => '0%'];
    }

    if ($asOf->lt($start)) {
      return ['pct' => 0.0, 'display' => '0%'];
    }

    $effectiveEnd = $asOf->lt($end) ? $asOf->copy()->endOfDay() : $end;
    $doneDays = $this->overlapDaysInclusive($start, $effectiveEnd, $start, $effectiveEnd);
    $pct = min(100.0, round(($doneDays / $totalDays) * 100, 1));

    return ['pct' => $pct, 'display' => $this->formatPct($pct)];
  }

  private function incrementalPercent(
    ?Carbon $realStart,
    ?Carbon $realEnd,
    ?Carbon $planStart,
    ?Carbon $planEnd,
    Carbon $bucketStart,
    Carbon $bucketEnd,
    bool $useRealTimeline
  ): float {
    if ($useRealTimeline) {
      [$start, $end] = $this->resolveRealRange($realStart, $realEnd, $planStart, $planEnd);
    } else {
      $start = $planStart;
      $end = $planEnd;
    }

    if (! $start || ! $end) {
      return 0.0;
    }

    $totalDays = $this->inclusiveDays($start, $end);
    if ($totalDays <= 0) {
      return 0.0;
    }

    $overlap = $this->overlapDaysInclusive($start, $end, $bucketStart, $bucketEnd);
    if ($overlap <= 0) {
      return 0.0;
    }

    return min(100.0, round(($overlap / $totalDays) * 100, 1));
  }

  /**
   * @return array{0: ?Carbon, 1: ?Carbon}
   */
  private function resolveRealRange(
    ?Carbon $realStart,
    ?Carbon $realEnd,
    ?Carbon $planStart,
    ?Carbon $planEnd
  ): array {
    if ($realStart && $realEnd) {
      return [$realStart, $realEnd];
    }
    if ($realStart && ! $realEnd && $planEnd) {
      return [$realStart, $planEnd];
    }
    if (! $realStart && $realEnd && $planStart) {
      return [$planStart, $realEnd];
    }
    if ($realStart && ! $realEnd) {
      return [$realStart, $realStart->copy()->endOfDay()];
    }

    return [$planStart, $planEnd];
  }

  private function inclusiveDays(Carbon $start, Carbon $end): int
  {
    if ($end->lt($start)) {
      return 0;
    }

    return $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
  }

  private function overlapDaysInclusive(
    Carbon $rangeStart,
    Carbon $rangeEnd,
    Carbon $windowStart,
    Carbon $windowEnd
  ): int {
    if ($rangeEnd->lt($rangeStart)) {
      return 0;
    }
    $ovStart = $rangeStart->copy()->max($windowStart);
    $ovEnd = $rangeEnd->copy()->min($windowEnd);
    if ($ovEnd->lt($ovStart)) {
      return 0;
    }

    return $this->inclusiveDays($ovStart, $ovEnd);
  }

  private function formatPct(float $pct): string
  {
    if ($pct >= 99.95) {
      return '100%';
    }
    if ($pct <= 0.05) {
      return '0%';
    }

    return rtrim(rtrim(number_format($pct, 1, '.', ''), '0'), '.').'%';
  }

  /**
   * @param  list<array<string, mixed>>  $rows
   * @return array<string, mixed>
   */
  private function summarizeWeighted(array $rows): array
  {
    if ($rows === []) {
      return [
        'cumulative_pct' => null,
        'report_period_pct' => null,
        'plan_next_15_pct' => null,
        'plan_next_30_pct' => null,
        'stavki' => 0,
      ];
    }

    $totalWeight = array_sum(array_column($rows, 'weight'));

    return [
      'cumulative_pct' => $this->weightedAvg($rows, 'cumulative.pct', $totalWeight),
      'report_period_pct' => $this->weightedAvg($rows, 'report_period_pct', $totalWeight),
      'plan_next_15_pct' => $this->weightedAvg($rows, 'plan_next_15_pct', $totalWeight),
      'plan_next_30_pct' => $this->weightedAvg($rows, 'plan_next_30_pct', $totalWeight),
      'stavki' => count($rows),
    ];
  }

  /**
   * @param  list<array<string, mixed>>  $rows
   */
  private function weightedAvg(array $rows, string $key, float $totalWeight): ?float
  {
    if ($totalWeight <= 0) {
      return null;
    }

    $sum = 0.0;
    foreach ($rows as $row) {
      $val = data_get($row, $key);
      if ($val === null || ! is_numeric($val)) {
        continue;
      }
      $sum += (float) $val * (float) $row['weight'];
    }

    return round($sum / $totalWeight, 1);
  }

  /**
   * @param  array<string, array<string, mixed>>  $groups
   * @return list<array<string, mixed>>
   */
  private function normalizeGroups(array $groups): array
  {
    $out = [];
    foreach ($groups as $g) {
      $vrste = [];
      foreach ($g['vrste'] as $v) {
        $vrste[] = $v;
      }
      $g['vrste'] = $vrste;
      $out[] = $g;
    }

    return $out;
  }

  /**
   * @param  array<string, mixed>  $table
   * @param  array<string, mixed>|null  $overrides
   * @return array<string, mixed>
   */
  public function applyOverrides(array $table, ?array $overrides): array
  {
    if ($overrides === null || $overrides === []) {
      return $table;
    }

    $rows = $table['rows'] ?? [];
    foreach ($rows as $idx => $row) {
      $id = (string) ($row['id'] ?? '');
      $stavkaOv = $overrides['stavke'][$id] ?? null;
      if (! is_array($stavkaOv)) {
        continue;
      }

      if (array_key_exists('cumulative', $stavkaOv) && trim((string) $stavkaOv['cumulative']) !== '') {
        $rows[$idx]['cumulative'] = $this->parseCumulativeOverride((string) $stavkaOv['cumulative']);
        $rows[$idx]['cumulative']['manual'] = true;
      }

      foreach ($stavkaOv['buckets'] ?? [] as $bucketKey => $raw) {
        if ($raw === null || trim((string) $raw) === '') {
          continue;
        }
        $rows[$idx]['buckets'][$bucketKey] = $this->parsePercentValue((string) $raw);
        $rows[$idx]['buckets_manual'][$bucketKey] = true;
      }
    }

    $table['rows'] = $rows;
    $table['groups'] = $this->rebuildGroupsFromRows($rows);

    $summary = $table['summary'] ?? [];
    $summaryOv = $overrides['summary'] ?? [];
    if (is_array($summaryOv)) {
      foreach (['cumulative_pct', 'report_period_pct', 'plan_next_15_pct', 'plan_next_30_pct'] as $key) {
        if (! array_key_exists($key, $summaryOv) || trim((string) $summaryOv[$key]) === '') {
          continue;
        }
        $summary[$key] = $this->parsePercentValue((string) $summaryOv[$key]);
        $summary[$key.'_manual'] = true;
      }
    }
    $table['summary'] = $summary;
    $table['has_manual_overrides'] = true;

    return $table;
  }

  /**
   * @param  array<string, mixed>  $input
   * @return array<string, mixed>
   */
  public function sanitizeOverridesFromRequest(array $input): array
  {
    $out = ['stavke' => [], 'summary' => []];

    foreach ($input['stavke'] ?? [] as $id => $row) {
      if (! is_array($row)) {
        continue;
      }
      $id = (string) $id;
      $entry = [];
      if (array_key_exists('cumulative', $row)) {
        $entry['cumulative'] = trim((string) $row['cumulative']);
      }
      $buckets = [];
      foreach ($row['buckets'] ?? [] as $bk => $val) {
        $v = trim((string) $val);
        if ($v !== '') {
          $buckets[(string) $bk] = $v;
        }
      }
      if ($buckets !== []) {
        $entry['buckets'] = $buckets;
      }
      if ($entry !== []) {
        $out['stavke'][$id] = $entry;
      }
    }

    foreach ($input['summary'] ?? [] as $key => $val) {
      $v = trim((string) $val);
      if ($v !== '') {
        $out['summary'][(string) $key] = $v;
      }
    }

    return $out;
  }

  /**
   * @param  list<array<string, mixed>>  $rows
   * @return list<array<string, mixed>>
   */
  private function rebuildGroupsFromRows(array $rows): array
  {
    $groups = [];
    foreach ($rows as $row) {
      $grupaKey = $row['is_dopunska'] ? 'RADOVI – DODATNE PONUDE' : $row['grupa_key'];
      $vrstaKey = $row['vrsta_key'];
      if (! isset($groups[$grupaKey])) {
        $groups[$grupaKey] = [
          'label' => $row['is_dopunska'] ? 'RADOVI – DODATNE PONUDE' : $row['grupa'],
          'is_dopunska_section' => $row['is_dopunska'],
          'vrste' => [],
          'stavke' => [],
        ];
      }
      if ($vrstaKey !== '') {
        if (! isset($groups[$grupaKey]['vrste'][$vrstaKey])) {
          $groups[$grupaKey]['vrste'][$vrstaKey] = [
            'label' => $row['vrsta'],
            'stavke' => [],
          ];
        }
        $groups[$grupaKey]['vrste'][$vrstaKey]['stavke'][] = $row;
      } else {
        $groups[$grupaKey]['stavke'][] = $row;
      }
    }

    return $this->normalizeGroups($groups);
  }

  /**
   * @return array{pct: ?float, display: string, manual?: bool}
   */
  private function parseCumulativeOverride(string $raw): array
  {
    $trim = trim($raw);
    if ($trim === '') {
      return ['pct' => null, 'display' => '—'];
    }

    if (preg_match('/završ|zavrs/i', $trim)) {
      return ['pct' => 100.0, 'display' => 'Završena'];
    }

    $pct = $this->parsePercentValue($trim);

    return ['pct' => $pct, 'display' => $this->formatPct($pct)];
  }

  private function parsePercentValue(string $raw): float
  {
    $trim = trim(str_replace(['%', ' '], '', $raw));
    $trim = str_replace(',', '.', $trim);
    if ($trim === '' || ! is_numeric($trim)) {
      return 0.0;
    }

    return min(100.0, max(0.0, round((float) $trim, 1)));
  }
}
