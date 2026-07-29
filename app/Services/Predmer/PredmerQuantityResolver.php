<?php

namespace App\Services\Predmer;

class PredmerQuantityResolver
{
    private const TOLERANCE = 0.02;

    public function resolve(array $rows): array
    {
        return array_map(fn ($r) => $this->resolveRow($r), $rows);
    }

    private function resolveRow(array $row): array
    {
        $type = (string) ($row['row_type'] ?? 'stavka');
        $predmer = $this->float($row['kolicina_predmer'] ?? $row['kolicina'] ?? null);
        $cena = $this->float($row['cena'] ?? null);
        $ukupno = $this->float($row['vrednost_izlazna_ponuda'] ?? null);
        $row['kolicina_predmer'] = $predmer;
        $row['kolicina'] = $predmer;
        $row['kolicina_final'] = $predmer;
        $row['kolicina_status'] = 'ok';
        $row['kolicina_note'] = null;

        if ($type === 'grupa') {
            $row['kolicina_status'] = 'n_a_grupa';
            $row['kolicina_final'] = null;
            return $row;
        }

        $derived = ($cena > 0 && $ukupno > 0) ? round($ukupno / $cena, 4) : null;

        if ($predmer === null || $predmer === 0.0) {
            if ($derived > 0) {
                $row['kolicina'] = $row['kolicina_final'] = $derived;
                $row['kolicina_status'] = 'derived_from_total';
                $row['kolicina_note'] = 'Količina = ukupno / jedinična cena';
            } elseif ($type === 'stavka') {
                $row['kolicina_status'] = 'needs_ai';
                $row['kolicina_note'] = 'Nedostaje količina';
            }
            return $row;
        }

        if ($derived > 0 && abs($predmer - $derived) / max($predmer, $derived, 1e-9) > self::TOLERANCE) {
            $row['kolicina'] = $row['kolicina_final'] = $derived;
            $row['kolicina_status'] = 'corrected_from_total';
            $row['kolicina_note'] = "Predmer {$predmer} korigovano iz ukupno/cena ({$derived})";
        }
        return $row;
    }

    private function float(mixed $v): ?float
    {
        if ($v === null || $v === '' || ! is_numeric($v)) {
            return null;
        }
        $n = (float) $v;

        return (! is_finite($n) || abs($n) >= 1e14) ? null : $n;
    }
}
