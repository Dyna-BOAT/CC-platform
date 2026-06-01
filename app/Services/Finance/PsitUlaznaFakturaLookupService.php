<?php

namespace App\Services\Finance;

use App\Models\PoslovniPartner;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PsitUlaznaFakturaLookupService
{
    /** @var array<string, array<string, list<string>>> */
    private static array $tableColumnsCache = [];

    /**
     * Pretraga u fd_ir: broj BEZ crtice/godine, filter po godini i nazivu partnera.
     *
     * @return array{ok: bool, message?: string, data?: array<string, mixed>}
     */
    public function lookup(Project $project, string $broj, string $partnerNaziv, ?int $godinaOverride = null): array
    {
        $broj = trim($broj);
        if ($broj === '') {
            return ['ok' => false, 'message' => 'Unesite broj fakture.'];
        }

        $partnerNaziv = trim($partnerNaziv);
        if ($partnerNaziv === '') {
            return ['ok' => false, 'message' => 'Izaberite kooperanta pre pretrage u PSIT.'];
        }

        if (! $this->connectionConfigured()) {
            return ['ok' => false, 'message' => 'PSIT konekcija nije podešena (DB_FIN_* u .env).'];
        }

        $parsed = $this->parseBrojGodina($broj, $godinaOverride);
        $brojCore = $parsed['broj'];
        $godina = $parsed['godina'];

        if ($brojCore === '') {
            return ['ok' => false, 'message' => 'Unesite ispravan broj fakture.'];
        }

        if ($godina === null) {
            return [
                'ok' => false,
                'message' => 'Navedite godinu (npr. 273-25 za 2025.) ili pošaljite parametar godina.',
            ];
        }

        $conn = 'sqlsrv_finance';
        $schema = $this->schemaPrefix($conn);
        $table = $this->invoiceTable();
        $alias = 'ir';

        $columns = $this->tableColumns($conn, $table);
        if ($columns === []) {
            return ['ok' => false, 'message' => "PSIT tabela „{$table}” nije pronađena ili nema kolona."];
        }

        $docColumns = $this->resolveDocSearchColumns($columns);
        if ($docColumns === []) {
            return ['ok' => false, 'message' => "U tabeli {$table} nema kolone broj_dokumenta / poziv_na_broj."];
        }

        $yearFilter = $this->buildYearFilter($columns, $alias, $godina);
        if ($yearFilter === null) {
            return ['ok' => false, 'message' => 'U PSIT tabeli nije pronađena kolona za godinu (godina ili datum).'];
        }

        $partnerFilter = $this->buildPartnerFilter($columns, $alias, $partnerNaziv);
        if ($partnerFilter === null) {
            return ['ok' => false, 'message' => 'Nije moguće filtrirati po nazivu partnera u PSIT.'];
        }

        $extraFilters = [$yearFilter, $partnerFilter];

        $fromSql = $this->baseFromSql($schema, $table, $alias, $columns, true);
        $selectSql = $this->buildSelectSql($fromSql, $alias, $columns, $docColumns);

        try {
            $rows = $this->runSearch($selectSql, $conn, $alias, $docColumns, $extraFilters, $brojCore, false);
            if ($rows->isEmpty()) {
                $rows = $this->runSearch($selectSql, $conn, $alias, $docColumns, $extraFilters, $brojCore, true);
            }
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Greška pri čitanju iz PSIT: ' . $e->getMessage()];
        }

        if ($rows->isEmpty()) {
            return [
                'ok' => false,
                'message' => "Faktura nije pronađena u PSIT (broj {$brojCore}, godina {$godina}, partner).",
            ];
        }

        $row = $rows->sortByDesc(fn ($r) => $this->rowAmount($r))->first();

        return [
            'ok' => true,
            'data' => $this->mapRowToForm($row, $brojCore, $godina),
        ];
    }

    /**
     * Lista postojećih faktura u PSIT (partner + godina) kada korisnik nije uneo broj.
     *
     * @return array{ok: bool, message?: string, items: list<array{bar: string, label: string, source: string}>}
     */
    public function listExisting(string $partnerNaziv, ?int $godinaOverride = null): array
    {
        $partnerNaziv = trim($partnerNaziv);
        if ($partnerNaziv === '') {
            return ['ok' => false, 'message' => 'Izaberite kooperanta.', 'items' => []];
        }

        if (! $this->connectionConfigured()) {
            return ['ok' => false, 'message' => 'PSIT konekcija nije podešena.', 'items' => []];
        }

        $godina = $godinaOverride ?? (int) date('Y');
        $conn = 'sqlsrv_finance';
        $schema = $this->schemaPrefix($conn);
        $table = $this->invoiceTable();
        $alias = 'ir';

        $columns = $this->tableColumns($conn, $table);
        if ($columns === []) {
            return ['ok' => false, 'message' => "Tabela {$table} nije dostupna.", 'items' => []];
        }

        $docColumns = $this->resolveDocSearchColumns($columns);
        if ($docColumns === []) {
            return ['ok' => false, 'message' => 'Nema kolone za broj dokumenta.', 'items' => []];
        }

        $yearFilter = $this->buildYearFilter($columns, $alias, $godina);
        $partnerFilter = $this->buildPartnerFilter($columns, $alias, $partnerNaziv);
        if ($yearFilter === null || $partnerFilter === null) {
            return ['ok' => false, 'message' => 'Nije moguće filtrirati listu po godini ili partneru.', 'items' => []];
        }

        $docCol = $docColumns[0];
        $brojExpr = "CAST({$alias}.{$docCol} AS NVARCHAR(255))";
        $fromSql = $this->baseFromSql($schema, $table, $alias, $columns, true);
        $selectCore = $this->buildSelectSql($fromSql, $alias, $columns, $docColumns);

        $whereParts = [$yearFilter['where'], $partnerFilter['where'], "{$brojExpr} IS NOT NULL", "{$brojExpr} <> ''"];
        $params = array_merge($yearFilter['params'], $partnerFilter['params']);

        $orderCol = $this->resolveColumn($columns, '', ['datum_izdavanja', 'datum_dokumenta', 'datum', 'datum_promene'])
            ?? $docCol;

        $limit = max(10, min(100, (int) env('DB_FIN_INVOICE_LIST_LIMIT', 50)));

        $sql = str_replace('SELECT TOP 5', "SELECT TOP {$limit}", $selectCore) . '
            WHERE ' . implode(' AND ', $whereParts) . "
            ORDER BY {$alias}.{$orderCol} DESC
        ";

        try {
            $rows = collect(DB::connection($conn)->select($sql, $params));
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Greška pri čitanju liste iz PSIT: ' . $e->getMessage(), 'items' => []];
        }

        $items = [];
        $seen = [];
        foreach ($rows as $row) {
            $bar = trim((string) ($row->broj_dokumenta ?? ''));
            if ($bar === '' || isset($seen[$bar])) {
                continue;
            }
            $seen[$bar] = true;

            $datum = $this->formatDate($row->datum_naloga ?? $row->datum_promene ?? null);
            $iznos = $this->rowAmount($row);
            $valuta = strtoupper(trim((string) ($row->valuta ?? 'RSD'))) ?: 'RSD';
            $label = $bar;
            if ($datum) {
                $ts = strtotime($datum);
                if ($ts !== false) {
                    $label .= ' | ' . date('d.m.Y', $ts);
                }
            }
            if ($iznos > 0) {
                $label .= ' | ' . number_format($iznos, 2, ',', '.') . ' ' . $valuta;
            }

            $items[] = [
                'bar' => $bar,
                'label' => $label,
                'source' => 'psit',
            ];
        }

        return [
            'ok' => true,
            'items' => $items,
            'godina' => $godina,
        ];
    }

    /**
     * Razdvaja unos tipa „273-25”: broj=273, godina=2025 (crtica + godina se ne traže u broj_dokumenta).
     *
     * @return array{broj: string, godina: ?int}
     */
    private function parseBrojGodina(string $raw, ?int $godinaOverride): array
    {
        $raw = trim($raw);
        $broj = $raw;
        $godina = $godinaOverride;

        if (preg_match('/^(.+?)-(\d{2,4})$/u', $raw, $m)) {
            $broj = trim($m[1]);
            if ($godina === null) {
                $godina = $this->normalizeGodina($m[2]);
            }
        }

        return ['broj' => $broj, 'godina' => $godina];
    }

    private function normalizeGodina(string|int $value): int
    {
        $y = (int) $value;
        if ($y >= 1000) {
            return $y;
        }
        if ($y >= 0 && $y < 100) {
            return 2000 + $y;
        }

        return $y;
    }

    private function invoiceTable(): string
    {
        $table = trim((string) env('DB_FIN_INVOICE_TABLE', 'fd_ir'));

        return $table !== '' ? $table : 'fd_ir';
    }

    private function connectionConfigured(): bool
    {
        $host = trim((string) env('DB_FIN_HOST', ''));
        $db = trim((string) env('DB_FIN_DATABASE', ''));

        return $host !== '' && $db !== '';
    }

    private function schemaPrefix(string $conn): string
    {
        $dbName = (string) (config("database.connections.{$conn}.database") ?? '');
        $dbName = $dbName !== '' ? $dbName : 'mAS2';

        return $dbName . '.dbo.';
    }

    /**
     * @return list<string>
     */
    private function tableColumns(string $conn, string $table): array
    {
        $cacheKey = $conn . ':' . strtolower($table);
        if (isset(self::$tableColumnsCache[$cacheKey])) {
            return self::$tableColumnsCache[$cacheKey];
        }

        $rows = DB::connection($conn)->select('
            SELECT COLUMN_NAME
            FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = ?
              AND TABLE_NAME = ?
        ', ['dbo', $table]);

        self::$tableColumnsCache[$cacheKey] = collect($rows)
            ->map(fn ($r) => strtolower((string) ($r->COLUMN_NAME ?? '')))
            ->filter()
            ->values()
            ->all();

        return self::$tableColumnsCache[$cacheKey];
    }

    /**
     * Kolone za pretragu po unetom broju (broj fakture ili poziv na broj).
     *
     * @param  list<string>  $columns
     * @return list<string>
     */
    private function resolveDocSearchColumns(array $columns): array
    {
        $envList = trim((string) env('DB_FIN_INVOICE_SEARCH_COLUMNS', ''));
        $candidates = $envList !== ''
            ? array_map('trim', explode(',', $envList))
            : array_filter([
                trim((string) env('DB_FIN_INVOICE_DOC_COLUMN', 'broj_dokumenta')),
                'poziv_na_broj',
                'broj_dokumenta',
                'broj_dokuemnta',
                'broj_dok',
                'broj_racuna',
            ]);

        $found = [];
        foreach ($candidates as $col) {
            $col = strtolower(trim($col));
            if ($col !== '' && in_array($col, $columns, true) && ! in_array($col, $found, true)) {
                $found[] = $col;
            }
        }

        return $found;
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $fallbacks
     */
    private function resolveColumn(array $columns, string $wanted, array $fallbacks): ?string
    {
        $wanted = strtolower(trim($wanted));
        if ($wanted !== '' && in_array($wanted, $columns, true)) {
            return $wanted;
        }

        foreach ($fallbacks as $col) {
            if (in_array(strtolower($col), $columns, true)) {
                return strtolower($col);
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $columns
     * @return array{where: string, params: list<mixed>}|null
     */
    private function buildYearFilter(array $columns, string $alias, int $godina): ?array
    {
        $has = fn (string $name): bool => in_array(strtolower($name), $columns, true);

        foreach (['godina', 'godina_dokumenta', 'oznaka_godine'] as $col) {
            if ($has($col)) {
                $short = $godina % 100;

                return [
                    'where' => "({$alias}.{$col} = ? OR {$alias}.{$col} = ?)",
                    'params' => [$godina, $short],
                ];
            }
        }

        foreach (['datum_izdavanja', 'datum_dokumenta', 'datum', 'datum_promene'] as $dateCol) {
            if ($has($dateCol)) {
                return [
                    'where' => "YEAR({$alias}.{$dateCol}) = ?",
                    'params' => [$godina],
                ];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $columns
     * @return array{where: string, params: list<mixed>}|null
     */
    private function buildPartnerFilter(array $columns, string $alias, string $partnerNaziv): ?array
    {
        $has = fn (string $name): bool => in_array(strtolower($name), $columns, true);

        if ($has('pp_poslovni_partner_id') || $has('poslovni_partner_id')) {
            return [
                'where' => '(p.naziv = ? OR p.naziv LIKE ?)',
                'params' => [$partnerNaziv, '%' . $partnerNaziv . '%'],
            ];
        }

        foreach (['partner_naziv', 'dobavljac', 'komitent', 'naziv_partnera'] as $col) {
            if ($has($col)) {
                return [
                    'where' => "({$alias}.{$col} = ? OR {$alias}.{$col} LIKE ?)",
                    'params' => [$partnerNaziv, '%' . $partnerNaziv . '%'],
                ];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $columns
     */
    private function baseFromSql(string $schema, string $table, string $alias, array $columns, bool $innerPartnerJoin = false): string
    {
        $has = fn (string $name): bool => in_array(strtolower($name), $columns, true);

        $joinType = $innerPartnerJoin ? 'INNER JOIN' : 'LEFT JOIN';
        $partnerJoin = '';
        foreach ([
            'pp_poslovni_partner_id' => 'p.pp_poslovni_partner_id',
            'poslovni_partner_id' => 'p.pp_poslovni_partner_id',
        ] as $localCol => $remoteCol) {
            if ($has($localCol)) {
                $partnerJoin = "{$joinType} {$schema}pp_poslovni_partner p ON p.{$remoteCol} = {$alias}.{$localCol}";
                break;
            }
        }

        return "
            FROM {$schema}{$table} {$alias}
            {$partnerJoin}
        ";
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $docColumns
     */
    private function buildSelectSql(string $fromSql, string $alias, array $columns, array $docColumns): string
    {
        $pick = fn (string $aliasName, array $candidates, ?string $default = null) => $this->sqlPick($columns, $alias, $candidates, $aliasName, $default);

        $brojSelect = $this->sqlCoalesce($columns, $alias, $docColumns, 'broj_dokumenta');
        $parts = [
            $brojSelect,
            $pick('poziv_na_broj', ['poziv_na_broj']),
            $pick('broj_naloga', ['broj_naloga', 'broj']),
            $pick('datum_naloga', ['datum_izdavanja', 'datum_dokumenta', 'datum', 'datum_promene']),
            $pick('tip_naloga', ['tip', 'tip_dokumenta', 'vrsta']),
            $pick('datum_promene', ['datum_promene', 'datum']),
            $pick('datum_nastanka_dpo', ['datum_nastanka_dpo', 'datum_prometa', 'datum_promene']),
            $pick('rok_placanja', ['rok_placanja', 'datum_valute', 'datum_placanja']),
            $pick('duguje', ['duguje', 'iznos', 'vrednost', 'ukupno', 'iznos_sa_pdv']),
            $pick('potrazuje', ['potrazuje', 'iznos_bez_pdv', 'osnovica']),
            $pick('opis', ['opis', 'napomena', 'komentar', 'predmet'], "''"),
            $pick('valuta', ['valuta', 'oznaka_valute'], "'RSD'"),
        ];

        if (in_array('pp_poslovni_partner_id', $columns, true) || in_array('poslovni_partner_id', $columns, true)) {
            $parts[] = 'p.naziv AS partner_naziv';
            $parts[] = 'p.pib AS partner_pib';
        } else {
            $parts[] = $pick('partner_naziv', ['partner_naziv', 'dobavljac', 'komitent', 'naziv_partnera'], "''");
            $parts[] = $pick('partner_pib', ['partner_pib', 'pib'], "''");
        }

        return '
            SELECT TOP 5 ' . implode(",\n                ", array_filter($parts)) . "
            {$fromSql}
        ";
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $docColumns
     */
    private function sqlCoalesce(array $columns, string $alias, array $docColumns, string $resultAlias): string
    {
        $expr = [];
        foreach ($docColumns as $col) {
            if (in_array($col, $columns, true)) {
                $expr[] = "{$alias}.{$col}";
            }
        }
        if ($expr === []) {
            return "NULL AS {$resultAlias}";
        }
        if (count($expr) === 1) {
            return "{$expr[0]} AS {$resultAlias}";
        }

        return 'COALESCE(' . implode(', ', $expr) . ") AS {$resultAlias}";
    }

    /**
     * Broj za pretragu bez godine; za broj_dokumenta dodatno prefiks „273-” (godina ide u poseban filter).
     *
     * @param  list<string>  $docColumns
     * @return array{where: string, params: list<mixed>}
     */
    private function buildDocSearchCondition(string $alias, array $docColumns, string $brojCore, bool $like): array
    {
        $parts = [];
        $params = [];

        foreach ($docColumns as $col) {
            if (in_array($col, ['broj_dokumenta', 'broj_dokuemnta'], true)) {
                if ($like) {
                    $parts[] = "CAST({$alias}.{$col} AS NVARCHAR(255)) LIKE ?";
                    $params[] = $brojCore . '-%';
                } else {
                    $parts[] = "(CAST({$alias}.{$col} AS NVARCHAR(255)) = ? OR CAST({$alias}.{$col} AS NVARCHAR(255)) LIKE ?)";
                    $params[] = $brojCore;
                    $params[] = $brojCore . '-%';
                }
                continue;
            }

            // poziv_na_broj — samo jezgro broja, bez crtice i godine
            if ($like) {
                $parts[] = "CAST({$alias}.{$col} AS NVARCHAR(255)) LIKE ?";
                $params[] = '%' . $brojCore . '%';
            } else {
                $parts[] = "CAST({$alias}.{$col} AS NVARCHAR(255)) = ?";
                $params[] = $brojCore;
            }
        }

        return [
            'where' => '(' . implode(' OR ', $parts) . ')',
            'params' => $params,
        ];
    }

    /**
     * @param  list<string>  $columns
     * @param  list<string>  $candidates
     */
    private function sqlPick(array $columns, string $alias, array $candidates, string $resultAlias, ?string $defaultSql = null): string
    {
        $col = $this->resolveColumn($columns, '', $candidates);
        if ($col !== null) {
            return "{$alias}.{$col} AS {$resultAlias}";
        }
        if ($defaultSql !== null) {
            return "{$defaultSql} AS {$resultAlias}";
        }

        return "NULL AS {$resultAlias}";
    }

    /**
     * @param  list<string>  $docColumns
     * @param  list<array{where: string, params: list<mixed>}>  $extraFilters
     */
    private function runSearch(
        string $selectCore,
        string $conn,
        string $alias,
        array $docColumns,
        array $extraFilters,
        string $brojCore,
        bool $docLike
    ): Collection {
        $docSearch = $this->buildDocSearchCondition($alias, $docColumns, $brojCore, $docLike);

        $whereParts = [];
        $params = [];
        foreach ($extraFilters as $filter) {
            $whereParts[] = $filter['where'];
            $params = array_merge($params, $filter['params']);
        }
        $whereParts[] = $docSearch['where'];
        $params = array_merge($params, $docSearch['params']);

        $orderCol = $this->resolveColumn(
            $this->tableColumns($conn, $this->invoiceTable()),
            '',
            ['datum_izdavanja', 'datum_dokumenta', 'datum', 'datum_promene']
        ) ?? $docColumns[0];

        $sql = $selectCore . '
            WHERE ' . implode(' AND ', $whereParts) . "
            ORDER BY {$alias}.{$orderCol} DESC
        ";

        return collect(DB::connection($conn)->select($sql, $params));
    }

    private function rowAmount(object $row): float
    {
        $duguje = (float) ($row->duguje ?? 0);
        $potrazuje = (float) ($row->potrazuje ?? 0);
        $max = max($duguje, $potrazuje);

        return $max > 0 ? $max : ($duguje + $potrazuje);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapRowToForm(object $row, string $brojCore, int $godina): array
    {
        $vrednost = $this->rowAmount($row);

        $partner = $this->resolvePartner($row);
        $opis = trim((string) ($row->opis ?? ''));
        $partnerNaziv = trim((string) ($row->partner_naziv ?? ''));
        $displayBroj = (string) ($row->broj_dokumenta ?? $row->poziv_na_broj ?? '');
        if ($displayBroj === '') {
            $displayBroj = $brojCore . '-' . ($godina % 100);
        }
        $naziv = $opis !== '' ? $opis : ($partnerNaziv !== '' ? $partnerNaziv . ' — ' . $displayBroj : 'Faktura ' . $displayBroj);

        $datumIzdavanja = $this->formatDate($row->datum_naloga ?? $row->datum_promene ?? null);
        $datumValuta = $this->formatDate($row->rok_placanja ?? null);
        $datumPrometa = $this->formatDate($row->datum_nastanka_dpo ?? $row->datum_promene ?? null);

        $valuta = strtoupper(trim((string) ($row->valuta ?? 'RSD')));
        if ($valuta === '') {
            $valuta = 'RSD';
        }

        $tip = $this->mapTipNaloga((string) ($row->tip_naloga ?? ''));

        $bar = $displayBroj;

        return array_filter([
            'bar' => $bar,
            'naziv' => $naziv,
            'tip' => $tip,
            'datum_izdavanja' => $datumIzdavanja,
            'datum' => $datumValuta,
            'datum_naplate' => $datumPrometa,
            'valuta' => $valuta,
            'vrednost' => $vrednost > 0 ? round($vrednost, 2) : null,
            'opis' => $opis !== '' ? $opis : null,
            'kooperant_id' => $partner?->id,
            'kooperant_naziv' => $partner?->naziv ?? ($partnerNaziv !== '' ? $partnerNaziv : null),
            'partner_pib' => trim((string) ($row->partner_pib ?? '')) ?: null,
            'broj_naloga_psit' => trim((string) ($row->broj_naloga ?? '')) ?: null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function resolvePartner(object $row): ?PoslovniPartner
    {
        $pib = preg_replace('/\D+/', '', (string) ($row->partner_pib ?? ''));
        if ($pib !== '') {
            $byPib = PoslovniPartner::query()->where('pib', $pib)->first();
            if ($byPib) {
                return $byPib;
            }
        }

        $naziv = trim((string) ($row->partner_naziv ?? ''));
        if ($naziv === '') {
            return null;
        }

        return PoslovniPartner::query()
            ->where('naziv', $naziv)
            ->orWhere('naziv', 'like', '%' . $naziv . '%')
            ->orderByRaw('CASE WHEN naziv = ? THEN 0 ELSE 1 END', [$naziv])
            ->first();
    }

    private function mapTipNaloga(string $tipNaloga): ?string
    {
        $t = mb_strtolower(trim($tipNaloga));
        if ($t === '') {
            return null;
        }
        if (str_contains($t, 'avans')) {
            return 'avans';
        }
        if (str_contains($t, 'kona')) {
            return 'konacna';
        }
        if (str_contains($t, 'privrem')) {
            return 'privremena';
        }

        return null;
    }

    private function formatDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d');
            }

            return (new \DateTimeImmutable((string) $value))->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
