<?php

namespace App\Http\Controllers;

use App\Models\Konto;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
}
