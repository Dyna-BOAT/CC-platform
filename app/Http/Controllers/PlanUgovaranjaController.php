<?php

namespace App\Http\Controllers;

use App\Exports\PlanUgovaranjaExport;
use App\Models\ListaPonuda;
use App\Models\PlanUgovaranja;
use App\Models\Project;
use App\Models\Tender;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class PlanUgovaranjaController extends Controller
{
    public function planUgovaranjaExport(Request $request, $projectName)
    {
        $logo = $request->input('logo');
        $items = $request->input('items', []);
        $data = [];

        foreach ($items as $plan) {
            $data[] = [
                $plan['grupa_radova'],
                $plan['status'],
                $plan['kooperant'],
                // $plan['razlog_odbijanja_ponude'],
                $plan['potpisivanje_ugovora'],
                $plan['pocetak_ir'],
                $plan['krajnji_datum_odobrenje_podizvodjaca'],
            ];
        }

        return Excel::download(new PlanUgovaranjaExport(
            $data,
            $projectName,
            '',
            $logo
        ), 'plan_ugovaranja.xlsx');
    }

    public function index(Project $project)
    {
        $project = Project::find($project->id);
        $maxVerzija = PlanUgovaranja::where('project_id', $project->id)
            ->max('verzija_dinamike_br');
        $planUgovaranja = PlanUgovaranja::where('project_id', $project->id)->with('grupaRadova', 'vrstaRadova', 'pozicijaRadova')->get();

        $odobrenaPonuda = ListaPonuda::where('project_id', $project->id)->where('finalna', 'yes')->with('poslovniPartner', 'grupaRadova', 'vrstaRadova', 'pozicijaRadova')->get();

        return view('plan.ugovaranja.karticni_prikaz', compact('planUgovaranja', 'project', 'maxVerzija', 'odobrenaPonuda'));
    }

    // public function index(Project $project)
    // {
    //     $project = Project::find($project->id);

    //     $maxVerzija = PlanUgovaranja::where('project_id', $project->id)
    //         ->max('verzija_dinamike_br');

    //     $planUgovaranja = PlanUgovaranja::where('project_id', $project->id)
    //         ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
    //         ->get();

    //     $odobrenaPonuda = ListaPonuda::where('project_id', $project->id)
    //         ->where('finalna', 'yes')
    //         ->with(['poslovniPartner', 'grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'documents'])
    //         ->get();

    //     $planPonudeMap = $planUgovaranja->mapWithKeys(function ($plan) use ($odobrenaPonuda) {
    //         $matching = $odobrenaPonuda->filter(function ($ponuda) use ($plan) {
    //             return ($ponuda->grupa_radova == $plan->grupaRadova->naziv ?? '')
    //                 && ($plan->vrstaRadova->naziv ? in_array($plan->vrstaRadova->naziv, $ponuda->vrstaRadova->pluck('naziv')->toArray()) : true)
    //                 && ($plan->pozicijaRadova->naziv ? in_array($plan->pozicijaRadova->naziv, $ponuda->pozicijaRadova->pluck('naziv')->toArray()) : true);
    //         });
    //         return [$plan->id => $matching];
    //     });



    //     return view('plan.ugovaranja.karticni_prikaz', compact(
    //         'planUgovaranja',
    //         'project',
    //         'maxVerzija',
    //         'odobrenaPonuda',
    //         'planPonudeMap'
    //     ));
    // }


    public function show(Project $project)
    {
        $projectPlan = Project::find($project);

        return view('plan.ugovaranja.index', compact('project'));
    }

    // public function store(Request $request)
    // {
    //     // dd($request->all());
    //     if ($request->export == 1) {
    //         return $this->planUgovaranjaExport($request, $request->project_name);
    //     }

    //     $items = $request->input('items', []);
    //     $projectId = $request->project_id; // iz requesta
    //     // dd($items);
    //     foreach ($items as $index => $item) {
    //         if (empty($item['grupa_radova'])) {
    //             continue;
    //         }
    //         $planId = $item['plan_id'] ?? null;
    //         $item['project_id'] = $projectId;
    //         $item['user_id'] = $item['user_id'] ?? auth()->id(); // ako već nije setovano

    //         $file = $request->file("items.$index.predlog_ugovaranja");
    //         $ugovor = $request->file("items.$index.ugovor");

    //         if ($file instanceof \Illuminate\Http\UploadedFile) {
    //             // Dodaj timestamp u ime fajla
    //             $timestamp = now()->format('Ymd_His');
    //             $fileName = $timestamp . '_' . $file->getClientOriginalName();

    //             // Poziv postojećeg Google upload metoda
    //             $googleAuthController = new GoogleAuthController();
    //             // $googleAuthController->upload(Project::find($projectId), new Request([
    //             //     'file' => $file,
    //             //     'current_path' => 'Ponude/Ugovaranja'
    //             // ]));
    //             /** @var \Illuminate\Http\UploadedFile|null $uploadedFile */
    //             $uploadedFile = $request->file("items.$index.predlog_ugovaranja");
    //             $request = new Request();
    //             $googleAuthController->upload(Project::find($projectId), $request, $uploadedFile, $fileName, null, 'Ponude/PredlogUgovaranja');

    //             // Sačuvaj ime fajla u item-u (ili webViewLink)
    //             $item['predlog_ugovaranja'] = $fileName;
    //         }

    //          if ($ugovor instanceof \Illuminate\Http\UploadedFile) {
    //             // Dodaj timestamp u ime fajla
    //             $timestamp = now()->format('Ymd_His');
    //             $fileName = $timestamp . '_' . $file->getClientOriginalName();

    //             // Poziv postojećeg Google upload metoda
    //             $googleAuthController = new GoogleAuthController();
    //             // $googleAuthController->upload(Project::find($projectId), new Request([
    //             //     'file' => $file,
    //             //     'current_path' => 'Ponude/Ugovaranja'
    //             // ]));
    //             /** @var \Illuminate\Http\UploadedFile|null $uploadedFile */
    //             $uploadedFile = $request->file("items.$index.ugovor");
    //             $request = new Request();
    //             $googleAuthController->upload(Project::find($projectId), $request, $uploadedFile, $fileName, null, '000 Administracija/040 Ugovori/Podizvođači');

    //             // Sačuvaj ime fajla u item-u (ili webViewLink)
    //             $item['ugovor'] = $fileName;
    //         }

    //         // Kreiranje ili ažuriranje plana
    //         if (is_null($planId)) {
    //             PlanUgovaranja::create($item);
    //         } else {
    //             $existingPlan = PlanUgovaranja::find($planId);
    //             if ($existingPlan) {
    //                 $existingPlan->update($item);
    //             }
    //         }
    //     }

    //     return redirect()->back()
    //         ->with('success', 'Plan ugovaranja je ažuriran.');
    // }
    public function store(Request $request)
    {
        dd($request);
        if ($request->export == 1) {
            return $this->planUgovaranjaExport($request, $request->project_name);
        }

        $items = $request->input('items', []);
        $projectId = $request->project_id;

        foreach ($items as $index => $item) {
            if (empty($item['grupa_radova'])) continue;

            $planId = $item['plan_id'] ?? null;
            $item['project_id'] = $projectId;
            $item['user_id'] = $item['user_id'] ?? auth()->id();

            $file = $request->file("items.$index.predlog_ugovaranja");
            $ugovor = $request->file("items.$index.ugovor");

            // Predlog ugovaranja upload
            if ($file instanceof \Illuminate\Http\UploadedFile) {
                $timestamp = now()->format('Ymd_His');
                $fileName = $timestamp . '_' . $file->getClientOriginalName();

                $googleAuthController = new GoogleAuthController();
                $uploadedFile = $request->file("items.$index.predlog_ugovaranja");
                $requestNew = new Request();

                $googleAuthController->upload(
                    Project::find($projectId),
                    $requestNew,
                    $uploadedFile,
                    $fileName,
                    null,
                    'Ponude/PredlogUgovaranja'
                );

                $item['predlog_ugovaranja'] = $fileName;
            }

            // Ugovor podizvodjac upload
            if ($ugovor instanceof \Illuminate\Http\UploadedFile) {
                $timestamp = now()->format('Ymd_His');
                $fileName = $timestamp . '_' . $ugovor->getClientOriginalName();

                $googleAuthController = new GoogleAuthController();
                $uploadedFile = $request->file("items.$index.ugovor");
                $requestNew = new Request();

                $googleFileId = $googleAuthController->upload(
                    Project::find($projectId),
                    $requestNew,
                    $uploadedFile,
                    $fileName,
                    null,
                    '000 Administracija/040 Ugovori/Podizvođači'
                );

                $item['ugovor'] = $fileName;

                // Čuvanje u tabelu ugovor_podizvodjac
                if (!empty($item['kooperant_id'])) { // hidden input u Blade
                    \App\Models\UgovorPodizvodjac::updateOrCreate(
                        [
                            'plan_ugovaranja_id' => $planId,
                            'poslovni_partner_id' => $item['kooperant_id'],
                        ],
                        [
                            'google_file_id' => $googleFileId,
                            'vrednost' => $item['vrednost_radova'] ?? null,
                        ]
                    );
                }
            }

            // Kreiranje ili ažuriranje plana
            if (is_null($planId)) {
                PlanUgovaranja::create($item);
            } else {
                $existingPlan = PlanUgovaranja::find($planId);
                if ($existingPlan) {
                    $existingPlan->update($item);
                }
            }
        }

        return redirect()->back()->with('success', 'Plan ugovaranja je ažuriran.');
    }

    public function delete(Request $request)
    {
        $plan = PlanUgovaranja::find($request->id);

        if ($plan) {
            $plan->delete();

            return redirect()->back()->with('success', 'Plan ugovaranja deleted successfully.');
        }

        return redirect()->back()->with('error', 'Plan ugovaranja not found.');
    }

    public function linkPonuda(Tender $tender)
    {
        // dd($tender);
        // dd($tender->projects()->first()->id);
        $tender = Tender::with('projects')->find($tender->id);
        // $planStavke = PlanUgovaranja::where('project_id', $tender->projects()->first()->id)
        //     ->with('odobrenaPonuda')
        //     ->get();
        $planStavke = PlanUgovaranja::where('project_id', optional($tender->projects->first())->id)
            ->with('odobrenaPonuda')
            ->get();
        // $planStavke = $tender->projects->first()->id; // relacija sa stavkama plana
        $ponude = ListaPonuda::where('tender_id', $tender->id)
            ->whereNotNull('poslovni_partner_id')
            ->with([
                'poslovniPartner',
                'grupaRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'documents'
            ])
            ->get();

        // dd($ponude);
        return view('plan.odobrenaPonuda', compact('tender', 'planStavke', 'ponude'));
    }

    public function odobrenaPonudaView(Request $request)
    {
        // PRETRAGA PONUDA (levo)
        $ponude = ListaPonuda::with('documents', 'poslovniPartner')
            ->when($request->searchPonude, function ($q) use ($request) {
                $q->whereHas('poslovniPartner', function ($q2) use ($request) {
                    $q2->where('naziv', 'like', "%{$request->searchPonude}%");
                });
            })
            ->get();

        // PRETRAGA PLAN STAVKI (desno)
        $plan = PlanUgovaranja::when($request->searchPlan, function ($q) use ($request) {
            $q->where('grupa_radova', 'like', "%{$request->searchPlan}%")
                ->orWhere('opis_radova', 'like', "%{$request->searchPlan}%")
                ->orWhere('vrsta_radova', 'like', "%{$request->searchPlan}%");
        })
            ->get();

        return view('plan.odobrenaPonuda', compact('ponude', 'plan'));
    }


    public function storeLinkPonuda(Request $request, Tender $tender)
    {
        // $request->input('link') je array sa ključem: plan_stavka_id => ponuda_id
        foreach ($request->input('link', []) as $stavkaId => $ponudaId) {
            $stavka = PlanUgovaranja::find($stavkaId);
            if ($stavka) {
                $stavka->odobrena_ponuda_id = $ponudaId;
                $stavka->save();
            }
        }

        return redirect()->back()->with('success', 'Stavke uspešno uparene sa odobrenim ponudama.');
    }
    public function odobravanjePonuda($tenderId)
    {
        $ponude = ListaPonuda::with('dokumenta')->where('tender_id', $tenderId)->get();
        $plan = PlanUgovaranja::where('tender_id', $tenderId)
            ->with('odobrenaPonuda')
            ->get();

        return view('plan.odobravanje', compact('ponude', 'plan'));
    }
    public function setOdobrena(Request $request)
    {
        $stavka = PlanUgovaranja::findOrFail($request->stavka_id);
        $stavka->odobrena_ponuda_id = $request->ponuda_id;
        $stavka->save();

        return response()->json(['success' => true]);
    }
}
