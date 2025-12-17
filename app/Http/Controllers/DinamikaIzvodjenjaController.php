<?php

namespace App\Http\Controllers;

use App\Imports\DinamikaIzvodjenjaImport;
use App\Models\DinamikaIzvodjenja;
use App\Models\PlanUgovaranja;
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
            'file' => 'required|mimes:xlsx,xls,csv'
        ]);
         $verzija = 1;

        $poslednja = DinamikaIzvodjenja::where('project_id', $request->project_id)
            ->orderBy('verzija_br', 'desc')
            ->first();

        if ($poslednja) {
            $verzija = $poslednja->verzija_br ?? 0;
        }

        try {
            Excel::import(new DinamikaIzvodjenjaImport([
                'project_id' => $request->project_id,
                'tender_id' => $request->tender_id,
                'user_id' => Auth::id(),
                'plan_ugovaranja_id' => $request->plan_ugovaranja_id ?? null,
                'verzija_br' => $verzija,
            ]), $request->file('file'));
        } catch (\Maatwebsite\Excel\Excel $th) {

            dd($th->getMessage());
        }

          $dinamika = DinamikaIzvodjenja::where('project_id', $request->project_id)
                ->where('verzija_br', $verzija)
                ->get();
                // dd($dinamika);

            foreach ($dinamika as $item) {
                // dd($item);
                // Ovde sada verzirati PLan_ugovaranja
                $plan = PlanUgovaranja::where('pozicija_radova_id', $item->pozicija_radova_id)
                    ->where('project_id', $request->project_id)
                    ->first();
                if ($plan) {
                    // Update plana ugovaranja na osnovu dinamike
                    $plan->pocetak_ir = $item->pocetak_ir;
                    $plan->kraj_ir = $item->kraj_ir;
                    $plan->grupa_radova_id = $item->grupa_radova_id;
                    $plan->vrsta_radova_id = $item->vrsta_radova_id;
                    $plan->pozicija_radova_id = $item->pozicija_radova_id;
                    $plan->opis_radova = $item->opis_radova;
                    $plan->vrednost_radova = $item->vrednost_radova;
                    $plan->napomene = $item->napomene;
                    $plan->verzija_dinamike_br = $verzija + 1;
                    $plan->update();
                } else {
                    // Ako plan ne postoji, kreiramo novi red
                    try {
                        PlanUgovaranja::create([
                        'project_id' => $item->project_id,
                        'grupa_radova_id' => $item->grupa_radova_id,
                        'vrsta_radova_id' => $item->vrsta_radova_id,
                        'pozicija_radova_id' => $item->pozicija_radova_id,
                        'opis_radova' => $item->opis_radova,
                        'pocetak_ir' => $item->pocetak_ir,
                        'kraj_ir' => $item->kraj_ir,
                        'vrednost_radova' => $item->vrednost_radova,
                        'napomene' => $item->napomene,
                        'verzija_dinamike_br' => $verzija + 1,
                        'user_id' => Auth::id(),
                        'tender_id' => $request->tender_id ?? null,
                    ]);
                    }catch(Throwable $e) {
                        dd($e);
                    }
                }
            }
        return redirect()->back()->with('success', 'Uspešno uvezeni podaci iz Excela!');
    }
}
