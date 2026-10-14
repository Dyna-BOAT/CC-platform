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
   * @param  list<string>  $statusFilter
   * @param  list<string>  $labelFilter
   * @return array<string, mixed>
   */
  public function build(
    Project $project,
    int $verzija,
    Carbon $asOf,
    Carbon $reportWeekStart,
    Carbon $reportWeekEnd,
    array $statusFilter = [],
    array $labelFilter = []
  ): array {
    $asOf = $asOf->copy()->endOfDay();
    $reportWeekStart = $reportWeekStart->copy()->startOfDay();
    $reportWeekEnd = $reportWeekEnd->copy()->endOfDay();

    $stavke = $this->loadStavke($project, $verzija, $statusFilter, $labelFilter);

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

    return $this->attachCharts([
      'as_of' => $asOf->format('d.m.Y'),
      'as_of_iso' => $asOf->toDateString(),
      'report_week_label' => $reportWeekStart->format('d.m.Y').' – '.$reportWeekEnd->format('d.m.Y'),
      'buckets' => $buckets,
      'rows' => $rows,
      'groups' => $this->normalizeGroups($groups),
      'summary' => $summary,
      'method_note' => 'Status: završeno = 100%; u toku = realni datumi; planirano = samo plan kolone; odloženo = 0% (van zbira). '
        .'Filteri statusa/prioriteta su isti kao na listi dinamike. Kumulativno = real do datuma izveštaja; '
        .'plan kolone = IR u narednim intervalima.',
      'filters_applied' => [
        'status' => $statusFilter,
        'labels' => $labelFilter,
      ],
    ]);
  }

  /**
   * @param  list<string>  $statusFilter
   * @param  list<string>  $labelFilter
   * @return Collection<int, DinamikaIzvodjenja>
   */
  private function loadStavke(Project $project, int $verzija, array $statusFilter, array $labelFilter): Collection
  {
    if ($verzija <= 0) {
      return collect();
    }

    $query = DinamikaIzvodjenja::query()
      ->where('project_id', $project->id)
      ->where('verzija_br', $verzija)
      ->where('opis_radova', 'not like', '(privremena stavka%');

    $this->applyStatusLabelQueryFilters($query, $statusFilter, $labelFilter);

    return $query
      ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
      ->orderBy('grupa_radova_id')
      ->orderBy('vrsta_radova_id')
      ->orderBy('pocetak_ir')
      ->get();
  }

  /**
   * @param  list<string>  $statusFilter
   * @param  list<string>  $labelFilter
   */
  private function applyStatusLabelQueryFilters($query, array $statusFilter, array $labelFilter): void
  {
    if ($statusFilter !== []) {
      $query->where(function ($q) use ($statusFilter) {
        $q->whereIn('status_aktivnosti', $statusFilter);
        if (in_array('planirano', $statusFilter, true)) {
          $q->orWhereNull('status_aktivnosti')->orWhere('status_aktivnosti', '');
        }
      });
    }

    if ($labelFilter !== []) {
      $query->where(function ($q) use ($labelFilter) {
        foreach ($labelFilter as $label) {
          if ($label === '_normal') {
            $q->orWhere(function ($q2) {
              $q2->whereNull('label')->orWhere('label', '');
            });
          } else {
            $q->orWhere('label', $label);
          }
        }
      });
    }
  }

  private function normalizeActivityStatus(?string $raw): string
  {
    $st = strtolower(trim((string) $raw));
    if (in_array($st, ['planirano', 'u_toku', 'zavrseno', 'odlozeno'], true)) {
      return $st;
    }

    return 'planirano';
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
    $status = $this->normalizeActivityStatus($s->status_aktivnosti);
    $includeInSummary = $status !== 'odlozeno';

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

    $cumulative = match ($status) {
      'zavrseno' => ['pct' => 100.0, 'display' => 'Završena'],
      'odlozeno' => ['pct' => 0.0, 'display' => 'Odloženo'],
      'planirano' => ['pct' => 0.0, 'display' => '0%'],
      'u_toku' => $this->cumulativeRealPercent($realStart, $realEnd ?? $planEnd, null, null, $asOf, true),
      default => ['pct' => 0.0, 'display' => '0%'],
    };

    $bucketValues = [];
    foreach ($buckets as $bucket) {
      $bStart = Carbon::parse($bucket['start'])->startOfDay();
      $bEnd = Carbon::parse($bucket['end'])->endOfDay();
      $bucketValues[$bucket['key']] = $this->percentForBucket(
        $status,
        $bucket['type'],
        $realStart,
        $realEnd,
        $planStart,
        $planEnd,
        $bStart,
        $bEnd
      );
    }

    $reportPeriodPct = $status === 'planirano' || $status === 'odlozeno'
      ? 0.0
      : $this->incrementalPercent(
        $realStart,
        $realEnd,
        $planStart,
        $planEnd,
        $reportWeekStart,
        $reportWeekEnd,
        true,
        $status === 'u_toku'
      );

    $planNext15 = $this->incrementalPercent(
      $planStart,
      $planEnd,
      $planStart,
      $planEnd,
      Carbon::parse($buckets[1]['start'])->startOfDay(),
      Carbon::parse($buckets[1]['end'])->endOfDay(),
      false,
      false
    );
    $planNext30 = $this->incrementalPercent(
      $planStart,
      $planEnd,
      $planStart,
      $planEnd,
      Carbon::parse($buckets[1]['start'])->startOfDay(),
      Carbon::parse($buckets[2]['end'])->endOfDay(),
      false,
      false
    );

    if ($status === 'zavrseno') {
      $planNext15 = 0.0;
      $planNext30 = 0.0;
    }

    return [
      'id' => $s->id,
      'label' => $label,
      'grupa' => $grupa,
      'grupa_key' => $grupa,
      'vrsta' => $vrsta,
      'vrsta_key' => $vrsta,
      'is_dopunska' => (bool) $s->dopunska_ponuda,
      'status' => $status,
      'status_label' => ProjectWeeklyReportService::STATUS_OPTIONS[$status] ?? $status,
      'include_in_summary' => $includeInSummary,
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
  private function percentForBucket(
    string $status,
    string $bucketType,
    ?Carbon $realStart,
    ?Carbon $realEnd,
    ?Carbon $planStart,
    ?Carbon $planEnd,
    Carbon $bucketStart,
    Carbon $bucketEnd
  ): float {
    if ($bucketType === 'real') {
      if (in_array($status, ['planirano', 'odlozeno'], true)) {
        return 0.0;
      }

      return $this->incrementalPercent(
        $realStart,
        $realEnd,
        $planStart,
        $planEnd,
        $bucketStart,
        $bucketEnd,
        true,
        $status === 'u_toku'
      );
    }

    if ($status === 'zavrseno') {
      return 0.0;
    }

    return $this->incrementalPercent(
      $planStart,
      $planEnd,
      $planStart,
      $planEnd,
      $bucketStart,
      $bucketEnd,
      false,
      false
    );
  }

  private function cumulativeRealPercent(
    ?Carbon $realStart,
    ?Carbon $realEnd,
    ?Carbon $planStart,
    ?Carbon $planEnd,
    Carbon $asOf,
    bool $strictRealOnly = false
  ): array {
    [$start, $end] = $this->resolveRealRange($realStart, $realEnd, $planStart, $planEnd, $strictRealOnly);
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
    bool $useRealTimeline,
    bool $strictRealOnly = false
  ): float {
    if ($useRealTimeline) {
      [$start, $end] = $this->resolveRealRange($realStart, $realEnd, $planStart, $planEnd, $strictRealOnly);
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
    ?Carbon $planEnd,
    bool $strictRealOnly = false
  ): array {
    if ($strictRealOnly) {
      if ($realStart && $realEnd) {
        return [$realStart, $realEnd];
      }
      if ($realStart) {
        return [$realStart, $realStart->copy()->endOfDay()];
      }

      return [null, null];
    }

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

    $summaryRows = array_values(array_filter($rows, fn (array $r) => ! empty($r['include_in_summary'])));
    $totalWeight = array_sum(array_column($summaryRows, 'weight'));

    return [
      'cumulative_pct' => $this->weightedAvg($summaryRows, 'cumulative.pct', $totalWeight),
      'report_period_pct' => $this->weightedAvg($summaryRows, 'report_period_pct', $totalWeight),
      'plan_next_15_pct' => $this->weightedAvg($summaryRows, 'plan_next_15_pct', $totalWeight),
      'plan_next_30_pct' => $this->weightedAvg($summaryRows, 'plan_next_30_pct', $totalWeight),
      'stavki' => count($rows),
      'stavki_u_zbiru' => count($summaryRows),
      'iskljuceno_odlozeno' => count($rows) - count($summaryRows),
    ];
  }

  /**
   * @param  list<array<string, mixed>>  $rows
   */
  private function weightedAvg(array $rows, string $key, float $totalWeight): ?float
  {
    if ($totalWeight <= 0 || $rows === []) {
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

    return $this->attachCharts($table);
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

    if (preg_match('/odlož|odloz/i', $trim)) {
      return ['pct' => 0.0, 'display' => 'Odloženo'];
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

  /**
   * @param  array<string, mixed>  $table
   * @return array<string, mixed>
   */
  private function attachCharts(array $table): array
  {
    $table['charts'] = $this->buildCharts($table);

    return $table;
  }

  /**
   * @param  array<string, mixed>  $table
   * @return array<string, mixed>
   */
  private function buildCharts(array $table): array
  {
    $rows = array_values(array_filter(
      $table['rows'] ?? [],
      fn ($row) => is_array($row) && ! empty($row['include_in_summary'])
    ));
    $asOf = $this->chartDate($table['as_of_iso'] ?? null) ?? now()->endOfDay();

    return [
      'note' => 'Budžet je planirana vrednost radova. Realizacija je taj iznos puta procenat izvedenosti. Stavka bez iznosa ulazi sa težinom 1.',
      'categories' => $this->chartCategories($rows),
      'timeline' => $this->chartTimeline($rows, $asOf),
      'gauge' => $this->chartGauge($table['summary'] ?? [], $rows),
    ];
  }

  /**
   * @param  list<array<string, mixed>>  $rows
   * @return list<array{label: string, budget: float, realized: float}>
   */
  private function chartCategories(array $rows): array
  {
    $byLabel = [];
    foreach ($rows as $row) {
      $label = trim((string) ($row['grupa'] ?? ''));
      if ($label === '') {
        $label = 'Bez grupe';
      }
      $weight = max(0.0, (float) ($row['weight'] ?? 0));
      $pct = data_get($row, 'cumulative.pct');
      $pct = is_numeric($pct) ? (float) $pct : 0.0;
      if (! isset($byLabel[$label])) {
        $byLabel[$label] = ['budget' => 0.0, 'realized' => 0.0];
      }
      $byLabel[$label]['budget'] += $weight;
      $byLabel[$label]['realized'] += $weight * ($pct / 100);
    }

    $items = [];
    foreach ($byLabel as $label => $sums) {
      if ($sums['budget'] <= 0) {
        continue;
      }
      $items[] = [
        'label' => mb_strtoupper($label),
        'budget' => round($sums['budget'], 2),
        'realized' => round($sums['realized'], 2),
      ];
    }

    usort($items, fn (array $a, array $b) => $b['budget'] <=> $a['budget']);
    if (count($items) <= 8) {
      return $items;
    }

    $head = array_slice($items, 0, 7);
    $rest = array_slice($items, 7);
    $head[] = [
      'label' => 'OSTALO',
      'budget' => round(array_sum(array_column($rest, 'budget')), 2),
      'realized' => round(array_sum(array_column($rest, 'realized')), 2),
    ];

    return $head;
  }

  /**
   * @param  list<array<string, mixed>>  $rows
   * @return array{labels: list<string>, planned: list<float>, realized: list<float|null>}
   */
  private function chartTimeline(array $rows, Carbon $asOf): array
  {
    $empty = ['labels' => [], 'planned' => [], 'realized' => []];
    $bounds = [];
    foreach ($rows as $row) {
      foreach (['plan_od', 'plan_do', 'real_od', 'real_do'] as $key) {
        $date = $this->chartDate($row[$key] ?? null);
        if ($date) {
          $bounds[] = $date;
        }
      }
    }
    if ($bounds === []) {
      return $empty;
    }

    $start = collect($bounds)->min(fn (Carbon $d) => $d->copy()->startOfMonth()->timestamp);
    $end = collect($bounds)->max(fn (Carbon $d) => $d->copy()->startOfMonth()->timestamp);
    $cursor = Carbon::createFromTimestamp((int) $start)->startOfMonth();
    $last = Carbon::createFromTimestamp((int) $end)->startOfMonth();
    $span = 0;
    $probe = $cursor->copy();
    while ($probe->lt($last) && $span < 40) {
      $probe->addMonth();
      $span++;
    }
    if ($span > 17) {
      $cursor = $asOf->copy()->startOfMonth()->subMonths(5);
      $last = $cursor->copy()->addMonths(17);
    }

    $labels = [];
    $planned = [];
    $realized = [];
    $guard = 0;
    while ($cursor->lte($last) && $guard < 24) {
      $monthEnd = $cursor->copy()->endOfMonth();
      $labels[] = $this->chartMonthLabel($cursor);
      $planned[] = $this->weightedProgress($rows, $monthEnd, false, $asOf);
      if ($cursor->copy()->startOfMonth()->gt($asOf)) {
        $realized[] = null;
      } else {
        $point = $monthEnd->gt($asOf) ? $asOf->copy() : $monthEnd;
        $realized[] = $this->weightedProgress($rows, $point, true, $asOf);
      }
      $cursor->addMonth();
      $guard++;
    }

    return [
      'labels' => $labels,
      'planned' => $planned,
      'realized' => $realized,
    ];
  }

  /**
   * @param  list<array<string, mixed>>  $rows
   */
  private function weightedProgress(array $rows, Carbon $at, bool $real, Carbon $asOf): float
  {
    $weight = 0.0;
    $done = 0.0;
    foreach ($rows as $row) {
      $w = max(0.0, (float) ($row['weight'] ?? 0));
      if ($w <= 0) {
        continue;
      }
      $weight += $w;
      $done += $w * ($this->rowProgress($row, $at, $real, $asOf) / 100);
    }

    if ($weight <= 0) {
      return 0.0;
    }

    return round(min(100.0, ($done / $weight) * 100), 1);
  }

  /**
   * @param  array<string, mixed>  $row
   */
  private function rowProgress(array $row, Carbon $at, bool $real, Carbon $asOf): float
  {
    $status = (string) ($row['status'] ?? 'planirano');
    $planStart = $this->chartDate($row['plan_od'] ?? null);
    $planEnd = $this->chartDate($row['plan_do'] ?? null);
    $realStart = $this->chartDate($row['real_od'] ?? null);
    $realEnd = $this->chartDate($row['real_do'] ?? null);

    if (! $real) {
      return $this->spanProgress($planStart, $planEnd, $at);
    }

    if ($status === 'planirano') {
      return 0.0;
    }

    if ($status === 'zavrseno' && ! $realStart && ! $realEnd) {
      return $at->gte($asOf->copy()->startOfDay()) ? 100.0 : 0.0;
    }

    $end = $realEnd ?? $planEnd;
    if ($status === 'zavrseno' && $end && $at->gte($end->copy()->startOfDay())) {
      return 100.0;
    }

    return $this->spanProgress($realStart, $end, $at);
  }

  private function spanProgress(?Carbon $start, ?Carbon $end, Carbon $at): float
  {
    if (! $start || ! $end) {
      return 0.0;
    }
    $start = $start->copy()->startOfDay();
    $end = $end->copy()->endOfDay();
    if ($at->lt($start)) {
      return 0.0;
    }
    if ($at->gte($end)) {
      return 100.0;
    }
    $total = $this->inclusiveDays($start, $end);
    if ($total <= 0) {
      return 0.0;
    }
    $done = $this->inclusiveDays($start, $at->copy()->endOfDay());

    return min(100.0, round(($done / $total) * 100, 1));
  }

  /**
   * @param  array<string, mixed>  $summary
   * @param  list<array<string, mixed>>  $rows
   */
  private function chartGauge(array $summary, array $rows): ?float
  {
    if (! empty($summary['cumulative_pct_manual']) && is_numeric($summary['cumulative_pct'] ?? null)) {
      return (float) $summary['cumulative_pct'];
    }

    $weight = array_sum(array_map(fn (array $row) => (float) ($row['weight'] ?? 0), $rows));
    $avg = $this->weightedAvg($rows, 'cumulative.pct', (float) $weight);

    return $avg;
  }

  private function chartDate(mixed $value): ?Carbon
  {
    $text = trim((string) $value);
    if ($text === '') {
      return null;
    }
    try {
      if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
        return Carbon::parse($text)->startOfDay();
      }
      $parsed = Carbon::createFromFormat('d.m.Y', $text);

      return $parsed instanceof Carbon ? $parsed->startOfDay() : null;
    } catch (\Throwable) {
      return null;
    }
  }

  private function chartMonthLabel(Carbon $month): string
  {
    $names = ['JAN', 'FEB', 'MAR', 'APR', 'MAJ', 'JUN', 'JUL', 'AVG', 'SEP', 'OKT', 'NOV', 'DEC'];

    return $names[$month->month - 1].' '.$month->format('y');
  }

}
