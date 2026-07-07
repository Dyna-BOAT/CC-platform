<?php

namespace App\Http\Controllers;

use App\Models\AccountMapping;
use App\Models\Konto;
use App\Models\Project;
use App\Support\PsitKontoStavkaArtikalSql;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class FinanceController extends Controller
{
    /**
     * Grupe iz formule za I. Prihodi od prodaje robe (bez sintetike 60 — ona je samo naslov grupe).
     */
    private function bilansUspehaPrihodiRobeExpr(): string
    {
        return '600+602+604+601+603+605';
    }

    /**
     * Grupe iz formule za II. Prihodi od prodaje proizvoda i usluga (bez sintetike 61).
     */
    private function bilansUspehaPrihodiProizvodaExpr(): string
    {
        return '610+612+614+611+613+615';
    }

    /**
     * A. POSLOVNI PRIHODI — zbir samo eksplicitnih grupa iz formule (bez 60 i 61).
     */
    private function bilansUspehaPoslovniPrihodiExpr(): string
    {
        return $this->bilansUspehaPrihodiRobeExpr()
            . '+' . $this->bilansUspehaPrihodiProizvodaExpr()
            . '+62+630+631+64+65+68';
    }

    /**
     * III. Troškovi zarada — 520 + 521 + ostala trocifrena 52* (prefiks 52 u agregaciji).
     */
    private function bilansUspehaTroskoviZaradaExpr(): string
    {
        return '520+521+52_ostalo';
    }

    /**
     * B. POSLOVNI RASHODI — 52 je zbir zarada (bez duplog 520/521 u formuli).
     */
    private function bilansUspehaPoslovniRashodiExpr(): string
    {
        return '50+51+52+540+58+53+54+55';
    }

    /**
     * V. Poslovni dobitak — eval: (prihodi)-(rashodi); prikaz: prihodi−rashodi.
     */
    private function bilansUspehaPoslovniDobitakExpr(): string
    {
        return '(' . $this->bilansUspehaPoslovniPrihodiExpr() . ')-(' . $this->bilansUspehaPoslovniRashodiExpr() . ')';
    }

    /**
     * Prikaz formule sa zagradama (eval i dalje koristi isti izraz sa ASCII minus u zagradama).
     */
    private function bilansUspehaParenSubtractLabel(string $minuend, string $subtrahend): string
    {
        return '(' . $minuend . ')−(' . $subtrahend . ')';
    }

    private function bilansUspehaPoslovniDobitakLabel(): string
    {
        return $this->bilansUspehaParenSubtractLabel(
            $this->bilansUspehaPoslovniPrihodiExpr(),
            $this->bilansUspehaPoslovniRashodiExpr()
        );
    }

    private function bilansUspehaFinDobitakLabel(): string
    {
        return $this->bilansUspehaParenSubtractLabel(
            $this->bilansUspehaFinansijskiPrihodiExpr(),
            $this->bilansUspehaFinansijskiRashodiExpr()
        );
    }

    private function bilansUspehaDobitakPreOporezivanjaLabel(string $finPrihodi, string $finRashodi, string $poslovniPrihodi, string $poslovniRashodi): string
    {
        $p = '67+(' . $finPrihodi . ')+(' . $poslovniPrihodi . ')';
        $r = '57+(' . $finRashodi . ')+(' . $poslovniRashodi . ')';

        return '(' . $p . ')−(' . $r . ')';
    }

    private function bilansUspehaFinansijskiPrihodiExpr(): string
    {
        return '660+661+662+663+664+665+669';
    }

    /**
     * Đ. Finansijski rashodi — zbir po periodu.
     */
    private function bilansUspehaFinansijskiRashodiExpr(): string
    {
        return '560+561+562+563+564+565+569';
    }

    /**
     * Sintetička konta — zbir podgrupa iz formule (60/61 eksplicitne grupe; 52 = 520+521+ostalo do 3 cifre).
     *
     * @return array<string, string> parent => child expr
     */
    private function bilansUspehaRollupParents(): array
    {
        return [
            '60' => $this->bilansUspehaPrihodiRobeExpr(),
            '61' => $this->bilansUspehaPrihodiProizvodaExpr(),
            '52' => $this->bilansUspehaTroskoviZaradaExpr(),
        ];
    }

    /**
     * Ne agregirati raw FIN po sintetici 60/61 — vrednost = zbir dece iz formule.
     *
     * @return array<int, string>
     */
    private function bilansUspehaRollupOnlyPrefixes(): array
    {
        return ['60', '61'];
    }

    private function bilansUspehaStructure(): array
    {
        $poslovniPrihodi = $this->bilansUspehaPoslovniPrihodiExpr();
        $poslovniRashodi = $this->bilansUspehaPoslovniRashodiExpr();
        $finPrihodi = $this->bilansUspehaFinansijskiPrihodiExpr();
        $finRashodi = $this->bilansUspehaFinansijskiRashodiExpr();

        // Order matters; this mirrors the user-provided statement layout.
        return [
            ['group' => $poslovniPrihodi, 'pos' => 'A. POSLOVNI PRIHODI', 'type' => 'section', 'kind' => 'prihod'],
            ['group' => '60', 'konta' => $this->bilansUspehaPrihodiRobeExpr(), 'pos' => 'I. Prihodi od prodaje robe', 'kind' => 'prihod'],
            ['group' => '600,602,604', 'pos' => '1. Domaće tržište', 'kind' => 'prihod'],
            ['group' => '601,603,605', 'pos' => '2. Inostrano tržište', 'kind' => 'prihod'],
            ['group' => '61', 'konta' => $this->bilansUspehaPrihodiProizvodaExpr(), 'pos' => 'II. Prihodi od prodaje proizvoda i usluga', 'kind' => 'prihod'],
            ['group' => '610,612,614', 'pos' => '1. Domaće tržište', 'kind' => 'prihod'],
            ['group' => '611,613,615', 'pos' => '2. Inostrano tržište', 'kind' => 'prihod'],
            ['group' => '62', 'pos' => 'III. Aktiviranje učinaka', 'kind' => 'prihod'],
            ['group' => '630', 'pos' => 'IV. Povećanje vrednosti zaliha', 'kind' => 'prihod'],
            ['group' => '631', 'pos' => 'V. Smanjenje vrednosti zaliha', 'kind' => 'prihod'],
            ['group' => '64,65', 'pos' => 'VI. Ostali poslovni prihodi', 'kind' => 'prihod'],
            ['group' => '68', 'pos' => 'VII. Usklađivanje vrednosti imovine', 'kind' => 'prihod'],

            ['group' => $poslovniRashodi, 'pos' => 'B. POSLOVNI RASHODI', 'type' => 'section', 'kind' => 'rashod'],
            ['group' => '50', 'pos' => 'I. Nabavna vrednost prodate robe', 'kind' => 'rashod'],
            ['group' => '51', 'pos' => 'II. Troškovi materijala', 'kind' => 'rashod'],
            ['group' => '52', 'konta' => '520,521,52', 'pos' => 'III. Troškovi zarada', 'kind' => 'rashod'],
            ['group' => '520', 'pos' => '1. Zarade', 'kind' => 'rashod'],
            ['group' => '521', 'pos' => '2. Porezi i doprinosi', 'kind' => 'rashod'],
            ['group' => '52 ostalo', 'konta' => '52', 'pos' => '3. Ostali lični rashodi', 'kind' => 'rashod'],
            ['group' => '540', 'pos' => 'IV. Amortizacija', 'kind' => 'rashod'],
            ['group' => '58', 'pos' => 'V. Usklađivanje vrednosti', 'kind' => 'rashod'],
            ['group' => '53', 'pos' => 'VI. Proizvodne usluge', 'kind' => 'rashod'],
            ['group' => '54', 'pos' => 'VII. Rezervisanja', 'kind' => 'rashod'],
            ['group' => '55', 'pos' => 'VIII. Nematerijalni troškovi', 'kind' => 'rashod'],

            [
                'group' => $this->bilansUspehaPoslovniDobitakExpr(),
                'group_label' => $this->bilansUspehaPoslovniDobitakLabel(),
                'pos' => 'V. Poslovni dobitak',
                'type' => 'calc',
                'kind' => 'calc',
            ],

            ['group' => $finPrihodi, 'pos' => 'D. Finansijski prihodi', 'type' => 'section', 'kind' => 'prihod'],
            ['group' => '660,661', 'pos' => 'I. Povezana lica', 'kind' => 'prihod'],
            ['group' => '662', 'pos' => 'II. Kamate', 'kind' => 'prihod'],
            ['group' => '663,664', 'pos' => 'III. Kursne razlike (pozitivne)', 'kind' => 'prihod'],
            ['group' => '665,669', 'pos' => 'IV. Ostali finansijski prihodi', 'kind' => 'prihod'],

            ['group' => $finRashodi, 'pos' => 'Đ. Finansijski rashodi', 'type' => 'section', 'kind' => 'rashod'],
            ['group' => '560,561', 'pos' => 'I. Povezana lica', 'kind' => 'rashod'],
            ['group' => '562', 'pos' => 'II. Kamate', 'kind' => 'rashod'],
            ['group' => '563,564', 'pos' => 'III. Kursne razlike (negativne)', 'kind' => 'rashod'],
            ['group' => '565,569', 'pos' => 'IV. Ostali finansijski rashodi', 'kind' => 'rashod'],

            [
                'group' => '(' . $finPrihodi . ')-(' . $finRashodi . ')',
                'group_label' => $this->bilansUspehaFinDobitakLabel(),
                'pos' => 'E. Dobitak iz finansiranja',
                'type' => 'calc',
                'kind' => 'calc',
            ],

            ['group' => '683,685,686', 'pos' => 'Z. Prihodi od usklađivanja finansijske imovine', 'kind' => 'prihod'],
            ['group' => '583,585,586', 'pos' => 'I. Rashodi od usklađivanja finansijske imovine', 'kind' => 'rashod'],
            ['group' => '67', 'pos' => 'J. Ostali prihodi', 'kind' => 'prihod'],
            ['group' => '57', 'pos' => 'K. Ostali rashodi', 'kind' => 'rashod'],

            ['group' => '67+(' . $finPrihodi . ')+(' . $poslovniPrihodi . ')', 'pos' => 'L. Ukupni prihodi', 'type' => 'calc', 'kind' => 'prihod'],
            ['group' => '57+(' . $finRashodi . ')+(' . $poslovniRashodi . ')', 'pos' => 'Lj. Ukupni rashodi', 'type' => 'calc', 'kind' => 'rashod'],
            [
                'group' => '(67+(' . $finPrihodi . ')+(' . $poslovniPrihodi . '))-(57+(' . $finRashodi . ')+(' . $poslovniRashodi . '))',
                'group_label' => $this->bilansUspehaDobitakPreOporezivanjaLabel($finPrihodi, $finRashodi, $poslovniPrihodi, $poslovniRashodi),
                'pos' => 'M. Dobitak pre oporezivanja',
                'type' => 'calc',
                'kind' => 'calc',
            ],

            ['group' => '721', 'pos' => 'I. Poreski rashod perioda', 'kind' => 'rashod'],
            ['group' => '722 dug', 'pos' => 'II. Odloženi poreski rashodi', 'kind' => 'rashod'],
            ['group' => '722 pot', 'pos' => 'III. Odloženi poreski prihodi', 'kind' => 'prihod'],
            ['group' => '723', 'pos' => 'T. Lična primanja poslodavca', 'kind' => 'rashod'],

            ['group' => '(67+(' . $finPrihodi . ')+(' . $poslovniPrihodi . '))-(57+(' . $finRashodi . ')+(' . $poslovniRashodi . '))-721-722dug+722pot-723', 'pos' => 'Ć. Neto dobitak', 'type' => 'calc', 'kind' => 'calc'],
            ['group' => '', 'pos' => 'U. Neto gubitak', 'type' => 'calc', 'kind' => 'calc'],
        ];
    }

    /**
     * Bilans stanja — isti format kao bilansUspehaStructure().
     * Kind: 'aktiva' (saldo duguje-potražuje) | 'pasiva' (potražuje-duguje) | 'calc'/'section'.
     */
    private function bilansStanjaStructure(): array
    {
        return [
            // AKTIVA
            ['group' => '01+02+04+05+288', 'pos' => 'A. STALNA IMOVINA', 'type' => 'section', 'kind' => 'aktiva'],
            ['group' => '01', 'pos' => 'I. Nematerijalna imovina', 'kind' => 'aktiva'],
            ['group' => '02', 'pos' => 'II. Nekretnine, postrojenja i oprema', 'kind' => 'aktiva'],
            ['group' => '04,05', 'pos' => 'III. Dugoročni finansijski plasmani i potraživanja', 'kind' => 'aktiva'],
            ['group' => '288', 'pos' => 'IV. Odložena poreska sredstva', 'kind' => 'aktiva'],

            ['group' => '1+20+21+22+23+24+27+28', 'pos' => 'B. OBRTNA IMOVINA', 'type' => 'section', 'kind' => 'aktiva'],
            ['group' => '1', 'pos' => 'I. Zalihe (Klasa 1)', 'kind' => 'aktiva'],
            ['group' => '20', 'pos' => 'II. Potraživanja po osnovu prodaje', 'kind' => 'aktiva'],
            ['group' => '21,22,27', 'pos' => 'III. Ostala kratkoročna potraživanja', 'kind' => 'aktiva'],
            ['group' => '23', 'pos' => 'IV. Kratkoročni finansijski plasmani', 'kind' => 'aktiva'],
            ['group' => '24', 'pos' => 'V. Gotovina i ekvivalenti', 'kind' => 'aktiva'],
            ['group' => '28', 'pos' => 'VI. Aktivna vremenska razgraničenja', 'kind' => 'aktiva'],

            ['group' => '01+02+04+05+288+1+20+21+22+23+24+27+28', 'pos' => 'V. UKUPNO AKTIVA', 'type' => 'calc', 'kind' => 'calc'],

            // PASIVA
            ['group' => '30+331+332+333+334+335+336+337+34', 'pos' => 'G. KAPITAL', 'type' => 'section', 'kind' => 'pasiva'],
            ['group' => '30', 'pos' => 'I. Osnovni kapital', 'kind' => 'pasiva'],
            ['group' => '331+332+333+334+335+336+337', 'pos' => 'II. Nerealizovani gubici', 'kind' => 'pasiva'],
            ['group' => '34', 'pos' => 'III. Neraspoređeni dobitak', 'kind' => 'pasiva'],

            ['group' => '40+41', 'pos' => 'D. DUGOROČNA REZERVISANJA I OBAVEZE', 'type' => 'section', 'kind' => 'pasiva'],
            ['group' => '40', 'pos' => 'I. Dugoročna rezervisanja', 'kind' => 'pasiva'],
            ['group' => '41', 'pos' => 'II. Dugoročne obaveze', 'kind' => 'pasiva'],

            ['group' => '42+43+44+45+46+47+48+49', 'pos' => 'Đ. KRATKOROČNE OBAVEZE', 'type' => 'section', 'kind' => 'pasiva'],
            ['group' => '42', 'pos' => 'I. Kratkoročne finansijske obaveze', 'kind' => 'pasiva'],
            ['group' => '430', 'pos' => 'II. Primljeni avansi, depoziti i kaucije', 'kind' => 'pasiva'],
            ['group' => '43', 'pos' => 'III. Obaveze iz poslovanja', 'kind' => 'pasiva'],
            ['group' => '44+45+46+47+48', 'pos' => 'IV. Ostale kratkoročne obaveze', 'kind' => 'pasiva'],
            ['group' => '49', 'pos' => 'V. Pasivna vremenska razgraničenja', 'kind' => 'pasiva'],

            ['group' => '30+331+332+333+334+335+336+337+34+40+41+42+43+44+45+46+47+48+49', 'pos' => 'E. UKUPNO PASIVA', 'type' => 'calc', 'kind' => 'calc'],
        ];
    }

    private function bilansYearsForPeriods(Request $request): array
    {
        // Up to 4 periods (A-D). Defaults: current year and previous 3.
        $y = (int) now()->format('Y');
        $a = (int) ($request->query('period_a', $y));
        $b = (int) ($request->query('period_b', $a - 1));
        $c = (int) ($request->query('period_c', $b - 1));
        $d = (int) ($request->query('period_d', $c - 1));
        return [$a, $b, $c, $d];
    }

    /**
     * Extract MM-DD from an input date string. The year is intentionally ignored
     * because Datum od/do apply as a window within each period's own year.
     */
    private function monthDayFromDate(?string $d): ?string
    {
        if (empty($d)) return null;
        try {
            return \Carbon\Carbon::parse($d)->format('m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Builds a per-year SQL condition (used inside SUM(CASE WHEN ...)) honoring
     * the entered Datum od / Datum do as a MM-DD window within $year.
     * Returns a string like:
     *   "n.datum >= '2026-05-01' AND n.datum <= '2026-10-31'"
     * or, if no MM-DD bounds, falls back to a year filter:
     *   "YEAR(n.datum) = 2026"
     *
     * $mdFrom / $mdTo must be either null or strings matching /^\d{2}-\d{2}$/.
     */
    private function bilansPeriodCondition(int $year, ?string $mdFrom, ?string $mdTo): string
    {
        $year = (int) $year;
        $hasFrom = $mdFrom !== null && preg_match('/^\d{2}-\d{2}$/', $mdFrom);
        $hasTo   = $mdTo !== null && preg_match('/^\d{2}-\d{2}$/', $mdTo);
        if (!$hasFrom && !$hasTo) {
            return "YEAR(n.datum) = {$year}";
        }
        $start = $hasFrom ? "{$year}-{$mdFrom}" : "{$year}-01-01";
        $end   = $hasTo   ? "{$year}-{$mdTo}"   : "{$year}-12-31";
        // CAST to DATE so comparison works even if n.datum is DATETIME (avoids
        // dropping rows whose time component > 00:00:00 on the upper bound day).
        return "CAST(n.datum AS DATE) >= '{$start}' AND CAST(n.datum AS DATE) <= '{$end}'";
    }

    private function tokenizeExpr(string $expr): array
    {
        $s = trim($expr);
        if ($s === '') return [];
        // normalize: remove spaces, but keep keywords by converting them to markers
        $s = str_replace([' ', "\t", "\n", "\r"], '', $s);
        $s = str_replace(['ostalo'], ['_ostalo'], $s);
        $s = str_replace(['dug', 'pot'], ['_dug', '_pot'], $s);
        // allow commas as separators -> treat as plus
        $s = str_replace(',', '+', $s);

        preg_match_all('/\\d+_ostalo|\\d+_dug|\\d+_pot|\\d+|[\\+\\-\\(\\)]/u', $s, $m);
        return $m[0] ?? [];
    }

    private function evalExpr(array $tokens, array $saldoByKey): float
    {
        // Shunting-yard to RPN, then eval. Operators: +, -, parentheses.
        $out = [];
        $ops = [];
        $prec = ['+' => 1, '-' => 1];

        foreach ($tokens as $t) {
            if (preg_match('/^\\d+(_ostalo|_dug|_pot)?$/', $t)) {
                $out[] = $t;
                continue;
            }
            if ($t === '+' || $t === '-') {
                while (!empty($ops)) {
                    $top = end($ops);
                    if ($top === '(') break;
                    if (($prec[$top] ?? 0) >= ($prec[$t] ?? 0)) {
                        $out[] = array_pop($ops);
                    } else break;
                }
                $ops[] = $t;
                continue;
            }
            if ($t === '(') { $ops[] = $t; continue; }
            if ($t === ')') {
                while (!empty($ops) && end($ops) !== '(') {
                    $out[] = array_pop($ops);
                }
                if (!empty($ops) && end($ops) === '(') array_pop($ops);
                continue;
            }
        }
        while (!empty($ops)) $out[] = array_pop($ops);

        $stack = [];
        foreach ($out as $t) {
            if ($t === '+' || $t === '-') {
                $b = array_pop($stack) ?? 0.0;
                $a = array_pop($stack) ?? 0.0;
                $stack[] = $t === '+' ? ($a + $b) : ($a - $b);
            } else {
                $stack[] = (float) ($saldoByKey[$t] ?? 0.0);
            }
        }
        return (float) (array_pop($stack) ?? 0.0);
    }

    private function buildComponentMapsForYear(array $years, int $year, array $basePrefixes, array $dugBy, array $potBy): array
    {
        $dugMap = [];
        $potMap = [];
        foreach ($basePrefixes as $p) {
            $dugMap[$p] = (float) ($dugBy[$p][$year] ?? 0);
            $potMap[$p] = (float) ($potBy[$p][$year] ?? 0);
        }

        // Posle longest-prefix dodele, 52 = samo ostalo (konta 52* koja nisu 520/521).
        $dugMap['52_ostalo'] = (float) ($dugMap['52'] ?? 0);
        $potMap['52_ostalo'] = (float) ($potMap['52'] ?? 0);

        // 722 dug / pot split (positive components)
        $dugMap['722_dug'] = (float) ($dugBy['722'][$year] ?? 0);
        $potMap['722_dug'] = 0.0;
        $dugMap['722_pot'] = 0.0;
        $potMap['722_pot'] = (float) ($potBy['722'][$year] ?? 0);

        // Also support concatenated tokens (from your examples)
        $dugMap['722dug'] = $dugMap['722_dug'];
        $potMap['722dug'] = $potMap['722_dug'];
        $dugMap['722pot'] = $dugMap['722_pot'];
        $potMap['722pot'] = $potMap['722_pot'];

        foreach ($this->bilansUspehaRollupParents() as $parent => $childExpr) {
            $dugMap[$parent] = 0.0;
            $potMap[$parent] = 0.0;
            foreach ($this->tokenizeExpr($childExpr) as $t) {
                if (! preg_match('/^\\d+(_ostalo|_dug|_pot)?$/', $t)) {
                    continue;
                }
                $dugMap[$parent] += (float) ($dugMap[$t] ?? 0);
                $potMap[$parent] += (float) ($potMap[$t] ?? 0);
            }
        }

        return [$dugMap, $potMap];
    }

    /**
     * Za jedan token izraza u Bilansu uspeha: pozitivan doprinos "na stranu prihoda" ako je pot−dug,
     * za rashod ako je dug−pot (tipičan knjigovodstveni saldo za P&L stavke).
     */
    private function bilansUspehaSignedAmountForExprKey(string $key, float $dug, float $pot): float
    {
        if ($key === '722_dug' || $key === '722dug') {
            return $dug - $pot;
        }
        if ($key === '722_pot' || $key === '722pot') {
            return $pot - $dug;
        }
        if (str_contains($key, '_ostalo')) {
            return $dug - $pot;
        }

        if (!preg_match('/^(\\d+)/', $key, $m)) {
            return $dug - $pot;
        }
        $n = (int) $m[1];

        if ($n === 721 || $n === 723) {
            return $dug - $pot;
        }

        if ($n >= 60 && $n < 70) {
            return $pot - $dug;
        }
        if ($n >= 600 && $n <= 699) {
            return $pot - $dug;
        }
        if ($n >= 50 && $n < 60) {
            return $dug - $pot;
        }
        if ($n >= 500 && $n <= 599) {
            return $dug - $pot;
        }

        return $dug - $pot;
    }

    /**
     * @param array<string, float> $dugMap
     * @param array<string, float> $potMap
     * @return array<string, float>
     */
    private function bilansUspehaSignedExprMap(array $dugMap, array $potMap): array
    {
        $keys = array_unique(array_merge(array_keys($dugMap), array_keys($potMap)));
        $out = [];
        foreach ($keys as $k) {
            $d = (float) ($dugMap[$k] ?? 0.0);
            $p = (float) ($potMap[$k] ?? 0.0);
            $out[$k] = $this->bilansUspehaSignedAmountForExprKey((string) $k, $d, $p);
        }

        return $out;
    }

    /**
     * Helper: parse account_group string into konto prefixes.
     * Examples:
     * - "64,65" => ["64","65"]
     * - "28 (deo)" => ["28"]
     * - "331–337" => ["331","337"] (treated as two prefixes)
     */
    private function parseAccountGroupPrefixes(?string $accountGroup): array
    {
        $raw = trim((string) $accountGroup);
        if ($raw === '') return [];

        $parts = array_filter(array_map('trim', preg_split('/[,\\/]+/', $raw) ?: []));
        $out = [];
        foreach ($parts as $p) {
            // allow ranges like 331–337 (en dash)
            if (preg_match('/^\\s*([0-9]+)\\s*[\\-–]\\s*([0-9]+)\\s*$/u', $p, $m)) {
                $a = $m[1];
                $b = $m[2];
                if ($a !== '') $out[] = $a;
                if ($b !== '') $out[] = $b;
                continue;
            }
            $digits = preg_replace('/[^0-9]/', '', $p);
            if ($digits !== null && $digits !== '') {
                $out[] = $digits;
            }
        }
        $out = array_values(array_unique($out));
        usort($out, fn ($a, $b) => strlen($b) <=> strlen($a)); // longer first
        return $out;
    }

    /**
     * Legacy AccountMapping-based builder, kept temporarily in case external callers reference it.
     */
    private function buildBilansTable(string $reportType, Request $request): array
    {
        $filters = $request->validate([
            'datum_od' => 'nullable|date',
            'datum_do' => 'nullable|date',
            'status' => 'nullable|string|max:50',
            'tip' => 'nullable|string|max:50',
            'partner' => 'nullable|string|max:120',
            'pib' => 'nullable|string|max:30',
            'broj_naloga' => 'nullable|string|max:60',
            'oj' => 'nullable|string|max:120',
            'opis' => 'nullable|string|max:200',
            'period_a' => 'nullable|integer|min:2000|max:2100',
            'period_b' => 'nullable|integer|min:2000|max:2100',
            'period_c' => 'nullable|integer|min:2000|max:2100',
            'period_d' => 'nullable|integer|min:2000|max:2100',
        ]);

        // Datum od / Datum do are interpreted as a MM-DD window inside each period's own year.
        $mdFrom = $this->monthDayFromDate($filters['datum_od'] ?? null);
        $mdTo   = $this->monthDayFromDate($filters['datum_do'] ?? null);

        // Periods A/B/C/D
        $years = $this->bilansYearsForPeriods($request);

        // Load mapping rows
        $mappings = collect();
        if (Schema::hasTable('account_mappings')) {
            $q = AccountMapping::query()->orderBy('aop_code');
            if (Schema::hasColumn('account_mappings', 'report_type')) {
                $q->where('report_type', $reportType);
            } else {
                // Fallback: derive by AOP list (only for bilans_uspeha); for bilans_stanja show all remaining.
                $bilansUspehaAops = [
                    '1002', '1005', '1011', '1014', '1015', '1016', '1022', '1024', '1028', '1030',
                    '1034', '1035', '1041', '1042',
                ];
                if ($reportType === 'bilans_uspeha') {
                    $q->whereIn('aop_code', $bilansUspehaAops);
                } else {
                    $q->whereNotIn('aop_code', $bilansUspehaAops);
                }
            }
            $mappings = $q->get();
        }

        // FIN aggregated by konto + year columns
        $conn = 'sqlsrv_finance';
        $dbName = (string) (config("database.connections.$conn.database") ?? '');
        $dbName = $dbName !== '' ? $dbName : 'mAS2';
        $schema = $dbName . '.dbo.';

        $where = [];
        $params = [];
        if (!empty($filters['status'])) {
            $where[] = "n.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['tip'])) {
            $where[] = "n.tip = ?";
            $params[] = $filters['tip'];
        }
        if (!empty($filters['partner'])) {
            $where[] = "p.naziv LIKE ?";
            $params[] = '%' . $filters['partner'] . '%';
        }
        if (!empty($filters['pib'])) {
            $where[] = "p.pib LIKE ?";
            $params[] = '%' . $filters['pib'] . '%';
        }
        if (!empty($filters['broj_naloga'])) {
            $where[] = "n.broj LIKE ?";
            $params[] = '%' . $filters['broj_naloga'] . '%';
        }
        if (!empty($filters['oj'])) {
            $where[] = "o.naziv LIKE ?";
            $params[] = '%' . $filters['oj'] . '%';
        }
        if (!empty($filters['opis'])) {
            $where[] = "s.opis LIKE ?";
            $params[] = '%' . $filters['opis'] . '%';
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $fromSql = "
            FROM {$schema}fk_nk_stavka_naloga_za_knjizenje s
            LEFT JOIN {$schema}fk_nk_nalog_za_knjizenje n
                ON n.fk_nk_nalog_za_knjizenje_id = s.fk_nk_nalog_za_knjizenje_id
            LEFT JOIN {$schema}fk_kp_konto k
                ON k.fk_kp_konto_id = s.fk_kp_konto_id
            LEFT JOIN {$schema}pp_poslovni_partner p
                ON p.pp_poslovni_partner_id = s.pp_poslovni_partner_id
            LEFT JOIN {$schema}pp_organizaciona_jedinica o
                ON o.pp_organizaciona_jedinica_id = s.pp_organizaciona_jedinica_id
        ";

        $error = null;
        $kontoAggRows = collect();
        try {
            $yearSelect = '';
            foreach ($years as $y) {
                $y = (int) $y;
                $cond = $this->bilansPeriodCondition($y, $mdFrom, $mdTo);
                $yearSelect .= ",
                    SUM(CASE WHEN {$cond} THEN COALESCE(s.duguje, 0) ELSE 0 END) AS duguje_{$y},
                    SUM(CASE WHEN {$cond} THEN COALESCE(s.potrazuje, 0) ELSE 0 END) AS potrazuje_{$y}
                ";
            }

            $selectSql = "
                SELECT
                    k.broj AS konto_broj,
                    MAX(k.naziv) AS konto_naziv,
                    COUNT(1) AS stavki
                    {$yearSelect}
                {$fromSql}
                {$whereSql}
                GROUP BY k.broj
                ORDER BY k.broj ASC
            ";
            $kontoAggRows = collect(DB::connection($conn)->select($selectSql, $params));
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            $kontoAggRows = collect();
        }

        // Build rows: per mapping line sum across matching konta
        $rows = $mappings->map(function ($m) use ($kontoAggRows, $years) {
            $prefixes = $this->parseAccountGroupPrefixes($m->account_group ?? null);

            $matched = $kontoAggRows->filter(function ($r) use ($prefixes) {
                $broj = (string) ($r->konto_broj ?? '');
                if ($broj === '') return false;
                foreach ($prefixes as $p) {
                    if ($p !== '' && Str::startsWith($broj, $p)) return true;
                }
                return false;
            });

            $amounts = [];
            foreach ($years as $y) {
                $k1 = 'duguje_' . $y;
                $k2 = 'potrazuje_' . $y;
                $dug = (float) $matched->sum(fn ($r) => (float) ($r->$k1 ?? 0));
                $pot = (float) $matched->sum(fn ($r) => (float) ($r->$k2 ?? 0));
                $amounts[$y] = $pot - $dug;
            }

            return (object) [
                'account_group' => $m->account_group,
                'aop_code' => $m->aop_code,
                'description' => $m->description,
                'years' => $amounts,
            ];
        });

        return [
            'filters' => $filters,
            'years' => $years,
            'mappings' => $mappings,
            'rows' => $rows,
            'error' => $error,
        ];
    }

    public function finansije()
    {
        // SQL Server konekcija je dostupna kao: DB::connection('sqlsrv_finance')
        $projects = Project::all();
        $konto = Konto::all();

        $projectsCollection = $projects->map(function ($project) {
            $relatedKonto = Konto::where('projekat', '!=', null)
                ->where('projekat', 'LIKE', '%' . $project->name . '%')
                ->get();

            return (object)[
                'poject_id' => $project->id,
                'naziv_projekta' => $project->name,
                'konto'          => $relatedKonto,
                'ukupno_potrazuje' => $relatedKonto->sum('potrazuje'),
                'ukupno_duguje'    => $relatedKonto->sum('duguje'),

            ];
        });
        return view('finances.finansije', compact('projects', 'projectsCollection'));
    }

    /**
     * Shared builder for structured bilans (uspeha & stanja). Takes a structure
     * (rows of group/pos/type/kind), aggregates FIN per konto/year using the
     * MM-DD window within each period's year, and evaluates each row's group
     * expression to produce per-year duguje, potrazuje, saldo values.
     *
     * @param bool $bilansUspehaSignedCalc Za Bilans uspeha (true): redovi type=calc i kind=calc
     *        (npr. poslovni dobitak, dobitak iz finansiranja, dobitak pre oporezivanja) računaju se
     *        nad potpisanim saldom po komponenti (prihod: potražuje−duguje, rashod: duguje−potražuje),
     *        pa se operator − u formuli ponaša kao oduzimanje prihoda i rashoda; inače bi se sabirali
     *        pogrešni međuzbirovi iz dve paralelne sume duguja i potražuju.
     *
     * @return array{filters: array, years: array, rows: \Illuminate\Support\Collection, error: ?string}
     */
    private function buildStructuredBilansData(Request $request, array $structure, bool $bilansUspehaSignedCalc = false): array
    {
        $filters = $request->validate([
            'datum_od' => 'nullable|date',
            'datum_do' => 'nullable|date',
            'status' => 'nullable|string|max:50',
            'tip' => 'nullable|string|max:50',
            'partner' => 'nullable|string|max:120',
            'pib' => 'nullable|string|max:30',
            'broj_naloga' => 'nullable|string|max:60',
            'oj' => 'nullable|string|max:120',
            'opis' => 'nullable|string|max:200',
            'period_a' => 'nullable|integer|min:2000|max:2100',
            'period_b' => 'nullable|integer|min:2000|max:2100',
            'period_c' => 'nullable|integer|min:2000|max:2100',
            'period_d' => 'nullable|integer|min:2000|max:2100',
        ]);

        $years = $this->bilansYearsForPeriods($request);

        // Datum od / Datum do are interpreted as a MM-DD window inside each period's own year.
        $mdFrom = $this->monthDayFromDate($filters['datum_od'] ?? null);
        $mdTo   = $this->monthDayFromDate($filters['datum_do'] ?? null);

        // FIN aggregation by konto for these years
        $conn = 'sqlsrv_finance';
        $dbName = (string) (config("database.connections.$conn.database") ?? '');
        $dbName = $dbName !== '' ? $dbName : 'mAS2';
        $schema = $dbName . '.dbo.';

        $where = [];
        $params = [];
        if (!empty($filters['status'])) {
            $where[] = "n.status = ?";
            $params[] = $filters['status'];
        }
        if (!empty($filters['tip'])) {
            $where[] = "n.tip = ?";
            $params[] = $filters['tip'];
        }
        if (!empty($filters['partner'])) {
            $where[] = "p.naziv LIKE ?";
            $params[] = '%' . $filters['partner'] . '%';
        }
        if (!empty($filters['pib'])) {
            $where[] = "p.pib LIKE ?";
            $params[] = '%' . $filters['pib'] . '%';
        }
        if (!empty($filters['broj_naloga'])) {
            $where[] = "n.broj LIKE ?";
            $params[] = '%' . $filters['broj_naloga'] . '%';
        }
        if (!empty($filters['oj'])) {
            $where[] = "o.naziv LIKE ?";
            $params[] = '%' . $filters['oj'] . '%';
        }
        if (!empty($filters['opis'])) {
            $where[] = "s.opis LIKE ?";
            $params[] = '%' . $filters['opis'] . '%';
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $fromSql = "
            FROM {$schema}fk_nk_stavka_naloga_za_knjizenje s
            LEFT JOIN {$schema}fk_nk_nalog_za_knjizenje n
                ON n.fk_nk_nalog_za_knjizenje_id = s.fk_nk_nalog_za_knjizenje_id
            LEFT JOIN {$schema}fk_kp_konto k
                ON k.fk_kp_konto_id = s.fk_kp_konto_id
            LEFT JOIN {$schema}pp_poslovni_partner p
                ON p.pp_poslovni_partner_id = s.pp_poslovni_partner_id
            LEFT JOIN {$schema}pp_organizaciona_jedinica o
                ON o.pp_organizaciona_jedinica_id = s.pp_organizaciona_jedinica_id
        ";

        $error = null;
        $kontoAggRows = collect();
        try {
            $yearSelect = '';
            foreach ($years as $y) {
                $y = (int) $y;
                $cond = $this->bilansPeriodCondition($y, $mdFrom, $mdTo);
                $yearSelect .= ",
                    SUM(CASE WHEN {$cond} THEN COALESCE(s.duguje, 0) ELSE 0 END) AS duguje_{$y},
                    SUM(CASE WHEN {$cond} THEN COALESCE(s.potrazuje, 0) ELSE 0 END) AS potrazuje_{$y}
                ";
            }
            $selectSql = "
                SELECT
                    k.broj AS konto_broj,
                    MAX(k.naziv) AS konto_naziv,
                    COUNT(1) AS stavki
                    {$yearSelect}
                {$fromSql}
                {$whereSql}
                GROUP BY k.broj
                ORDER BY k.broj ASC
            ";
            $kontoAggRows = collect(DB::connection($conn)->select($selectSql, $params));
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            $kontoAggRows = collect();
        }

        // Collect prefixes/keys used in structure so we can build saldo maps.
        $keys = [];
        foreach ($structure as $row) {
            $g = trim((string) ($row['group'] ?? ''));
            if ($g === '') continue;
            foreach ($this->tokenizeExpr($g) as $t) {
                if (preg_match('/^\\d+(_ostalo|_dug|_pot)?$/', $t)) $keys[$t] = true;
            }
        }

        // For base numeric prefixes we need both duguje and potrazuje, per year.
        $basePrefixes = [];
        foreach (array_keys($keys) as $k) {
            if (preg_match('/^\\d+$/', $k)) $basePrefixes[] = $k;
            if (preg_match('/^(\\d+)_ostalo$/', $k, $m)) $basePrefixes[] = $m[1];
            if (preg_match('/^(\\d+)_dug$/', $k, $m)) $basePrefixes[] = $m[1];
            if (preg_match('/^(\\d+)_pot$/', $k, $m)) $basePrefixes[] = $m[1];
        }
        $basePrefixes = array_values(array_unique($basePrefixes));
        usort($basePrefixes, fn ($a, $b) => strlen($b) <=> strlen($a));

        $rollupOnly = $bilansUspehaSignedCalc ? $this->bilansUspehaRollupOnlyPrefixes() : [];
        $aggregationPrefixes = array_values(array_filter(
            $basePrefixes,
            fn ($p) => ! in_array($p, $rollupOnly, true)
        ));

        $dugBy = []; // [key][year] => sum
        $potBy = [];
        foreach ($basePrefixes as $p) {
            foreach ($years as $y) {
                $dugBy[$p][$y] = 0.0;
                $potBy[$p][$y] = 0.0;
            }
        }

        foreach ($kontoAggRows as $r) {
            $broj = (string) ($r->konto_broj ?? '');
            if ($broj === '') {
                continue;
            }
            // Svako konto ide samo u najduži poklapajući prefiks (60 i 600 se ne sabiraju duplo).
            $matchedPrefix = null;
            foreach ($aggregationPrefixes as $p) {
                if ($p !== '' && Str::startsWith($broj, $p)) {
                    $matchedPrefix = $p;
                    break;
                }
            }
            if ($matchedPrefix === null) {
                continue;
            }
            foreach ($years as $y) {
                $k1 = 'duguje_' . $y;
                $k2 = 'potrazuje_' . $y;
                $dugBy[$matchedPrefix][$y] += (float) ($r->$k1 ?? 0);
                $potBy[$matchedPrefix][$y] += (float) ($r->$k2 ?? 0);
            }
        }

        // Build saldo map for expression evaluation per year.
        $rows = collect();
        foreach ($structure as $row) {
            $groupExpr = (string) ($row['group'] ?? '');
            $pos = (string) ($row['pos'] ?? '');
            $type = (string) ($row['type'] ?? 'row');
            $kind = (string) ($row['kind'] ?? 'calc');

            $saldoValues = [];
            $dugValues = [];
            $potValues = [];
            foreach ($years as $y) {
                if (trim($groupExpr) === '') {
                    $dugValues[$y] = 0.0;
                    $potValues[$y] = 0.0;
                    $saldoValues[$y] = 0.0;
                } else {
                    $tokens = $this->tokenizeExpr($groupExpr);
                    [$dugMap, $potMap] = $this->buildComponentMapsForYear($years, (int) $y, $basePrefixes, $dugBy, $potBy);

                    if ($bilansUspehaSignedCalc && $type === 'calc' && $kind === 'calc') {
                        $signedMap = $this->bilansUspehaSignedExprMap($dugMap, $potMap);
                        $signed = $this->evalExpr($tokens, $signedMap);
                        $saldoValues[$y] = $signed;
                        if ($signed >= 0.0) {
                            $dugValues[$y] = 0.0;
                            $potValues[$y] = $signed;
                        } else {
                            $dugValues[$y] = -$signed;
                            $potValues[$y] = 0.0;
                        }
                    } else {
                        $dug = $this->evalExpr($tokens, $dugMap);
                        $pot = $this->evalExpr($tokens, $potMap);
                        $dugValues[$y] = $dug;
                        $potValues[$y] = $pot;
                        $saldoValues[$y] = $dugValues[$y] - $potValues[$y];
                    }
                }
            }

            $kontaLink = trim((string) ($row['konta'] ?? ''));
            if ($kontaLink === '') {
                $kontaLink = $groupExpr;
            }
            $groupLabel = trim((string) ($row['group_label'] ?? ''));
            if ($groupLabel === '') {
                $groupLabel = $groupExpr;
            }

            $rows->push((object) [
                'group' => $groupExpr,
                'group_label' => $groupLabel,
                'konta_link' => $kontaLink,
                'pos' => $pos,
                'type' => $type,
                'kind' => $kind,
                'saldo' => $saldoValues,
                'duguje' => $dugValues,
                'potrazuje' => $potValues,
            ]);
        }

        return [
            'filters' => $filters,
            'years' => $years,
            'rows' => $rows,
            'error' => $error,
        ];
    }

    /**
     * Bilans uspeha: strukturisane stavke, 4 perioda A-D, identičan UI kao Bilans stanja.
     */
    public function bilansUspeha(Request $request)
    {
        $data = $this->buildStructuredBilansData($request, $this->bilansUspehaStructure(), true);
        return view('finances.bilans-uspeha', $data);
    }

    /**
     * Bilans stanja: identičan UI i ponašanje kao Bilans uspeha (sekcije, calc redovi,
     * klikabilne ćelije sa modalom Duguje/Potražuje).
     */
    public function bilansStanja(Request $request)
    {
        $data = $this->buildStructuredBilansData($request, $this->bilansStanjaStructure(), false);
        return view('finances.bilans-stanja', $data);
    }

    public function finansijskiPresek(Request $request, Project $project)
    {
        // Fast connectivity probe: /finansije/{project}?ping=1
        // Avoids long-running queries (prevents nginx 504) and prints only connection status.
        if ($request->boolean('ping')) {
            $connName = 'sqlsrv_finance';
            $host = (string) (config("database.connections.$connName.host") ?? '');
            $port = (string) (config("database.connections.$connName.port") ?? '1433');
            $hostForTcp = $host;
            // If host is a named instance (host\\instance), TCP port probing is ambiguous without fixed port.
            if (str_contains($hostForTcp, '\\')) {
                $hostForTcp = explode('\\', $hostForTcp, 2)[0];
            }

            // Quick TCP probe first (2s) so PHP-FPM doesn't hang waiting on SQL connect.
            $tcpOk = false;
            $tcpError = null;
            if ($hostForTcp !== '' && $port !== '') {
                $errno = 0;
                $errstr = '';
                $fp = @stream_socket_client("tcp://{$hostForTcp}:{$port}", $errno, $errstr, 2);
                if ($fp) {
                    $tcpOk = true;
                    fclose($fp);
                } else {
                    $tcpError = trim($errstr) !== '' ? $errstr : ("connect failed (errno $errno)");
                }
            } else {
                $tcpError = 'Missing host/port in config (DB_FIN_HOST/DB_FIN_PORT).';
            }

            if (!$tcpOk) {
                return response()->json([
                    'ok' => false,
                    'connection' => $connName,
                    'project_id' => $project->id,
                    'host' => $host,
                    'port' => $port,
                    'tcp_ok' => false,
                    'error' => 'TCP probe failed: ' . $tcpError,
                    'hint' => 'SQL Server port is not reachable from the web server (firewall/port/instance).',
                ], 200);
            }

            try {
                $row = DB::connection($connName)->selectOne('SELECT 1 AS ok');
                $ok = (int) ($row->ok ?? 0) === 1;
                return response()->json([
                    'ok' => $ok,
                    'connection' => $connName,
                    'project_id' => $project->id,
                    'message' => $ok ? 'SQL Server connection OK' : 'SQL Server connection returned unexpected result',
                    'host' => $host,
                    'port' => $port,
                    'tcp_ok' => true,
                ]);
            } catch (\Throwable $e) {
                return response()->json([
                    'ok' => false,
                    'connection' => $connName,
                    'project_id' => $project->id,
                    'host' => $host,
                    'port' => $port,
                    'tcp_ok' => true,
                    'error' => $e->getMessage(),
                ], 500);
            }
        }

        // Fail-fast connectivity check (prevents nginx 504 when SQL Server is unreachable)
        $connName = 'sqlsrv_finance';
        $host = (string) (config("database.connections.$connName.host") ?? '');
        $port = (string) (config("database.connections.$connName.port") ?? '1433');
        $hostForTcp = $host;
        if (str_contains($hostForTcp, '\\')) {
            $hostForTcp = explode('\\', $hostForTcp, 2)[0];
        }
        $tcpOk = false;
        $tcpError = null;
        if ($hostForTcp !== '' && $port !== '') {
            $errno = 0;
            $errstr = '';
            $fp = @stream_socket_client("tcp://{$hostForTcp}:{$port}", $errno, $errstr, 2);
            if ($fp) {
                $tcpOk = true;
                fclose($fp);
            } else {
                $tcpError = trim($errstr) !== '' ? $errstr : ("connect failed (errno $errno)");
            }
        } else {
            $tcpError = 'Missing host/port in config (DB_FIN_HOST/DB_FIN_PORT).';
        }

        // SQL Server: prikaz svih stavki knjiženja za zavodni broj projekta
        $zavodniBroj = trim((string) ($project->zavodni_broj ?? ''));

        // Minimalni test: prvih 10 redova iz fk_kp_konto (da potvrdimo konekciju i upit)
        $debugKontoRows = collect();
        $debugKontoError = null;
        try {
            if (!$tcpOk) {
                throw new \RuntimeException('TCP probe failed: ' . $tcpError);
            }
            $debugKontoRows = collect(
                DB::connection('sqlsrv_finance')
                    ->table('fk_kp_konto')
                    ->orderByDesc('id')
                    ->limit(10)
                    ->get()
            );
        } catch (\Throwable $e) {
            $debugKontoError = $e->getMessage();
        }

        if ($zavodniBroj === '') {
            $projectData = (object)[
                'naziv_projekta' => $project->name,
                'konto' => collect(),
                'ukupno_potrazuje' => 0,
                'ukupno_duguje' => 0,
            ];
            $error = 'Projekat nema upisan zavodni broj (zavodni_broj).';
            return view('finances.finansijskiPresek', compact('projectData', 'error', 'debugKontoRows', 'debugKontoError'));
        }

        $zavodniColumn = env('DB_FIN_PROJECT_ZAVODNI_COLUMN', 'zavodni_broj');

        try {
            $rows = DB::connection('sqlsrv_finance')
                ->table('fk_nk_stavka_naloga_za_knjizenje as s')
                ->leftJoin('fk_kp_konto as k', 'k.id', '=', 's.konto_id')
                ->leftJoin('pp_poslovni as p', 'p.id', '=', 's.poslovni_id')
                ->leftJoin('pp_organizaciona_jedinica as oj', 'oj.id', '=', 's.org_jedinica_id')
                ->leftJoin('fk_nk_nalog_za_knjizenje as n', 'n.id', '=', 's.nalog_id')
                ->where("s.$zavodniColumn", '=', $zavodniBroj)
                ->orderByDesc('s.id')
                ->select([
                    's.*',
                    DB::raw('k.naziv as naziv_konta'),
                    DB::raw('p.naziv as poslovni_partner'),
                    DB::raw('oj.naziv as organizaciona_jedinica'),
                    DB::raw('n.datum as datum_promene'),
                ])
                ->get();
        } catch (\Throwable $e) {
            $projectData = (object)[
                'naziv_projekta' => $project->name,
                'konto' => collect(),
                'ukupno_potrazuje' => 0,
                'ukupno_duguje' => 0,
            ];
            $error = 'Greška pri čitanju finansija iz SQL Server baze: ' . $e->getMessage();
            return view('finances.finansijskiPresek', compact('projectData', 'error', 'debugKontoRows', 'debugKontoError'));
        }

        // Grupisanje kao ranije (po partneru), a view koristi polja: naziv_konta, opis, datum_promene, duguje, potrazuje
        $relatedKonto = collect($rows)->groupBy(function ($r) {
            return $r->poslovni_partner ?? 'N/A';
        });

        $projectData = (object)[
            'naziv_projekta'   => $project->name,
            'konto'            => $relatedKonto,
            'ukupno_potrazuje' => $relatedKonto->flatten()->sum('potrazuje'),
            'ukupno_duguje'    => $relatedKonto->flatten()->sum('duguje'),
        ];

        return view('finances.finansijskiPresek', compact('projectData', 'debugKontoRows', 'debugKontoError'));
    }

    public function kontoStavke(Request $request)
    {
        @set_time_limit(90);
        // Read-only pregled stavki kada se dolazi iz Bilansa uspeha / Bilansa stanja
        // (?from_bilans=1). Tada nema filter forme i nema admin/direktor restrikcije —
        // dovoljno je da je korisnik prošao opšti CheckFinanceAccess middleware.
        $fromBilans = $request->boolean('from_bilans');

        if (!$fromBilans) {
            $user = auth()->user();
            $allowedKontoRoles = ['admin', 'superadmin', 'Direktor', 'direktor'];
            $hasKontoAccess = $user
                && method_exists($user, 'hasAnyRole')
                && $user->hasAnyRole($allowedKontoRoles);

            if (!$hasKontoAccess) {
                $userRoles = $user?->roles?->pluck('name')->toArray() ?? [];
                $hasKontoAccess = !empty(array_intersect($userRoles, $allowedKontoRoles));
            }

            if (!$hasKontoAccess) {
                abort(403, 'Samo admin i direktor mogu da pristupe strani finansije po kontu.');
            }
        }

        $data = $request->validate([
            'konto' => 'nullable|string|max:50',
            'konta' => 'nullable|string|max:500', // više prefiksa (npr. "60+61+62" ili "60,61,62")
            'datum_od' => 'nullable|date',
            'datum_do' => 'nullable|date',
            'status' => 'nullable|string|max:50',
            'tip' => 'nullable|string|max:50',
            'partner' => 'nullable|string|max:120',
            'pib' => 'nullable|string|max:30',
            'broj_naloga' => 'nullable|string|max:60',
            'oj' => 'nullable|string|max:120',
            'opis' => 'nullable|string|max:200',
            'sifra_artikla' => 'nullable|string|max:100',
            'naziv_artikla' => 'nullable|string|max:200',
            'jedinica_mere' => 'nullable|string|max:20',
            'kolicina' => 'nullable|numeric',
            'vrsta_analitike' => 'nullable|string|max:120',
            'subanalitika' => 'nullable|string|max:120',
            'view' => 'nullable|string|in:detaljno,grupisano_konto,grupisano_grupa,grupisano_nalog',
            'compare_years' => 'nullable|boolean',
            'per_page' => 'nullable|integer|min:10|max:200',
            'page' => 'nullable|integer|min:1',
            'from_bilans' => 'nullable|boolean',
            'bilans_pos' => 'nullable|string|max:200',
        ]);

        $defaultDateRangeApplied = false;

        if ($fromBilans) {
            // Bilans → uvek detaljan, bez compare_years; partner/opis/oj/pib/broj_naloga
            // ne uzimamo iz Bilansovog URL-a (sprečavamo neželjene filtere).
            $data['view'] = 'detaljno';
            $data['compare_years'] = false;
            unset($data['partner'], $data['pib'], $data['broj_naloga'], $data['oj'], $data['opis'], $data['status'], $data['tip']);
        } elseif (empty($data['datum_od']) && empty($data['datum_do'])) {
            // Bez datuma FIN upit skenira celu istoriju i može blokirati server (504).
            $data['datum_od'] = now()->startOfYear()->toDateString();
            $data['datum_do'] = now()->endOfYear()->toDateString();
            $defaultDateRangeApplied = true;
        }

        $viewMode = (string) ($data['view'] ?? 'detaljno');
        $compareYears = (bool) ($data['compare_years'] ?? false);
        $paginate = !($fromBilans && $viewMode === 'detaljno');
        $perPage = (int) ($data['per_page'] ?? 50);
        $page = (int) ($data['page'] ?? 1);
        $offset = ($page - 1) * $perPage;

        $conn = 'sqlsrv_finance';
        $dbName = (string) (config("database.connections.$conn.database") ?? '');
        $dbName = $dbName !== '' ? $dbName : 'mAS2';
        $schema = $dbName . '.dbo.';

        // Base query (as requested) with dynamic filters
        $where = [];
        $params = [];

        // Multi-prefix konto filter (preferred for Bilans click-through).
        // Accepts formats like: "60+61+62", "60,61,62", "60|61|62", "(60+61)-(50+51)" (digits are extracted).
        $kontaPrefixes = [];
        if (!empty($data['konta'])) {
            preg_match_all('/\\d{1,6}/u', (string) $data['konta'], $mm);
            $kontaPrefixes = array_values(array_unique(array_filter($mm[0] ?? [], fn ($v) => $v !== '')));
            // longer prefixes first
            usort($kontaPrefixes, fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));
        }

        if (!empty($kontaPrefixes)) {
            $or = [];
            foreach ($kontaPrefixes as $pfx) {
                $or[] = "k.broj LIKE ?";
                $params[] = $pfx . '%';
            }
            $where[] = '(' . implode(' OR ', $or) . ')';
        } elseif (!empty($data['konto'])) {
            // legacy single konto search
            $where[] = "k.broj LIKE ?";
            $params[] = '%' . $data['konto'] . '%';
        }

        if (!empty($data['datum_od'])) {
            $where[] = "n.datum >= ?";
            $params[] = $data['datum_od'];
        }
        if (!empty($data['datum_do'])) {
            $where[] = "n.datum <= ?";
            $params[] = $data['datum_do'];
        }
        if (!empty($data['status'])) {
            $where[] = "n.status = ?";
            $params[] = $data['status'];
        }
        if (!empty($data['tip'])) {
            $where[] = "n.tip = ?";
            $params[] = $data['tip'];
        }
        if (!empty($data['partner'])) {
            $where[] = "p.naziv LIKE ?";
            $params[] = '%' . $data['partner'] . '%';
        }
        if (!empty($data['pib'])) {
            $where[] = "p.pib LIKE ?";
            $params[] = '%' . $data['pib'] . '%';
        }
        if (!empty($data['broj_naloga'])) {
            $where[] = "n.broj LIKE ?";
            $params[] = '%' . $data['broj_naloga'] . '%';
        }

        $queryParts = PsitKontoStavkaArtikalSql::queryParts($schema, $conn);
        $fromSql = $queryParts['from'];
        $fromBaseSql = $queryParts['from_base'];
        $artikalSelect = $queryParts['select'];
        $hasAnalitika = (bool) ($queryParts['has_vrsta_analitike'] ?? false);
        $isProjectAnalitikaLookup = $hasAnalitika
            && !empty($data['vrsta_analitike'])
            && !empty($data['subanalitika'])
            && str_contains(mb_strtolower((string) $data['vrsta_analitike']), 'projekat');

        if ($isProjectAnalitikaLookup) {
            $where = array_merge(
                $where,
                PsitKontoStavkaArtikalSql::projectAnalitikaWhereClauses($data, $params)
            );
        } elseif (!empty($data['oj'])) {
            $where = array_merge(
                $where,
                PsitKontoStavkaArtikalSql::projekatWhereClauses($data, $params, $hasAnalitika, $schema)
            );
        }
        if (!empty($data['opis'])) {
            $where[] = "s.opis LIKE ?";
            $params[] = '%' . $data['opis'] . '%';
        }

        $artikalFilterData = $data;
        if ($isProjectAnalitikaLookup) {
            // Poseban projekat+analitika filter je vec dodat iznad; preskoci
            // dupliranje istih uslova kroz opsti artikal/analitika filter.
            unset($artikalFilterData['vrsta_analitike'], $artikalFilterData['subanalitika']);
        }

        $where = array_merge($where, PsitKontoStavkaArtikalSql::artikalWhereClauses(
            $artikalFilterData,
            $params,
            $hasAnalitika,
            $schema,
            (array) ($queryParts['analitika'] ?? [])
        ));

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $fromForFilteredQueries = $isProjectAnalitikaLookup ? $fromSql : $fromBaseSql;

        if ($viewMode === 'grupisano_konto' || $viewMode === 'grupisano_grupa' || $viewMode === 'grupisano_nalog') {
            $years = [];
            if ($compareYears) {
                // If user provided date range, use that year span; otherwise, use last 3 years present in data.
                try {
                    if (!empty($data['datum_od']) && !empty($data['datum_do'])) {
                        $y1 = (int) substr((string) $data['datum_od'], 0, 4);
                        $y2 = (int) substr((string) $data['datum_do'], 0, 4);
                        if ($y1 > 0 && $y2 > 0) {
                            $min = min($y1, $y2);
                            $max = max($y1, $y2);
                            for ($y = $min; $y <= $max; $y++) $years[] = $y;
                        }
                    }
                    if (empty($years)) {
                        $yearsSql = "SELECT DISTINCT TOP 3 YEAR(n.datum) AS y {$fromForFilteredQueries} {$whereSql} ORDER BY YEAR(n.datum) DESC";
                        $yrs = collect(DB::connection($conn)->select($yearsSql, $params))
                            ->map(fn ($r) => (int) ($r->y ?? 0))
                            ->filter(fn ($y) => $y > 0)
                            ->values()
                            ->all();
                        $years = array_reverse($yrs); // ascending in UI
                    }
                } catch (\Throwable $e) {
                    $years = [];
                }
            }

            if ($viewMode === 'grupisano_konto') {
                $groupExpr = "k.broj";
                $groupAlias = "konto_broj";
            } elseif ($viewMode === 'grupisano_nalog') {
                $groupExpr = "n.broj";
                $groupAlias = "broj_naloga";
            } else {
                // Grupa računa = prva cifra konta (1-9)
                $groupExpr = "LEFT(k.broj, 1)";
                $groupAlias = "grupa_racuna";
            }

            $yearSelect = '';
            foreach ($years as $y) {
                $y = (int) $y;
                if ($y <= 0) continue;
                $yearSelect .= ",
                    SUM(CASE WHEN YEAR(n.datum) = {$y} THEN COALESCE(s.duguje, 0) ELSE 0 END) AS duguje_{$y},
                    SUM(CASE WHEN YEAR(n.datum) = {$y} THEN COALESCE(s.potrazuje, 0) ELSE 0 END) AS potrazuje_{$y}
                ";
            }

            $countSql = "SELECT COUNT(1) AS c FROM (SELECT {$groupExpr} AS g {$fromForFilteredQueries} {$whereSql} GROUP BY {$groupExpr}) x";
            $selectSql = "
                SELECT
                    {$groupExpr} AS {$groupAlias},
                    MAX(k.naziv) AS konto_naziv,
                    COUNT(1) AS stavki,
                    SUM(COALESCE(s.duguje, 0)) AS duguje,
                    SUM(COALESCE(s.potrazuje, 0)) AS potrazuje
                    {$yearSelect}
                {$fromForFilteredQueries}
                {$whereSql}
                GROUP BY {$groupExpr}
                ORDER BY {$groupExpr} ASC
            ";
            if ($paginate) {
                $selectSql .= "\n                OFFSET ? ROWS FETCH NEXT ? ROWS ONLY";
            }
        } else {
            $countSql = "SELECT COUNT(1) AS c {$fromForFilteredQueries} {$whereSql}";
            $selectSql = "
                SELECT
                    s.fk_nk_stavka_naloga_za_knjizenje_id,
                    n.fk_nk_nalog_za_knjizenje_id,
                    n.broj AS broj_naloga,
                    n.datum,
                    n.status,
                    n.tip,

                    s.rb,
                    s.datum_promene,
                    s.datum_nastanka_dpo,
                    s.rok_placanja,
                    s.broj_dokumenta,
                    s.duguje,
                    s.potrazuje,
                    s.dduguje,
                    s.dpotrazuje,
                    s.opis,
                    s.valuta,
                    s.kurs,
                    s.subanalitika,

                    {$artikalSelect}

                    k.broj AS konto_broj,
                    k.naziv AS konto_naziv,

                    p.naziv AS partner_naziv,
                    p.pib,
                    p.mesto
                {$fromSql}
                {$whereSql}
                ORDER BY n.datum DESC, s.rb
            ";
            if ($paginate) {
                $selectSql .= "\n                OFFSET ? ROWS FETCH NEXT ? ROWS ONLY";
            }
        }

        $rows = collect();
        $total = 0;
        $error = null;
        try {
            $row = DB::connection($conn)->selectOne($countSql, $params);
            $total = (int) ($row->c ?? 0);

            $selectParams = $paginate
                ? array_merge($params, [$offset, $perPage])
                : $params;
            $rows = collect(DB::connection($conn)->select($selectSql, $selectParams));
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        $rowsForView = $paginate
            ? new LengthAwarePaginator(
                $rows,
                $total,
                $perPage,
                $page,
                [
                    'path' => $request->url(),
                    'query' => $request->query(),
                ]
            )
            : $rows;

        return view('finances.konto-stavke', [
            'rows' => $rowsForView,
            'filters' => $data,
            'error' => $error,
            'viewMode' => $viewMode,
            'compareYears' => $compareYears,
            'fromBilans' => $fromBilans,
            'bilansPos' => (string) ($data['bilans_pos'] ?? ''),
            'defaultDateRangeApplied' => $defaultDateRangeApplied ?? false,
        ]);
    }
}
