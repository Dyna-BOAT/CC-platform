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
            try {
                $plan = PlanUgovaranja::where('project_id', $item->project_id)
                    ->where('grupa_radova_id', $item->grupa_radova_id)
                    ->where('vrsta_radova_id', $item->vrsta_radova_id)
                    ->where('pozicija_radova_id', $item->pozicija_radova_id)
                    ->first();
                if ($plan) {
                    // Sačuvaj stare vrednosti za istoriju pre nego što ažuriraš
                    \App\Models\DinamikaIzvodjenjaHistory::create([
                        'plan_ugovaranja_id' => $plan->id,
                        'verzija_br' => $verzija,
                        'pocetak_ir_old' => $plan->pocetak_ir,
                        'kraj_ir_old' => $plan->kraj_ir,
                        'opis_radova_old' => $plan->opis_radova,
                        'vrednost_radova_old' => $plan->vrednost_radova,
                        'napomene_old' => $plan->napomene,
                        'pocetak_ir_new' => $item->pocetak_ir,
                        'kraj_ir_new' => $item->kraj_ir,
                        'opis_radova_new' => $item->opis_radova,
                        'vrednost_radova_new' => $item->vrednost_radova,
                        'napomene_new' => $item->napomene,
                        'change_type' => 'import',
                        'user_id' => Auth::id(),
                    ]);
                    
                    // Update samo polja iz Excel-a, čuva relacije i podatke iz forme
                    $updateData = [];
                    
                    // Samo ažuriraj ako ima vrednost u Excel-u, inače čuva postojeću
                    if ($item->pocetak_ir) {
                        $updateData['pocetak_ir'] = $item->pocetak_ir;
                    }
                    if ($item->kraj_ir) {
                        $updateData['kraj_ir'] = $item->kraj_ir;
                    }
                    if ($item->opis_radova) {
                        $updateData['opis_radova'] = $item->opis_radova;
                    }
                    if ($item->vrednost_radova) {
                        $updateData['vrednost_radova'] = $item->vrednost_radova;
                    }
                    if ($item->napomene) {
                        $updateData['napomene'] = $item->napomene;
                    }
                    
                    $updateData['verzija_dinamike_br'] = $item->verzija_br + 1;
                    
                    $plan->update($updateData);
                    // NE AŽURIRAJ - čuvaj relacije i podatke iz forme:
                    // - kooperant (unešen kroz formu)
                    // - status (unešen kroz formu)
                    // - potpisivanje_ugovora (unešen kroz formu)
                    // - krajnji_datum_odobrenje_podizvodjaca (unešen kroz formu)
                    // - angazovanje (unešen kroz formu)
                    // - odobrena_ponuda_id (sačuvana relacija)
                    // - files (dokumenta - sačuvana relacija)
                } else {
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
                    // Za nove stavke nema istorije (nema "starih" vrednosti)
                }
            } catch (Throwable $e) {
                dd($e);
            }
        }
        return redirect()->back()->with('success', 'Uspešno uvezeni podaci iz Excela!');
    }
}
