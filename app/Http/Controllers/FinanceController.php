<?php

namespace App\Http\Controllers;

use App\Models\AccountMapping;
use App\Models\Konto;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

class FinanceController extends Controller
{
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
     * Bilans uspeha: FIN stavke grupisane po mapiranju iz account_mappings (naziv konta = description).
     */
    public function bilansUspeha(Request $request)
    {
        $filters = $request->validate([
            'compare_years' => 'nullable|boolean',
            'datum_od' => 'nullable|date',
            'datum_do' => 'nullable|date',
            'status' => 'nullable|string|max:50',
            'tip' => 'nullable|string|max:50',
            'partner' => 'nullable|string|max:120',
            'pib' => 'nullable|string|max:30',
            'broj_naloga' => 'nullable|string|max:60',
            'oj' => 'nullable|string|max:120',
            'opis' => 'nullable|string|max:200',
        ]);

        $compareYears = (bool) ($filters['compare_years'] ?? false);

        // Default behavior: if user didn't provide a date range, show current year.
        if (empty($filters['datum_od']) && empty($filters['datum_do'])) {
            $y = (int) now()->format('Y');
            $filters['datum_od'] = "{$y}-01-01";
            $filters['datum_do'] = "{$y}-12-31";
        }

        $stavke = collect();
        if (Schema::hasTable('account_mappings')) {
            $q = AccountMapping::query()->orderBy('aop_code');
            if (Schema::hasColumn('account_mappings', 'report_type')) {
                $q->bilansUspeha();
            } else {
                $q->whereIn('aop_code', [
                    '1002', '1005', '1011', '1014', '1015', '1016', '1022', '1024', '1028', '1030',
                    '1034', '1035', '1041', '1042',
                ]);
            }
            $stavke = $q->get();
        }

        // Mapiranje: ključevi su "description" (naziv stavke bilansa), a vrednosti su prefiksi konta (npr 60, 660, 01).
        $mapDescToPrefixes = [];
        foreach ($stavke as $s) {
            $desc = (string) ($s->description ?? '');
            if ($desc === '') continue;
            $raw = (string) ($s->account_group ?? '');
            $parts = array_filter(array_map('trim', preg_split('/[,\\/]+/', $raw) ?: []));
            foreach ($parts as $p) {
                // izvuci samo brojeve iz dela (npr. "28 (deo)" -> "28")
                $digits = preg_replace('/[^0-9]/', '', $p);
                if ($digits === null || $digits === '') continue;
                $mapDescToPrefixes[$desc] ??= [];
                if (!in_array($digits, $mapDescToPrefixes[$desc], true)) {
                    $mapDescToPrefixes[$desc][] = $digits;
                }
            }
        }
        foreach ($mapDescToPrefixes as &$arr) {
            // duži prefiksi prvi (660 pre 66)
            usort($arr, fn ($a, $b) => strlen($b) <=> strlen($a));
        }
        unset($arr);

        // FIN: grupisano kao na /finansije/konto (grupisano_konto), pa zatim mapiranje u bilans uspeha.
        $conn = 'sqlsrv_finance';
        $dbName = (string) (config("database.connections.$conn.database") ?? '');
        $dbName = $dbName !== '' ? $dbName : 'mAS2';
        $schema = $dbName . '.dbo.';

        $where = [];
        $params = [];
        if (!empty($filters['datum_od'])) {
            $where[] = "n.datum >= ?";
            $params[] = $filters['datum_od'];
        }
        if (!empty($filters['datum_do'])) {
            $where[] = "n.datum <= ?";
            $params[] = $filters['datum_do'];
        }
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
        $yearCols = [];
        try {
            // Determine year columns for comparative mode
            if ($compareYears) {
                $years = [];
                try {
                    if (!empty($filters['datum_od']) && !empty($filters['datum_do'])) {
                        $y1 = (int) substr((string) $filters['datum_od'], 0, 4);
                        $y2 = (int) substr((string) $filters['datum_do'], 0, 4);
                        if ($y1 > 0 && $y2 > 0) {
                            $min = min($y1, $y2);
                            $max = max($y1, $y2);
                            for ($y = $min; $y <= $max; $y++) $years[] = $y;
                        }
                    }
                    if (empty($years)) {
                        $yearsSql = "SELECT DISTINCT TOP 3 YEAR(n.datum) AS y {$fromSql} {$whereSql} ORDER BY YEAR(n.datum) DESC";
                        $yrs = collect(DB::connection($conn)->select($yearsSql, $params))
                            ->map(fn ($r) => (int) ($r->y ?? 0))
                            ->filter(fn ($y) => $y > 0)
                            ->values()
                            ->all();
                        $years = array_reverse($yrs); // ascending
                    }
                } catch (\Throwable $e) {
                    $years = [];
                }
                $yearCols = array_values(array_unique(array_filter(array_map('intval', $years), fn ($y) => $y > 0)));
                sort($yearCols);
            }

            $yearSelect = '';
            foreach ($yearCols as $y) {
                $y = (int) $y;
                if ($y <= 0) continue;
                $yearSelect .= ",
                    SUM(CASE WHEN YEAR(n.datum) = {$y} THEN COALESCE(s.duguje, 0) ELSE 0 END) AS duguje_{$y},
                    SUM(CASE WHEN YEAR(n.datum) = {$y} THEN COALESCE(s.potrazuje, 0) ELSE 0 END) AS potrazuje_{$y}
                ";
            }

            $selectSql = "
                SELECT
                    k.broj AS konto_broj,
                    MAX(k.naziv) AS konto_naziv,
                    COUNT(1) AS stavki,
                    SUM(COALESCE(s.duguje, 0)) AS duguje,
                    SUM(COALESCE(s.potrazuje, 0)) AS potrazuje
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

        // Grupisanje konta po mapiranju iz account_mappings.
        $groups = collect();
        foreach ($kontoAggRows as $r) {
            $kontoBroj = (string) ($r->konto_broj ?? '');
            if ($kontoBroj === '') continue;

            $matchedDesc = null;
            foreach ($mapDescToPrefixes as $desc => $prefixes) {
                foreach ($prefixes as $pref) {
                    if ($pref !== '' && Str::startsWith($kontoBroj, $pref)) {
                        $matchedDesc = $desc;
                        break 2;
                    }
                }
            }
            if ($matchedDesc === null) {
                continue; // nije deo bilansa uspeha po mapiranju
            }
            $groups[$matchedDesc] ??= collect();
            $groups[$matchedDesc]->push($r);
        }

        // Stabilan redosled: kao u tabeli mapiranja (aop_code asc)
        $orderedDescs = $stavke->pluck('description')->filter()->unique()->values()->all();
        $groups = collect($orderedDescs)->mapWithKeys(function ($d) use ($groups) {
            return [$d => ($groups[$d] ?? collect())];
        })->filter(fn ($rows) => $rows->isNotEmpty());

        $totalsByDesc = $groups->map(function ($rows) {
            return (object) [
                'stavki' => (int) $rows->sum(fn ($r) => (int) ($r->stavki ?? 0)),
                'duguje' => (float) $rows->sum(fn ($r) => (float) ($r->duguje ?? 0)),
                'potrazuje' => (float) $rows->sum(fn ($r) => (float) ($r->potrazuje ?? 0)),
            ];
        });

        return view('finances.bilans-uspeha', [
            'stavke' => $stavke,
            'groups' => $groups,
            'totalsByDesc' => $totalsByDesc,
            'filters' => $filters,
            'compareYears' => $compareYears,
            'yearCols' => $yearCols,
            'error' => $error,
        ]);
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
        $data = $request->validate([
            'konto' => 'nullable|string|max:50',
            'datum_od' => 'nullable|date',
            'datum_do' => 'nullable|date',
            'status' => 'nullable|string|max:50',
            'tip' => 'nullable|string|max:50',
            'partner' => 'nullable|string|max:120',
            'pib' => 'nullable|string|max:30',
            'broj_naloga' => 'nullable|string|max:60',
            'oj' => 'nullable|string|max:120',
            'opis' => 'nullable|string|max:200',
            'view' => 'nullable|string|in:detaljno,grupisano_konto,grupisano_grupa,grupisano_nalog',
            'compare_years' => 'nullable|boolean',
            'per_page' => 'nullable|integer|min:10|max:200',
            'page' => 'nullable|integer|min:1',
        ]);

        $viewMode = (string) ($data['view'] ?? 'detaljno');
        $compareYears = (bool) ($data['compare_years'] ?? false);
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

        if (!empty($data['konto'])) {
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
        if (!empty($data['oj'])) {
            $where[] = "o.naziv LIKE ?";
            $params[] = '%' . $data['oj'] . '%';
        }
        if (!empty($data['opis'])) {
            $where[] = "s.opis LIKE ?";
            $params[] = '%' . $data['opis'] . '%';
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
                        $yearsSql = "SELECT DISTINCT TOP 3 YEAR(n.datum) AS y {$fromSql} {$whereSql} ORDER BY YEAR(n.datum) DESC";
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

            $countSql = "SELECT COUNT(1) AS c FROM (SELECT {$groupExpr} AS g {$fromSql} {$whereSql} GROUP BY {$groupExpr}) x";
            $selectSql = "
                SELECT
                    {$groupExpr} AS {$groupAlias},
                    MAX(k.naziv) AS konto_naziv,
                    COUNT(1) AS stavki,
                    SUM(COALESCE(s.duguje, 0)) AS duguje,
                    SUM(COALESCE(s.potrazuje, 0)) AS potrazuje
                    {$yearSelect}
                {$fromSql}
                {$whereSql}
                GROUP BY {$groupExpr}
                ORDER BY {$groupExpr} ASC
                OFFSET ? ROWS FETCH NEXT ? ROWS ONLY
            ";
        } else {
            $countSql = "SELECT COUNT(1) AS c {$fromSql} {$whereSql}";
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

                    k.broj AS konto_broj,
                    k.naziv AS konto_naziv,

                    p.naziv AS partner_naziv,
                    p.pib,
                    p.mesto,

                    o.naziv AS organizaciona_jedinica
                {$fromSql}
                {$whereSql}
                ORDER BY n.datum DESC, s.rb
                OFFSET ? ROWS FETCH NEXT ? ROWS ONLY
            ";
        }

        $rows = collect();
        $total = 0;
        $error = null;
        try {
            $row = DB::connection($conn)->selectOne($countSql, $params);
            $total = (int) ($row->c ?? 0);

            $selectParams = array_merge($params, [$offset, $perPage]);
            $rows = collect(DB::connection($conn)->select($selectSql, $selectParams));
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        $paginator = new LengthAwarePaginator(
            $rows,
            $total,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('finances.konto-stavke', [
            'rows' => $paginator,
            'filters' => $data,
            'error' => $error,
            'viewMode' => $viewMode,
            'compareYears' => $compareYears,
        ]);
    }
}
