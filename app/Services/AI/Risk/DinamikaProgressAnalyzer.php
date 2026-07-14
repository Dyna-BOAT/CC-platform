<?php

namespace App\Services\AI\Risk;

use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use App\Models\SituacijaIzlazna;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Agregira status pozicija iz dinamike za Risk Agent (kašnjenje + plaćanje).
 */
class DinamikaProgressAnalyzer
{
    /**
     * @return array{text: string, meta: array<string, mixed>}
     */
    public function analyze(Project $project): array
    {
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return [
                'text' => 'DINAMIKA NAPREDAK: tabela dinamika_izvodjenjas ne postoji.',
                'meta' => [],
            ];
        }

        $verzija = $this->resolveVerzija((int) $project->id);
        if ($verzija === null) {
            return [
                'text' => 'DINAMIKA NAPREDAK: nema stavki dinamike za projekat.',
                'meta' => [],
            ];
        }

        $query = DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->where('verzija_br', $verzija)
            ->where(function ($q) {
                $q->whereNull('opis_radova')
                    ->orWhere('opis_radova', 'not like', '(privremena stavka%');
            });

        $select = ['id', 'sifra', 'opis_radova', 'status_aktivnosti', 'pocetak_ir', 'kraj_ir', 'realni_pocetak', 'realni_kraj', 'status_verzije'];
        if (Schema::hasColumn('dinamika_izvodjenjas', 'planirana_vrednost_radova')) {
            $select[] = 'planirana_vrednost_radova';
        }

        $stavke = $query->get($select);
        $today = Carbon::today();

        $counts = [
            'zavrseno' => 0,
            'u_toku' => 0,
            'planirano' => 0,
            'odlozeno' => 0,
            'other' => 0,
        ];
        $valueTotal = 0.0;
        $valueDone = 0.0;
        $valueInProgress = 0.0;
        $timePlanSum = 0.0;
        $timePlanN = 0;
        $behind = [];

        foreach ($stavke as $s) {
            $st = $this->normalizeStatus($s->status_aktivnosti);
            $counts[$st] = ($counts[$st] ?? 0) + 1;

            $val = (float) ($s->planirana_vrednost_radova ?? 0);
            if ($val > 0) {
                $valueTotal += $val;
                if ($st === 'zavrseno') {
                    $valueDone += $val;
                } elseif ($st === 'u_toku') {
                    // grubo: pola vrednosti dok traje, ili po realnom vremenu
                    $valueInProgress += $val * $this->inProgressFraction($s, $today);
                }
            }

            $planPct = $this->plannedTimePercent($s, $today);
            if ($planPct !== null) {
                $timePlanSum += $planPct;
                $timePlanN++;
            }

            $end = $s->kraj_ir ? Carbon::parse($s->kraj_ir)->startOfDay() : null;
            if ($end && $end->lt($today) && $st !== 'zavrseno' && $st !== 'odlozeno') {
                $behind[] = [
                    'id' => (int) $s->id,
                    'sifra' => (string) ($s->sifra ?? ''),
                    'opis' => Str::limit((string) ($s->opis_radova ?? ''), 70),
                    'status' => $st,
                    'kraj_ir' => $end->format('Y-m-d'),
                    'dana_kasnjenja' => $end->diffInDays($today),
                    'vrednost' => $val,
                ];
            }
        }

        usort($behind, fn ($a, $b) => $b['dana_kasnjenja'] <=> $a['dana_kasnjenja']);

        $total = max(1, $stavke->count());
        $pctCountDone = round(100 * $counts['zavrseno'] / $total, 1);
        $pctCountActive = round(100 * ($counts['zavrseno'] + $counts['u_toku']) / $total, 1);
        $pctValueDone = $valueTotal > 0
            ? round(100 * ($valueDone + $valueInProgress) / $valueTotal, 1)
            : null;
        $pctValueFullyDone = $valueTotal > 0
            ? round(100 * $valueDone / $valueTotal, 1)
            : null;
        $pctTimePlan = $timePlanN > 0 ? round($timePlanSum / $timePlanN, 1) : null;

        $statusVerzije = (string) ($stavke->first()->status_verzije ?? '');

        $payment = $this->paymentComparison($project, $pctValueFullyDone ?? $pctCountDone);

        $gapSchedule = null;
        if ($pctTimePlan !== null) {
            $actual = $pctValueFullyDone ?? $pctCountDone;
            $gapSchedule = round($pctTimePlan - $actual, 1);
        }

        $meta = [
            'verzija_br' => $verzija,
            'status_verzije' => $statusVerzije,
            'total' => $stavke->count(),
            'counts' => $counts,
            'pct_zavrseno_count' => $pctCountDone,
            'pct_aktivno_count' => $pctCountActive,
            'pct_zavrseno_value' => $pctValueFullyDone,
            'pct_izvedeno_value_est' => $pctValueDone,
            'pct_plan_vreme' => $pctTimePlan,
            'gap_plan_minus_stvarno' => $gapSchedule,
            'behind_count' => count($behind),
            'payment' => $payment,
        ];

        $lines = [];
        $lines[] = sprintf(
            'DINAMIKA NAPREDAK (verzija %d, status_verzije=%s, datum=%s):',
            $verzija,
            $statusVerzije !== '' ? $statusVerzije : '?',
            $today->toDateString()
        );
        $lines[] = sprintf(
            '- Pozicija ukupno: %d | završeno: %d (%.1f%%) | u toku: %d | planirano: %d | odloženo: %d | ostalo: %d',
            $stavke->count(),
            $counts['zavrseno'],
            $pctCountDone,
            $counts['u_toku'],
            $counts['planirano'],
            $counts['odlozeno'],
            $counts['other']
        );

        if ($pctValueFullyDone !== null) {
            $lines[] = sprintf(
                '- Po planiranoj vrednosti: potpuno završeno %.1f%% | procena sa u_toku %.1f%% (od ukupno %.2f)',
                $pctValueFullyDone,
                $pctValueDone ?? 0,
                $valueTotal
            );
        }

        if ($pctTimePlan !== null) {
            $lines[] = sprintf(
                '- Očekivani vremenski napredak po planu IR (prosek pozicija): %.1f%%',
                $pctTimePlan
            );
            if ($gapSchedule !== null) {
                if ($gapSchedule > 5) {
                    $lines[] = sprintf(
                        '- SIGNAL KAŠNJENJA: plan %.1f%% vs stvarno završeno %.1f%% → zaostatak ~%.1f pp (uzmi u obzir za delay rizik)',
                        $pctTimePlan,
                        $pctValueFullyDone ?? $pctCountDone,
                        $gapSchedule
                    );
                } elseif ($gapSchedule < -5) {
                    $lines[] = sprintf(
                        '- Napredak ispred plana (~%.1f pp) — smanji verovatnoću delay rizika ako nema drugih signala',
                        abs($gapSchedule)
                    );
                } else {
                    $lines[] = '- Napredak otprilike u skladu sa planom (±5 pp).';
                }
            }
        }

        $lines[] = sprintf(
            '- Pozicije sa proteklim kraj_ir a nisu završene: %d',
            count($behind)
        );
        foreach (array_slice($behind, 0, 12) as $b) {
            $lines[] = sprintf(
                '  • #%d [%s] %s | status=%s | kraj_ir=%s | kasni %d d | vrednost=%s',
                $b['id'],
                $b['sifra'],
                $b['opis'],
                $b['status'],
                $b['kraj_ir'],
                $b['dana_kasnjenja'],
                $b['vrednost'] > 0 ? number_format($b['vrednost'], 2, ',', '.') : '—'
            );
        }

        if ($payment['text'] !== '') {
            $lines[] = $payment['text'];
        }

        $lines[] = 'Uputstvo modelu: za delay i financial/payment rizike OBAVEZNO koristi ove brojke (ne izmišljaj % napretka).';

        return [
            'text' => implode("\n", $lines),
            'meta' => $meta,
        ];
    }

    private function resolveVerzija(int $projectId): ?int
    {
        $confirmed = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('status_verzije', 'confirmed')
            ->max('verzija_br');

        if ($confirmed) {
            return (int) $confirmed;
        }

        $any = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->max('verzija_br');

        return $any ? (int) $any : null;
    }

    private function normalizeStatus(?string $raw): string
    {
        $st = mb_strtolower(trim((string) $raw));
        if ($st === '' || $st === 'null') {
            return 'planirano';
        }
        if (in_array($st, ['zavrseno', 'završeno', 'completed', 'done'], true) || str_contains($st, 'zavr')) {
            return 'zavrseno';
        }
        if (in_array($st, ['u_toku', 'u toku', 'aktivan', 'active'], true) || str_contains($st, 'toku')) {
            return 'u_toku';
        }
        if (in_array($st, ['odlozeno', 'odloženo', 'paused'], true) || str_contains($st, 'odlo')) {
            return 'odlozeno';
        }
        if (in_array($st, ['planirano', 'planned'], true)) {
            return 'planirano';
        }

        return 'other';
    }

    private function plannedTimePercent(DinamikaIzvodjenja $s, Carbon $today): ?float
    {
        if (! $s->pocetak_ir || ! $s->kraj_ir) {
            return null;
        }
        $start = Carbon::parse($s->pocetak_ir)->startOfDay();
        $end = Carbon::parse($s->kraj_ir)->startOfDay();
        if ($end->lt($start)) {
            return null;
        }
        if ($today->lt($start)) {
            return 0.0;
        }
        if ($today->gte($end)) {
            return 100.0;
        }
        $span = max(1, $start->diffInDays($end));

        return round(100 * $start->diffInDays($today) / $span, 1);
    }

    private function inProgressFraction(DinamikaIzvodjenja $s, Carbon $today): float
    {
        $startRaw = $s->realni_pocetak ?: $s->pocetak_ir;
        $endRaw = $s->realni_kraj ?: $s->kraj_ir;
        if (! $startRaw || ! $endRaw) {
            return 0.5;
        }

        $start = Carbon::parse($startRaw)->startOfDay();
        $end = Carbon::parse($endRaw)->startOfDay();
        if ($end->lt($start)) {
            return 0.5;
        }
        if ($today->lt($start)) {
            return 0.1;
        }
        if ($today->gte($end)) {
            return 0.95;
        }
        $span = max(1, $start->diffInDays($end));
        $pct = 100 * $start->diffInDays($today) / $span;

        return min(0.95, max(0.1, $pct / 100));
    }

    /**
     * @return array{text: string, situacija_pct: ?float, dinamika_pct: float, gap: ?float}
     */
    private function paymentComparison(Project $project, float $dinamikaPct): array
    {
        $empty = [
            'text' => '',
            'situacija_pct' => null,
            'dinamika_pct' => $dinamikaPct,
            'gap' => null,
        ];

        if (! Schema::hasTable('situacija_izlazna')
            || ! Schema::hasColumn('situacija_izlazna', 'procenat_izvedenih_radova')) {
            $empty['text'] = sprintf(
                '- PLAĆANJE: nema situacija_izlazna.%% — koristi dinamiku završeno=%.1f%% kao proxy za rizik naplate/avansa.',
                $dinamikaPct
            );

            return $empty;
        }

        $latest = SituacijaIzlazna::query()
            ->where('project_id', $project->id)
            ->whereNotNull('procenat_izvedenih_radova')
            ->orderByDesc('id')
            ->first(['id', 'procenat_izvedenih_radova', 'naziv', 'tip', 'datum']);

        if (! $latest) {
            $empty['text'] = sprintf(
                '- PLAĆANJE: nema izlazne situacije sa %%. Dinamika završeno=%.1f%% — rizik da naplata/avans ne prati izvedeno.',
                $dinamikaPct
            );

            return $empty;
        }

        $sitPct = (float) $latest->procenat_izvedenih_radova;
        $gap = round($dinamikaPct - $sitPct, 1);
        $label = trim((string) ($latest->naziv ?: $latest->tip ?: '')).' #'.$latest->id;

        $msg = sprintf(
            '- PLAĆANJE: dinamika završeno≈%.1f%% vs poslednja izlazna situacija (%s) = %.1f%% (razlika %.1f pp).',
            $dinamikaPct,
            $label,
            $sitPct,
            $gap
        );

        if ($gap > 10) {
            $msg .= ' SIGNAL: izvedeno na dinamici znatno ispred % na situaciji → rizik kašnjenja naplate / cashflow.';
        } elseif ($gap < -10) {
            $msg .= ' SIGNAL: situacija % ispred dinamike završeno → proveri usklađenost obračuna.';
        }

        return [
            'text' => $msg,
            'situacija_pct' => $sitPct,
            'dinamika_pct' => $dinamikaPct,
            'gap' => $gap,
        ];
    }
}
