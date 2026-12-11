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

    public function __construct(
        private readonly string $direction = 'ulazna'
    ) {}

    private function isIzlazna(): bool
    {
        return $this->direction === 'izlazna';
    }

    private function tableAlias(): string
    {
        return $this->isIzlazna() ? 'ir' : 'ur';
    }

    /**
     * Pretraga u fd_ur (ulazne) / fd_ir (izlazne): broj BEZ crtice/godine, filter po godini i partneru.
     *
     * @return array{ok: bool, message?: string, data?: array<string, mixed>}
     */
    public function lookup(
        Project $project,
        string $broj,
        string $partnerNaziv,
        ?int $godinaOverride = null,
        ?string $partnerPib = null,
        ?int $appKooperantId = null
    ): array {
        $broj = trim($broj);
        if ($broj === '') {
            return ['ok' => false, 'message' => 'Unesite broj fakture.'];
        }

        $partnerNaziv = trim($partnerNaziv);
        if ($partnerNaziv === '') {
            return [
                'ok' => false,
                'message' => $this->isIzlazna()
                    ? 'Projekat nema investitora na ugovoru — PSIT pretraga nije moguća.'
                    : 'Izaberite kooperanta pre pretrage u PSIT.',
            ];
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

        $conn = 'sqlsrv_finance';
        $schema = $this->schemaPrefix($conn);
        $table = $this->invoiceTable();
        $alias = $this->tableAlias();

        $columns = $this->tableColumns($conn, $table);
        if ($columns === []) {
            return ['ok' => false, 'message' => "PSIT tabela „{$table}” nije pronađena ili nema kolona."];
        }

        $docColumns = $this->resolveDocSearchColumns($columns);
        if ($docColumns === []) {
            return ['ok' => false, 'message' => "U tabeli {$table} nema kolone broj_dokumenta / poziv_na_broj."];
        }

        $partnerFilter = $this->buildPartnerFilter($conn, $schema, $columns, $alias, $partnerNaziv, $partnerPib);
        if ($partnerFilter === null) {
            return [
                'ok' => false,
                'message' => 'Partner „' . $partnerNaziv . '” nije pronađen u PSIT-u (pretraga isključivo po nazivu/PIB-u, ID iz portala se ne koristi).',
            ];
        }

        $extraFilters = [$partnerFilter];
        if ($godina !== null) {
            $yearFilter = $this->buildYearFilter($columns, $alias, $godina);
            if ($yearFilter === null) {
                return ['ok' => false, 'message' => 'U PSIT tabeli nije pronađena kolona za godinu (godina ili datum).'];
            }
            $extraFilters[] = $yearFilter;
        }

        $fromSql = $this->baseFromSql($schema, $table, $alias, $columns, false);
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
                'message' => "Faktura nije pronađena u PSIT (broj „{$brojCore}”, partner).",
            ];
        }

        $row = $rows->sortByDesc(fn ($r) => $this->rowAmount($r))->first();

        return [
            'ok' => true,
            'data' => $this->mapRowToForm(
                $row,
                $brojCore,
                $godina ?? (int) date('Y'),
                $appKooperantId,
                $partnerNaziv
            ),
            'psit' => $this->mapRowToPreview($row),
        ];
    }

    /**
     * Lista postojećih faktura u PSIT (partner + godina) kada korisnik nije uneo broj.
     *
     * @return array{ok: bool, message?: string, items: list<array{bar: string, label: string, source: string}>}
     */
    public function listExisting(string $partnerNaziv, ?int $godinaOverride = null, ?string $partnerPib = null): array
    {
        $partnerNaziv = trim($partnerNaziv);
        if ($partnerNaziv === '') {
            return [
                'ok' => false,
                'message' => $this->isIzlazna()
                    ? 'Nema investitora na ugovoru.'
                    : 'Izaberite kooperanta.',
                'items' => [],
            ];
        }

        if (! $this->connectionConfigured()) {
            return ['ok' => false, 'message' => 'PSIT konekcija nije podešena.', 'items' => []];
        }

        $godina = $godinaOverride ?? (int) date('Y');
        $conn = 'sqlsrv_finance';
        $schema = $this->schemaPrefix($conn);
        $table = $this->invoiceTable();
        $alias = $this->tableAlias();

        $columns = $this->tableColumns($conn, $table);
        if ($columns === []) {
            return ['ok' => false, 'message' => "Tabela {$table} nije dostupna.", 'items' => []];
        }

        $docColumns = $this->resolveDocSearchColumns($columns);
        if ($docColumns === []) {
            return ['ok' => false, 'message' => 'Nema kolone za broj dokumenta.', 'items' => []];
        }

        $yearFilter = $this->buildYearFilter($columns, $alias, $godina);
        $partnerFilter = $this->buildPartnerFilter($conn, $schema, $columns, $alias, $partnerNaziv, $partnerPib);
        if ($yearFilter === null) {
            return ['ok' => false, 'message' => 'Nije moguće filtrirati listu po godini.', 'items' => []];
        }
        if ($partnerFilter === null) {
            return [
                'ok' => false,
                'message' => 'Partner „' . $partnerNaziv . '” nije pronađen u PSIT-u (pretraga po nazivu).',
                'items' => [],
            ];
        }

        $docCol = $docColumns[0];
        $brojExpr = "CAST({$alias}.{$docCol} AS NVARCHAR(255))";
        $fromSql = $this->baseFromSql($schema, $table, $alias, $columns, false);
        $selectCore = $this->buildSelectSql($fromSql, $alias, $columns, $docColumns);

        $whereParts = [$yearFilter['where'], $partnerFilter['where'], "{$brojExpr} IS NOT NULL", "{$brojExpr} <> ''"];
        $params = array_merge($yearFilter['params'], $partnerFilter['params']);

        $orderCol = $this->resolveColumn($columns, '', [
            'datum_racuna', 'datum_isporuke', 'fd_ur_id', 'fd_ir_id', 'datum',
        ]) ?? $docCol;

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
     * Broj fakture = tačan unos korisnika. Godina samo iz query parametra (opciono).
     *
     * @return array{broj: string, godina: ?int}
     */
    private function parseBrojGodina(string $raw, ?int $godinaOverride): array
    {
        $raw = trim($raw);

        // Razdvajanje broja i godine iz sufiksa (npr. 273-25) isključeno — traži se ceo unos.
        // if (preg_match('/^(.+?)-(\d{2,4})$/u', $raw, $m)) {
        //     $broj = trim($m[1]);
        //     if ($godinaOverride === null) {
        //         $godinaOverride = $this->normalizeGodina($m[2]);
        //     }
        //     return ['broj' => $broj, 'godina' => $godinaOverride];
        // }

        return ['broj' => $raw, 'godina' => $godinaOverride];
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
        if ($this->isIzlazna()) {
            $table = trim((string) env('DB_FIN_OUTGOING_INVOICE_TABLE', 'fd_ir'));

            return $table !== '' ? $table : 'fd_ir';
        }

        $table = trim((string) env('DB_FIN_INVOICE_TABLE', 'fd_ur'));

        return $table !== '' ? $table : 'fd_ur';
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
        $envKey = $this->isIzlazna()
            ? 'DB_FIN_OUTGOING_INVOICE_SEARCH_COLUMNS'
            : 'DB_FIN_INVOICE_SEARCH_COLUMNS';
        $envList = trim((string) env($envKey, ''));
        $candidates = $envList !== ''
            ? array_map('trim', explode(',', $envList))
            : array_filter([
                trim((string) env('DB_FIN_INVOICE_DOC_COLUMN', 'broj_dokumenta')),
                'broj_dokumenta',
                'poziv_na_broj',
                'spoljni_broj',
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

        foreach (['datum_racuna', 'datum_isporuke', 'datum_izdavanja', 'datum_dokumenta', 'datum', 'datum_promene'] as $dateCol) {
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
     * PSIT pp_poslovni_partner_id ≠ poslovni_partners.id u portalu.
     * Prvo pretraga u PSIT šifrarniku partnera po nazivu (i PIB-u), pa filter fd_ur/fd_ir po tim ID-jevima.
     *
     * @param  list<string>  $columns
     * @return array{where: string, params: list<mixed>}|null
     */
    private function buildPartnerFilter(
        string $conn,
        string $schema,
        array $columns,
        string $alias,
        string $partnerNaziv,
        ?string $partnerPib = null
    ): ?array {
        if (! in_array('pp_poslovni_partner_id', $columns, true)) {
            return null;
        }

        $psitPartnerIds = $this->findPsitPartnerIdsByName($conn, $schema, $partnerNaziv, $partnerPib);
        if ($psitPartnerIds === []) {
            return null;
        }

        $placeholders = implode(',', array_fill(0, count($psitPartnerIds), '?'));

        return [
            'where' => "{$alias}.pp_poslovni_partner_id IN ({$placeholders})",
            'params' => $psitPartnerIds,
        ];
    }

    /**
     * Pretraga partnera u PSIT bazi po nazivu / PIB-u (nikad po ID-u iz portala).
     *
     * @return list<int|string>
     */
    private function findPsitPartnerIdsByName(
        string $conn,
        string $schema,
        string $partnerNaziv,
        ?string $partnerPib = null
    ): array {
        $naziv = $this->normalizePartnerName($partnerNaziv);
        if ($naziv === '') {
            return [];
        }

        $pib = preg_replace('/\D+/', '', (string) $partnerPib);

        $sql = "
            SELECT p.pp_poslovni_partner_id AS id
            FROM {$schema}pp_poslovni_partner p
            WHERE LTRIM(RTRIM(p.naziv)) = ?
               OR p.naziv LIKE ?
        ";
        $params = [$naziv, '%' . $naziv . '%'];

        if ($pib !== '') {
            $sql .= "
               OR REPLACE(REPLACE(REPLACE(COALESCE(p.pib, ''), '-', ''), ' ', ''), '.', '') = ?
            ";
            $params[] = $pib;
        }

        try {
            $rows = DB::connection($conn)->select($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        return collect($rows)
            ->map(fn ($r) => $r->id ?? null)
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function normalizePartnerName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);

        return $name;
    }

    /**
     * @param  list<string>  $columns
     */
    private function baseFromSql(string $schema, string $table, string $alias, array $columns, bool $innerPartnerJoin = false): string
    {
        $has = fn (string $name): bool => in_array(strtolower($name), $columns, true);

        $joinType = $innerPartnerJoin ? 'INNER JOIN' : 'LEFT JOIN';
        $partnerJoin = '';
        foreach (['pp_poslovni_partner_id', 'poslovni_partner_id'] as $localCol) {
            if ($has($localCol)) {
                $partnerJoin = "{$joinType} {$schema}pp_poslovni_partner p ON p.pp_poslovni_partner_id = {$alias}.{$localCol}";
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
            $pick('spoljni_broj', ['spoljni_broj']),
            $pick('datum_naloga', ['datum_racuna', 'datum_isporuke', 'datum_izdavanja', 'datum_dokumenta', 'datum']),
            $pick('tip_naloga', ['fd_ur_tip_id', 'fd_ir_tip_id', 'konacni_racun', 'tip', 'tip_dokumenta']),
            $pick('datum_promene', ['datum_racuna', 'timestamp', 'datum_promene']),
            $pick('datum_nastanka_dpo', ['datum_isporuke', 'datum_za_pdv_obracun', 'datum_nastanka_dpo']),
            $pick('rok_placanja', ['rok_placanja', 'datum_valute', 'datum_placanja']),
            $pick('datum_valute', ['datum_valute', 'rok_placanja', 'datum_placanja']),
            $pick('opis', ['napomena', 'svrha', 'placeno_opis', 'opis', 'komentar'], "''"),
            $pick('valuta', ['valuta_placanja', 'valuta_sifra', 'valuta', 'oznaka_valute'], "'RSD'"),
        ];

        $totalExpr = $this->invoiceTotalAmountExpr($alias, $columns);
        if ($totalExpr !== null) {
            $parts[] = "{$totalExpr} AS vrednost_ukupno";
        } else {
            $parts[] = $pick('duguje', ['duguje', 'iznos', 'vrednost', 'ukupno']);
            $parts[] = $pick('potrazuje', ['potrazuje', 'iznos_bez_pdv', 'osnovica']);
        }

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
     * Pretraga broja dokumenta tačno po unosu (bez razdvajanja crtice/godine).
     *
     * @param  list<string>  $docColumns
     * @return array{where: string, params: list<mixed>}
     */
    private function buildDocSearchCondition(string $alias, array $docColumns, string $brojSearch, bool $like): array
    {
        $parts = [];
        $params = [];

        foreach ($docColumns as $col) {
            if ($like) {
                $parts[] = "CAST({$alias}.{$col} AS NVARCHAR(255)) LIKE ?";
                $params[] = '%' . $brojSearch . '%';
            } else {
                $parts[] = "CAST({$alias}.{$col} AS NVARCHAR(255)) = ?";
                $params[] = $brojSearch;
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
            ['datum_racuna', 'datum_isporuke', 'fd_ur_id', 'fd_ir_id', 'datum_izdavanja', 'datum']
        ) ?? $docColumns[0];

        $sql = $selectCore . '
            WHERE ' . implode(' AND ', $whereParts) . "
            ORDER BY {$alias}.{$orderCol} DESC
        ";

        return collect(DB::connection($conn)->select($sql, $params));
    }

    /**
     * Ukupan iznos fakture iz kolona osnovica/PDV (fd_ur / fd_ir).
     */
    private function invoiceTotalAmountExpr(string $alias, array $columns): ?string
    {
        $sumParts = [];
        foreach ([
            'iznos_sa_pravom_odbitka',
            'iznos_bez_prava_odbitka',
            'iznos_neoporeziv',
            'iznos_pdv_opsta_stopa',
            'iznos_pdv_posebna_stopa',
        ] as $col) {
            if (in_array($col, $columns, true)) {
                $sumParts[] = "COALESCE({$alias}.{$col}, 0)";
            }
        }

        if ($sumParts === []) {
            return null;
        }

        return '(' . implode(' + ', $sumParts) . ')';
    }

    private function rowAmount(object $row): float
    {
        $duguje = (float) ($row->duguje ?? 0);
        $potrazuje = (float) ($row->potrazuje ?? 0);

        // Ulazna (fd_ur): iznos za isplatu kooperantu = potražuje; izlazna (fd_ir): duguje.
        if ($this->isIzlazna()) {
            if ($duguje > 0) {
                return $duguje;
            }
            if ($potrazuje > 0) {
                return $potrazuje;
            }
        } else {
            if ($potrazuje > 0) {
                return $potrazuje;
            }
            if ($duguje > 0) {
                return $duguje;
            }
        }

        if (isset($row->vrednost_ukupno)) {
            $total = (float) $row->vrednost_ukupno;
            if ($total > 0) {
                return $total;
            }
        }

        return max($duguje, $potrazuje);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapRowToForm(
        object $row,
        string $brojCore,
        int $godina,
        ?int $appKooperantId = null,
        ?string $appPartnerNaziv = null
    ): array {
        $vrednost = $this->rowAmount($row);

        $opis = trim((string) ($row->opis ?? ''));
        $partnerNaziv = trim((string) ($appPartnerNaziv ?? $row->partner_naziv ?? ''));
        $displayBroj = (string) ($row->broj_dokumenta ?? $row->poziv_na_broj ?? '');
        if ($displayBroj === '') {
            $displayBroj = $brojCore;
        }

        $datumIzdavanja = $this->formatDate($row->datum_naloga ?? $row->datum_promene ?? null);
        $datumValuta = $this->formatDate(
            $row->rok_placanja
            ?? $row->datum_valute
            ?? null
        );
        $datumPrometa = $this->formatDate($row->datum_nastanka_dpo ?? $row->datum_isporuke ?? null);

        $valuta = $this->normalizeValutaPlacanja($row->valuta ?? null);

        $tip = $this->mapTipNaloga((string) ($row->tip_naloga ?? ''));

        // Zadrži tačan broj koji je korisnik uneo / izabrao (ne prepisuj PSIT formatom dokumenta).
        $bar = $brojCore !== '' ? $brojCore : $displayBroj;

        $naziv = $this->buildFormNaziv($opis, $partnerNaziv, $bar, $displayBroj, $tip);

        $partnerNazivOut = $partnerNaziv !== '' ? $partnerNaziv : trim((string) ($row->partner_naziv ?? ''));

        if (! $this->isIzlazna()) {
            $potrazuje = (float) ($row->potrazuje ?? 0);
            if ($potrazuje > 0) {
                $vrednost = $potrazuje;
            }
        }

        $duguje = isset($row->duguje) ? round((float) $row->duguje, 2) : null;
        $potrazuje = isset($row->potrazuje) ? round((float) $row->potrazuje, 2) : null;
        $vrednostUkupno = isset($row->vrednost_ukupno) ? round((float) $row->vrednost_ukupno, 2) : null;

        $payload = [
            'bar' => $bar,
            'naziv' => $naziv,
            'tip' => $tip,
            'datum_izdavanja' => $datumIzdavanja,
            'datum' => $datumValuta,
            'datum_naplate' => $datumPrometa,
            'valuta' => $valuta,
            'vrednost' => $vrednost > 0 ? round($vrednost, 2) : null,
            'duguje' => $duguje,
            'potrazuje' => $potrazuje,
            'vrednost_ukupno' => $vrednostUkupno,
            'opis' => $opis !== '' ? $opis : null,
            'partner_pib' => trim((string) ($row->partner_pib ?? '')) ?: null,
            'broj_naloga_psit' => trim((string) ($row->broj_naloga ?? '')) ?: null,
        ];

        if ($this->isIzlazna()) {
            $payload['investitor_id'] = $appKooperantId;
            $payload['investitor_naziv'] = $partnerNazivOut !== '' ? $partnerNazivOut : null;
        } else {
            $payload['kooperant_id'] = $appKooperantId;
            $payload['kooperant_naziv'] = $partnerNazivOut !== '' ? $partnerNazivOut : null;
        }

        return array_filter($payload, fn ($v) => $v !== null && $v !== '');
    }

    private function buildFormNaziv(
        string $opis,
        string $partnerNaziv,
        string $bar,
        string $displayBroj,
        ?string $tip
    ): string {
        if ($opis !== '') {
            return $opis;
        }

        $brojZaNaziv = $bar !== '' ? $bar : $displayBroj;

        if ($this->isIzlazna()) {
            $tipLabel = match ($tip) {
                'avans' => 'Avans',
                'privremena' => 'Privremena situacija',
                'konacna' => 'Konačna situacija',
                'racun' => 'Račun',
                default => 'Izlazna situacija',
            };

            $naziv = $tipLabel;
            if ($brojZaNaziv !== '') {
                $naziv .= ' br. ' . $brojZaNaziv;
            }
            if ($partnerNaziv !== '') {
                return $partnerNaziv . ' — ' . $naziv;
            }

            return $naziv !== '' ? $naziv : ('Račun ' . ($brojZaNaziv !== '' ? $brojZaNaziv : 'bez broja'));
        }

        if ($partnerNaziv !== '' && $brojZaNaziv !== '') {
            return $partnerNaziv . ' — ' . $brojZaNaziv;
        }

        return $brojZaNaziv !== '' ? ('Faktura ' . $brojZaNaziv) : 'Faktura';
    }

    /**
     * Svi relevantni podaci iz PSIT reda za prikaz u UI (ne za direktno čuvanje u formi).
     *
     * @return array<string, string>
     */
    private function mapRowToPreview(object $row): array
    {
        $preview = [];

        $stringFields = [
            'broj_dokumenta' => 'Broj dokumenta',
            'poziv_na_broj' => 'Poziv na broj',
            'spoljni_broj' => 'Spoljni broj',
            'tip_naloga' => 'Tip naloga (PSIT)',
            'partner_naziv' => 'Partner',
            'partner_pib' => 'PIB / OIB partnera',
            'valuta' => 'Valuta',
            'opis' => 'Napomena / opis',
        ];

        foreach ($stringFields as $key => $label) {
            $value = trim((string) ($row->{$key} ?? ''));
            if ($value !== '') {
                $preview[$label] = $value;
            }
        }

        $dateFields = [
            'datum_naloga' => 'Datum računa',
            'datum_promene' => 'Datum promene',
            'datum_nastanka_dpo' => 'Datum prometa (DPO)',
            'rok_placanja' => 'Rok plaćanja',
            'datum_valute' => 'Datum valute',
        ];

        foreach ($dateFields as $key => $label) {
            $formatted = $this->formatDateForPreview($row->{$key} ?? null);
            if ($formatted !== null) {
                $preview[$label] = $formatted;
            }
        }

        foreach ([
            'duguje' => 'Duguje',
            'potrazuje' => 'Potražuje',
            'vrednost_ukupno' => 'Ukupno (PSIT kolone PDV)',
        ] as $key => $label) {
            if (! isset($row->{$key})) {
                continue;
            }
            $amount = (float) $row->{$key};
            if ($amount != 0.0) {
                $valuta = strtoupper(trim((string) ($row->valuta ?? 'RSD'))) ?: 'RSD';
                $preview[$label] = number_format($amount, 2, ',', '.') . ' ' . $valuta;
            }
        }

        $iznos = $this->rowAmount($row);
        if ($iznos > 0) {
            $valuta = strtoupper(trim((string) ($row->valuta ?? 'RSD'))) ?: 'RSD';
            $preview['Iznos za unos (vrednost)'] = number_format($iznos, 2, ',', '.') . ' ' . $valuta;
        }

        return $preview;
    }

    private function formatDateForPreview(mixed $value): ?string
    {
        $iso = $this->formatDate($value);
        if ($iso === null) {
            return null;
        }
        $ts = strtotime($iso);

        return $ts !== false ? date('d.m.Y', $ts) : $iso;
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
            ->visibleInLists()
            ->where(function ($q) use ($naziv) {
                $q->where('naziv', $naziv)
                    ->orWhere('naziv', 'like', '%'.$naziv.'%');
            })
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
        if (str_contains($t, 'racun') || str_contains($t, 'račun') || str_contains($t, 'faktur')) {
            return 'racun';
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

    /**
     * Valuta plaćanja na fakturi. Ulazne fakture (fd_ur) — isplata kooperantu u RSD.
     */
    private function normalizeValutaPlacanja(mixed $raw): string
    {
        if (! $this->isIzlazna()) {
            return 'RSD';
        }

        $v = strtoupper(trim((string) ($raw ?? '')));
        if (in_array($v, ['RSD', 'EUR', 'USD'], true)) {
            return $v;
        }

        return 'RSD';
    }
}
