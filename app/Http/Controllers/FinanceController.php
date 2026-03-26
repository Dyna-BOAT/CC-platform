<?php

namespace App\Http\Controllers;

use App\Models\Konto;
use App\Models\Project;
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

    public function finansijskiPresek(Project $project)
    {
        // SQL Server: prikaz svih stavki knjiženja za zavodni broj projekta
        $zavodniBroj = trim((string) ($project->zavodni_broj ?? ''));

        // Minimalni test: prvih 10 redova iz fk_kp_konto (da potvrdimo konekciju i upit)
        $debugKontoRows = collect();
        $debugKontoError = null;
        try {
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
