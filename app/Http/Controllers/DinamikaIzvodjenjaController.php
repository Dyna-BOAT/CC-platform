<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Log;
use App\Imports\DinamikaIzvodjenjaImport;
use App\Models\DinamikaIzvodjenja;
use App\Models\PlanUgovaranja;
use App\Models\Project;
use App\Http\Adapter\TenderStorage;
use App\Services\Dinamika\DinamikaZavisnostLinker;
use App\Services\Dinamika\DinamikaPlanLinkFromPreviousVersion;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class DinamikaIzvodjenjaController extends Controller
{
    public function showImportForm()
    {
        return view('dinamika.import');
    }

    // public function import(Request $request)
    // {
    //     $request->validate([
    //         'file' => 'required|mimes:xlsx,xls,csv'
    //     ]);

    //     $verzija = 1;

    //     // Nađemo poslednju verziju dinamike za projekat
    //     $poslednja = DinamikaIzvodjenja::where('project_id', $request->project_id)
    //         ->orderBy('verzija_br', 'desc')
    //         ->first();

    //     if ($poslednja) {
    //         $verzija = $poslednja->verzija_br ?? 0;
    //     }

    //     try {
    //         Excel::import(new DinamikaIzvodjenjaImport([
    //             'project_id' => $request->project_id,
    //             'tender_id' => $request->tender_id,
    //             'user_id' => Auth::id(),
    //             'plan_ugovaranja_id' => $request->plan_ugovaranja_id ?? null,
    //             'verzija_br' => $verzija,
    //         ]), $request->file('file'));
    //     } catch (\Throwable $th) {
    //         dd($th->getMessage());
    //     }

    //     // Dohvatimo sve nove stavke dinamike u ovom projektu i verziji
    //     $dinamika = DinamikaIzvodjenja::where('project_id', $request->project_id)
    //         ->where('verzija_br', $verzija)
    //         ->get();

    //     foreach ($dinamika as $item) {
    //         // Pronađi PlanUgovaranja na osnovu hijerarhije:
    //         // prvo po poziciji, ako postoji
    //         $query = PlanUgovaranja::where('project_id', $request->project_id);

    //         if ($item->pozicija_radova_id) {
    //             $query->where('pozicija_radova_id', $item->pozicija_radova_id);
    //         } elseif ($item->vrsta_radova_id) {
    //             $query->where('vrsta_radova_id', $item->vrsta_radova_id)
    //                 ->whereNull('pozicija_radova_id');
    //         } elseif ($item->grupa_radova_id) {
    //             $query->where('grupa_radova_id', $item->grupa_radova_id)
    //                 ->whereNull('vrsta_radova_id')
    //                 ->whereNull('pozicija_radova_id');
    //         }

    //         $plan = $query->first();

    //         if ($plan) {
    //             // Update postojećeg plana
    //             $plan->update([
    //                 'pocetak_ir' => $item->pocetak_ir,
    //                 'kraj_ir' => $item->kraj_ir,
    //                 'grupa_radova_id' => $item->grupa_radova_id,
    //                 'vrsta_radova_id' => $item->vrsta_radova_id,
    //                 'pozicija_radova_id' => $item->pozicija_radova_id,
    //                 'opis_radova' => $item->opis_radova,
    //                 'vrednost_radova' => $item->vrednost_radova,
    //                 'napomene' => $item->napomene,
    //                 'verzija_dinamike_br' => $verzija + 1,
    //             ]);
    //         } else {
    //             // Kreiramo novi PlanUgovaranja
    //             PlanUgovaranja::create([
    //                 'project_id' => $item->project_id,
    //                 'grupa_radova_id' => $item->grupa_radova_id,
    //                 'vrsta_radova_id' => $item->vrsta_radova_id,
    //                 'pozicija_radova_id' => $item->pozicija_radova_id,
    //                 'opis_radova' => $item->opis_radova,
    //                 'pocetak_ir' => $item->pocetak_ir,
    //                 'kraj_ir' => $item->kraj_ir,
    //                 'vrednost_radova' => $item->vrednost_radova,
    //                 'napomene' => $item->napomene,
    //                 'verzija_dinamike_br' => $verzija + 1,
    //                 'user_id' => Auth::id(),
    //                 'tender_id' => $request->tender_id ?? null,
    //             ]);
    //         }
    //     }

    //     return redirect()->back()->with('success', 'Uspešno uvezeni podaci iz Excela!');
    // }

    public function import(Request $request)
    {
        $request->validate([
            'project_id' => 'required|exists:projects,id',
            'file' => 'required|mimes:xlsx,xls,csv'
        ]);

        // Pronađi poslednju verziju za ovaj projekat
        $poslednja = DinamikaIzvodjenja::where('project_id', $request->project_id)
            ->orderBy('verzija_br', 'desc')
            ->first();

        // Nova verzija je poslednja + 1, ili 1 ako je prvi import
        $novaVerzija = $poslednja ? ($poslednja->verzija_br + 1) : 1;
        $staraVerzija = $poslednja?->verzija_br;

        // Sačuvaj fajl na Google Drive
        $uploadedFile = $request->file('file');
        $originalFileName = $uploadedFile->getClientOriginalName();
        $project = Project::find($request->project_id);
        
        // Kreiraj naziv fajla sa verzijom
        $fileName = "Dinamika_V{$novaVerzija}_" . now()->format('Y-m-d') . "_" . $originalFileName;
        
        // Upload na Google Drive via TenderStorage adapter
        $tenderStorage = new TenderStorage();
        $folderPath = "4.0 Izvođenje/4.07 Dinamički planovi/4.07.3 Importi za plan ugovaranja";

        try {
            $uploaded = $tenderStorage->uploadFile($folderPath, $uploadedFile);
            $fileId = $uploaded['file_id'] ?? null;
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Greška pri uploadovanju fajla na Google Drive: ' . $e->getMessage());
        }

        try {
            $baseExtra = [
                'project_id' => $request->project_id,
                'tender_id' => $request->tender_id,
                'user_id' => Auth::id(),
                'plan_ugovaranja_id' => $request->plan_ugovaranja_id ?? null,
                'verzija_br' => $novaVerzija,
                'previous_verzija_br' => $staraVerzija,
                'import_file_name' => $fileName,
                'import_file_google_id' => $fileId,
                'import_date' => now(),
                // Prefer plan values from the imported row when present
                'prefer_imported_plan_data' => true,
            ];

            $uploaded = $request->file('file');
            $ext = strtolower($uploaded->getClientOriginalExtension() ?: '');

            // CSV in SR locale is often ';' delimited. Try ';' first, then ','.
            $importsToTry = [];
            if ($ext === 'csv') {
                $importsToTry[] = new DinamikaIzvodjenjaImport($baseExtra + ['csv_delimiter' => ';']);
                $importsToTry[] = new DinamikaIzvodjenjaImport($baseExtra + ['csv_delimiter' => ',']);
            } else {
                $importsToTry[] = new DinamikaIzvodjenjaImport($baseExtra);
            }

            $import = null;
            foreach ($importsToTry as $candidate) {
                Excel::import($candidate, $uploaded);
                $st = $candidate->stats();
                $import = $candidate;
                if (($st['imported'] ?? 0) > 0) break;
            }
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', 'Greška pri importu dinamike: ' . $e->getMessage());
        }

        $stats = method_exists($import, 'stats') ? $import->stats() : null;
        if (is_array($stats) && (($stats['imported'] ?? 0) <= 0)) {
            $msg = 'Import završen, ali nijedan red nije upisan. Proveri header i obaveznu kolonu sifra.';
            $msg .= ' (rows=' . (int)($stats['rows'] ?? 0) . ', skipped=' . (int)($stats['skipped'] ?? 0) . ')';
            if (!empty($stats['skip_reasons']) && is_array($stats['skip_reasons'])) {
                arsort($stats['skip_reasons']);
                $top = array_slice($stats['skip_reasons'], 0, 5, true);
                $pairs = [];
                foreach ($top as $k => $v) $pairs[] = $k . '=' . $v;
                if (!empty($pairs)) $msg .= ' reasons: ' . implode(', ', $pairs) . '.';
            }
            if (!empty($stats['first_row_keys']) && is_array($stats['first_row_keys'])) {
                $msg .= ' headers: ' . implode(' | ', array_slice($stats['first_row_keys'], 0, 12)) . (count($stats['first_row_keys']) > 12 ? ' | ...' : '') . '.';
            }
            if (!empty($stats['first_row_sample']) && is_array($stats['first_row_sample'])) {
                $sampleBits = [];
                foreach (['sifra', 'sifra_ugovaranja', 'wbs_kod', 'opis_aktivnosti'] as $sk) {
                    if (!array_key_exists($sk, $stats['first_row_sample'])) {
                        continue;
                    }
                    $sv = $stats['first_row_sample'][$sk];
                    $sv = $sv === null || $sv === '' ? '(prazno)' : (is_scalar($sv) ? (string) $sv : json_encode($sv));
                    $sampleBits[] = $sk.'='.$sv;
                }
                if ($sampleBits !== []) {
                    $msg .= ' prvi red: ' . implode(', ', $sampleBits) . '.';
                }
            }
            return redirect()->back()->with('warning', $msg);
        }

        // NOVO PRAVILO: import dinamike NE radi automatsko uparivanje sa Planom ugovaranja.
        // Import samo kreira novu verziju stavki dinamike; uparivanje se radi kasnije ručno
        // na strani "Plan podugovaranja po fazama".
        $success = 'Uspešno uvezeni podaci iz Excela! (postojeće veze sa planom se prenose sa prethodne verzije; nove stavke plana se ne kreiraju)';
        if (is_array($stats)) {
            $success .= ' (rows=' . (int)($stats['rows'] ?? 0) . ', imported=' . (int)($stats['imported'] ?? 0) . ', skipped=' . (int)($stats['skipped'] ?? 0) . ')';
        }
        try {
            $linked = app(DinamikaZavisnostLinker::class)->rebuildForVersion(
                (int) $request->project_id,
                (int) $novaVerzija
            );
            $success .= ' Veze: '.(int) $linked['linked'].' povezanih'
                .((int) $linked['unresolved'] > 0 ? ', '.(int) $linked['unresolved'].' nerešenih ID-jeva' : '').'.';
        } catch (Throwable $e) {
            report($e);
            $success .= ' (povezivanje prethodnika/naslednika nije uspelo)';
        }
        if ($novaVerzija > 1) {
            try {
                $relink = app(DinamikaPlanLinkFromPreviousVersion::class)->relink(
                    (int) $request->project_id,
                    (int) $novaVerzija,
                    (int) $staraVerzija
                );
                $success .= ' Plan: prepoznato '.$relink['matched']
                    .', preneto '.$relink['linked'].' veza'
                    .', nije prepoznato '.$relink['unmatched'].'.';
            } catch (Throwable $e) {
                report($e);
                $success .= ' (prenos veza sa planom iz prethodne verzije nije uspeo)';
            }
        }
        return redirect()->back()->with('success', $success);
    }
}
