<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Log;
use App\Imports\DinamikaIzvodjenjaImport;
use App\Models\DinamikaIzvodjenja;
use App\Models\PlanUgovaranja;
use App\Models\Project;
use App\Http\Adapter\TenderStorage;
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
            Excel::import(new DinamikaIzvodjenjaImport([
                'project_id' => $request->project_id,
                'tender_id' => $request->tender_id,
                'user_id' => Auth::id(),
                'plan_ugovaranja_id' => $request->plan_ugovaranja_id ?? null,
                'verzija_br' => $novaVerzija,
                'import_file_name' => $fileName,
                'import_file_google_id' => $fileId,
                'import_date' => now(),
                // Prefer plan values from the imported row when present
                'prefer_imported_plan_data' => true,
            ]), $request->file('file'));
        } catch (\Maatwebsite\Excel\Excel $th) {

            dd($th->getMessage());
        }

        $dinamika = DinamikaIzvodjenja::where('project_id', $request->project_id)
            ->where('verzija_br', $novaVerzija)
            ->get();

        // Process rows where the row itself represents the plan (sifra == sifra_ugovaranja)
        // before other category rows. This ensures that when multiple dinamika rows exist
        // for the same sifra_ugovaranja, the plan is updated from the exact import row.
        $dinamika = $dinamika->sortByDesc(function ($d) {
            $s = trim((string)($d->sifra ?? ''));
            $su = trim((string)($d->sifra_ugovaranja ?? ''));
            return ($s !== '' && $su !== '' && $s === $su) ? 1 : 0;
        })->values();
        // dd($dinamika);

        foreach ($dinamika as $item) {
            // If this dinamika row itself represents the plan (its `sifra` equals `sifra_ugovaranja`),
            // prefer updating/creating the plan from this row directly. This avoids picking dates
            // from other category rows when multiple rows exist for the same sifra_ugovaranja.
            try {
                if (!empty($item->sifra) && !empty($item->sifra_ugovaranja) && trim($item->sifra) === trim($item->sifra_ugovaranja)) {
                    $plan = PlanUgovaranja::where('project_id', $item->project_id)
                        ->where('sifra_ugovaranja', $item->sifra_ugovaranja)
                        ->first();

                    // Ako postoji plan, ali mu se "napomena" (prvi token) razlikuje od nove,
                    // tretiramo ovo kao novu stavku (ne ažuriramo postojeću).
                    if ($plan) {
                        $oldToken = '';
                        if (!empty($plan->napomene)) {
                            $oldToken = trim(strtolower(explode(',', $plan->napomene, 2)[0] ?? ''));
                        }
                        $newToken = '';
                        if (!empty($item->napomene)) {
                            $newToken = trim(strtolower(explode(',', $item->napomene, 2)[0] ?? ''));
                        }
                        if ($oldToken !== '' && $newToken !== '' && $oldToken !== $newToken) {
                            $plan = null;
                        }
                    }

                    if ($plan) {
                        // Save history
                        \App\Models\DinamikaIzvodjenjaHistory::create([
                            'plan_ugovaranja_id' => $plan->id,
                            'verzija_br' => $novaVerzija,
                            'pocetak_ir_old' => $plan->pocetak_ir,
                            'kraj_ir_old' => $plan->kraj_ir,
                            'opis_radova_old' => $plan->opis_radova,
                            'vrednost_radova_old' => $plan->vrednost_radova,
                            'napomene_old' => $plan->napomene,
                            'pocetak_ir_new' => $item->pocetak_ir,
                            'kraj_ir_new' => $item->kraj_ir,
                            'opis_radova_new' => $item->opis_radova,
                            'vrednost_radova_new' => $item->planirana_vrednost_radova,
                            'napomene_new' => $item->napomene,
                            'change_type' => 'import',
                            'user_id' => Auth::id(),
                        ]);

                        $updateData = [];
                        if ($item->pocetak_ir) $updateData['pocetak_ir'] = $item->pocetak_ir;
                        if ($item->kraj_ir) $updateData['kraj_ir'] = $item->kraj_ir;
                        if ($item->opis_radova) $updateData['opis_radova'] = $item->opis_radova;
                        if ($item->planirana_vrednost_radova) $updateData['vrednost_radova'] = $item->planirana_vrednost_radova;
                        if ($item->napomene) $updateData['napomene'] = $item->napomene;
                        $updateData['verzija_dinamike_br'] = $novaVerzija;

                        $plan->update($updateData);

                        // Uveži dinamiku eksplicitno na plan (FK) da bi relacija $plan->dinamike radila pouzdano
                        if (empty($item->plan_ugovaranja_id) || $item->plan_ugovaranja_id !== $plan->id) {
                            $item->plan_ugovaranja_id = $plan->id;
                            $item->save();
                        }

                        // Ako postoji odobrena ponuda vezana za staru dinamiku (po sifri_ugovaranja / napomeni),
                        // prenesi je na novu verziju dinamike i plan.
                        if ($staraVerzija) {
                            $stariRedovi = DinamikaIzvodjenja::where('project_id', $item->project_id)
                                ->where('verzija_br', $staraVerzija)
                                ->where('sifra_ugovaranja', $item->sifra_ugovaranja)
                                ->get();

                            $odobrenaListaId = $stariRedovi->pluck('odobrena_lista_ponuda_id')->filter()->first();
                            if ($odobrenaListaId) {
                                // upiši na novu dinamiku (sve redove sa istom sifrom) i na plan
                                DinamikaIzvodjenja::where('project_id', $item->project_id)
                                    ->where('verzija_br', $novaVerzija)
                                    ->where('sifra_ugovaranja', $item->sifra_ugovaranja)
                                    ->update(['odobrena_lista_ponuda_id' => $odobrenaListaId]);

                                $plan->odobrena_lista_ponuda_id = $odobrenaListaId;
                                $plan->save();
                            }
                        }
                        continue; // processed this item
                    } else {
                        // If plan not found, fall through to normal matching/creation logic
                    }
                }
            } catch (Throwable $e) {
                // If any error occurs here, fall back to the existing matching logic below
                Log::warning('Dinamika import: early plan-match failed', ['error' => $e->getMessage(), 'item_id' => $item->id ?? null]);
            }
            try {
                // Matching priority:
                // 1) plan_ugovaranja_id saved on dinamika
                // 2) grupa/vrsta/pozicija match
                // 3) sifra_ugovaranja + napomena token (tekst pre prvog zareza)
                // 4) fallback: napomene/opis contains token
                $plan = null;

                if (!empty($item->plan_ugovaranja_id)) {
                    $plan = PlanUgovaranja::find($item->plan_ugovaranja_id);
                }

                if (!$plan) {
                    // Prefer exact sifra_ugovaranja match + IDENTIČAN prvi token napomene
                    $napToken = '';
                    if (!empty($item->napomene)) {
                        $napToken = trim(strtolower(explode(',', $item->napomene, 2)[0] ?? ''));
                    }

                    if (!empty($item->sifra_ugovaranja)) {
                        // 1) pokušaj da nađeš plan sa istom sifrom i ISTIM tokenom napomene (bilo koja prethodna verzija)
                        if ($napToken !== '') {
                            $candidatePlans = PlanUgovaranja::where('project_id', $item->project_id)
                                ->where('sifra_ugovaranja', $item->sifra_ugovaranja)
                                ->get();

                            foreach ($candidatePlans as $cand) {
                                $oldToken = '';
                                if (!empty($cand->napomene)) {
                                    $oldToken = trim(strtolower(explode(',', $cand->napomene, 2)[0] ?? ''));
                                }
                                if ($oldToken !== '' && $oldToken === $napToken) {
                                    $plan = $cand;
                                    break;
                                }
                            }
                        }

                        // 2) ako i dalje nema plana, probaj generički match samo po sifra_ugovaranja
                        if (!$plan) {
                            $plan = PlanUgovaranja::where('project_id', $item->project_id)
                                ->where('sifra_ugovaranja', $item->sifra_ugovaranja)
                                ->first();

                            if ($plan && $napToken !== '') {
                                $oldToken = '';
                                if (!empty($plan->napomene)) {
                                    $oldToken = trim(strtolower(explode(',', $plan->napomene, 2)[0] ?? ''));
                                }
                                // Ako se tokeni razlikuju, ne ažuriraj ovaj plan – pusti da se kasnije kreira nova stavka
                                if ($oldToken !== '' && $oldToken !== $napToken) {
                                    $plan = null;
                                }
                            }
                        }
                    }

                    // If still not found, fall back to categoria (grupa/vrsta/pozicija/podpozicija) matching
                    if (!$plan) {
                        $plan = PlanUgovaranja::where('project_id', $item->project_id)
                            ->where('grupa_radova_id', $item->grupa_radova_id)
                            ->where('vrsta_radova_id', $item->vrsta_radova_id)
                            ->where('pozicija_radova_id', $item->pozicija_radova_id)
                            ->where('podpozicija_radova_id', $item->podpozicija_radova_id)
                            ->first();
                    }
                }

                // Final fallback: any plan where napomene/opis contains token
                if (!$plan && !empty($napToken)) {
                    $like = "%{$napToken}%";
                    $plan = PlanUgovaranja::where('project_id', $item->project_id)
                        ->where(function($q) use ($like) {
                            $q->whereRaw('LOWER(napomene) LIKE ?', [$like])
                              ->orWhereRaw('LOWER(opis) LIKE ?', [$like]);
                        })->first();
                }

                if ($plan) {
                    // Sačuvaj stare vrednosti za istoriju pre nego što ažuriraš
                    \App\Models\DinamikaIzvodjenjaHistory::create([
                        'plan_ugovaranja_id' => $plan->id,
                        'verzija_br' => $novaVerzija,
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
                    if ($item->planirana_vrednost_radova) {
                        $updateData['vrednost_radova'] = $item->planirana_vrednost_radova;
                    }
                    if ($item->napomene) {
                        $updateData['napomene'] = $item->napomene;
                    }
                    if ($item->potpisivanje_ugovora) {
                        $updateData['potpisivanje_ugovora'] = $item->potpisivanje_ugovora;
                    }
                    
                    // Plan dobija istu verziju kao dinamika
                    $updateData['verzija_dinamike_br'] = $novaVerzija;
                    
                    $plan->update($updateData);

                    // Uveži dinamiku eksplicitno na plan (FK) da bi relacija $plan->dinamike radila pouzdano
                    if (empty($item->plan_ugovaranja_id) || $item->plan_ugovaranja_id !== $plan->id) {
                        $item->plan_ugovaranja_id = $plan->id;
                        $item->save();
                    }

                    // Prenesi odobrenu ponudu sa stare verzije dinamike (ako postoji link)
                    if ($staraVerzija) {
                        $stariRedovi = DinamikaIzvodjenja::where('project_id', $item->project_id)
                            ->where('verzija_br', $staraVerzija)
                            ->where('sifra_ugovaranja', $item->sifra_ugovaranja)
                            ->get();

                        $odobrenaListaId = $stariRedovi->pluck('odobrena_lista_ponuda_id')->filter()->first();
                        if ($odobrenaListaId) {
                            DinamikaIzvodjenja::where('project_id', $item->project_id)
                                ->where('verzija_br', $novaVerzija)
                                ->where('sifra_ugovaranja', $item->sifra_ugovaranja)
                                ->update(['odobrena_lista_ponuda_id' => $odobrenaListaId]);

                            // Ako plan već nema link, popuni ga
                            if (empty($plan->odobrena_lista_ponuda_id)) {
                                $plan->odobrena_lista_ponuda_id = $odobrenaListaId;
                                $plan->save();
                            }
                        }
                    }
                    // NE AŽURIRAJ - čuvaj relacije i podatke iz forme:
                    // - kooperant (unešen kroz formu)
                    // - status (unešen kroz formu)
                    // - potpisivanje_ugovora (unešen kroz formu)
                    // - krajnji_datum_odobrenje_podizvodjaca (unešen kroz formu)
                    // - angazovanje (unešen kroz formu)
                    // - odobrena_ponuda_id (sačuvana relacija)
                    // - files (dokumenta - sačuvana relacija)
                } else {
                    $created = PlanUgovaranja::createIfHasSifra([
                        'project_id' => $item->project_id,
                        'sifra' => $item->sifra,
                        'sifra_ugovaranja' => $item->sifra_ugovaranja,
                        'grupa_radova_id' => $item->grupa_radova_id,
                        'vrsta_radova_id' => $item->vrsta_radova_id,
                        'pozicija_radova_id' => $item->pozicija_radova_id,
                        'podpozicija_radova_id' => $item->podpozicija_radova_id,
                        'opis_radova' => $item->opis_radova,
                        'pocetak_ir' => $item->pocetak_ir,
                        'kraj_ir' => $item->kraj_ir,
                        'potpisivanje_ugovora' => $item->potpisivanje_ugovora,
                        'vrednost_radova' => $item->planirana_vrednost_radova,
                        'napomene' => $item->napomene,
                        'verzija_dinamike_br' => $novaVerzija,
                        'user_id' => Auth::id(),
                        'tender_id' => $request->tender_id ?? null,
                    ]);

                    if (!$created) {
                        Log::info('Dinamika import skipped PlanUgovaranja create - missing sifra_ugovaranja', [
                            'project_id' => $item->project_id,
                            'sifra' => $item->sifra ?? null,
                            'napomene' => $item->napomene ?? null,
                            'verzija' => $novaVerzija,
                        ]);
                    }
                    // Za nove stavke nema istorije (nema "starih" vrednosti)
                }
            } catch (Throwable $e) {
                dd($e);
            }
        }
        return redirect()->back()->with('success', 'Uspešno uvezeni podaci iz Excela!');
    }
}
