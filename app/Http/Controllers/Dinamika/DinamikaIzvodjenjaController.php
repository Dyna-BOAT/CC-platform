<?php

namespace App\Http\Controllers\Dinamika;

use App\Exports\DinamikaIzvodjenjaExport;
use App\Exports\DinamikaTemplateExport;
use App\Http\Controllers\Controller;
use App\Models\DinamikaIzvodjenja;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\Project;
use App\Models\Tender;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class DinamikaIzvodjenjaController extends Controller
{
    /**
     * Check if user can edit dinamika (admin or koordinator projekta)
     */
    private function canEdit()
    {
        return auth()->user()->hasAnyRole(['admin', 'superadmin', 'Koordinator projekta']);
    }

    /**
     * Check if user can view dinamika (rukovodioci and above)
     */
    private function canView()
    {
        return auth()->user()->hasAnyRole([
            'admin', 'superadmin',
            'Koordinator projekta',
            'Project Manager',
            'direktor', 'Direktor',
            'izvrsni direktor', 'Izvršni direktor',
            'tehnicki direktor', 'Tehnički direktor',
            'Rukovodilac službe tehnicke pripreme',
            'Rukovodilac službe nabavke',
            'Rukovodilac radova na gradilištu AG',
            'Plan i analiza'
        ]);
    }

    /**
     * Display the management panel with projects list
     */
    public function index()
    {
        if (!$this->canView()) {
            abort(403, 'Nemate pristup dinamici izvođenja.');
        }

        $projects = Project::with(['tender'])->orderBy('name')->get();
        
        return view('dinamika.panel.index', compact('projects'));
    }

    /**
     * Show form for creating/editing dinamika for a specific project
     */
    public function manage(Request $request, $projectId)
    {
        if (!$this->canView()) {
            abort(403, 'Nemate pristup dinamici izvođenja.');
        }

        $project = Project::with(['tender'])->findOrFail($projectId);
        
        // Pass edit permission to view
        $canEdit = $this->canEdit();
        
        // Get the latest version for this project
        $latestVersion = DinamikaIzvodjenja::where('project_id', $projectId)
            ->orderBy('verzija_br', 'desc')
            ->value('verzija_br') ?? 0;
        
        // Get version to display (from request or latest)
        $verzija = $request->input('verzija', $latestVersion ?: 1);
        
        // Get all versions for this project
        $versions = DinamikaIzvodjenja::where('project_id', $projectId)
            ->distinct('verzija_br')
            ->orderBy('verzija_br', 'desc')
            ->pluck('verzija_br');
        
        // Get version info (file name and import date) for current version
        $versionInfo = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->select('import_file_name', 'import_file_google_id', 'import_date')
            ->first();
        
        // Get dinamika items for selected version
        $dinamikaStavke = DinamikaIzvodjenja::with([
                'grupaRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'podpozicijaRadova',
                'user',
                'potvrdioUser'
            ])
            ->where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->orderBy('grupa_radova_id')
            ->orderBy('vrsta_radova_id')
            ->orderBy('pozicija_radova_id')
            ->get();
        
        // Check if version is draft or confirmed
        $versionStatus = $dinamikaStavke->first()->status_verzije ?? 'draft';
        $isDraft = $versionStatus === 'draft';
        
        // Get kategorije for dropdowns
        $grupe = GrupaRadova::orderBy('sifra')->get();
        $vrste = VrstaRadova::orderBy('sifra')->get();
        $pozicije = PozicijaRadova::orderBy('sifra')->get();
        $podpozicije = PodpozicijaRadova::orderBy('naziv')->get();
        
        return view('dinamika.panel.manage', compact(
            'project',
            'dinamikaStavke',
            'canEdit',
            'verzija',
            'versions',
            'latestVersion',
            'grupe',
            'vrste',
            'pozicije',
            'podpozicije',
            'isDraft',
            'versionStatus',
            'versionInfo'
        ));
    }

    /**
     * Store a new dinamika item
     */
    public function store(Request $request, $projectId)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za dodavanje stavki dinamike.');
        }

        // Normalize localized numeric inputs (e.g. "2.275.596,78" -> "2275596.78")
        if ($request->filled('planirana_vrednost_radova')) {
            $v = $request->input('planirana_vrednost_radova');
            if (is_string($v)) {
                $v = trim($v);
                $v = str_replace(["\xc2\xa0", ' '], '', $v);
                $v = str_replace('.', '', $v);
                $v = str_replace(',', '.', $v);
            }
            $request->merge(['planirana_vrednost_radova' => $v]);
        }

        $request->validate([
            'sifra_ugovaranja' => 'nullable|string|max:255',
            'grupa_radova_id' => 'required|exists:grupa_radovas,id',
            'vrsta_radova_id' => 'nullable|exists:vrsta_radovas,id',
            'pozicija_radova_id' => 'nullable|exists:pozicija_radovas,id',
            'podpozicija_radova_id' => 'nullable|exists:podpozicija_radovas,id',
            'opis_radova' => 'nullable|string',
            'napomene' => 'nullable|string',
            'pocetak_ir' => 'nullable|date',
            'kraj_ir' => 'nullable|date',
            'realni_pocetak' => 'nullable|date',
            'realni_kraj' => 'nullable|date',
            'status_aktivnosti' => 'nullable|string|max:255',
            'planirana_vrednost_radova' => 'nullable|numeric',
        ]);

        $project = Project::findOrFail($projectId);
        
        // Get latest version or create new one
        $verzija = $request->input('verzija_br');
        if (!$verzija) {
            $latestVersion = DinamikaIzvodjenja::where('project_id', $projectId)
                ->orderBy('verzija_br', 'desc')
                ->value('verzija_br') ?? 0;
            $verzija = $latestVersion > 0 ? $latestVersion : 1;
        }

        DinamikaIzvodjenja::create([
            'project_id' => $projectId,
            'tender_id' => $project->tender_id ?: null,
            'user_id' => auth()->id(),
            'sifra_ugovaranja' => $request->sifra_ugovaranja,
            'grupa_radova_id' => $request->grupa_radova_id,
            'vrsta_radova_id' => $request->vrsta_radova_id,
            'pozicija_radova_id' => $request->pozicija_radova_id,
            'podpozicija_radova_id' => $request->podpozicija_radova_id,
            'opis_radova' => $request->opis_radova,
            'napomene' => $request->napomene,
            'pocetak_ir' => $request->pocetak_ir,
            'kraj_ir' => $request->kraj_ir,
            'realni_pocetak' => $request->realni_pocetak,
            'realni_kraj' => $request->realni_kraj,
            'status_aktivnosti' => $request->status_aktivnosti,
            'status_verzije' => 'draft',
            'planirana_vrednost_radova' => $request->planirana_vrednost_radova,
            'verzija_br' => $verzija,
        ]);

        return redirect()
            ->route('dinamika.manage', ['project' => $projectId, 'verzija' => $verzija])
            ->with('success', 'Stavka dinamike uspešno dodata!');
    }

    /**
     * Uif (!$this->canEdit()) {

     * Update an existing dinamika item
     */
    public function update(Request $request, $projectId, $dinamikaId)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za izmenu stavki dinamike.');
        }

        $dinamika = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('id', $dinamikaId)
            ->firstOrFail();

        if ($dinamika->isConfirmed()) {
            return back()->with('error', 'Ne možete menjati stavke potvrđene verzije. Kreirajte novu verziju za izmene.');
        }

        // Normalize localized numeric inputs before validation
        if ($request->filled('planirana_vrednost_radova')) {
            $v = $request->input('planirana_vrednost_radova');
            if (is_string($v)) {
                $v = trim($v);
                $v = str_replace(["\xc2\xa0", ' '], '', $v);
                $v = str_replace('.', '', $v);
                $v = str_replace(',', '.', $v);
            }
            $request->merge(['planirana_vrednost_radova' => $v]);
        }

        $request->validate([
            'sifra_ugovaranja' => 'nullable|string|max:255',
            'grupa_radova_id' => 'required|exists:grupa_radovas,id',
            'vrsta_radova_id' => 'nullable|exists:vrsta_radovas,id',
            'pozicija_radova_id' => 'nullable|exists:pozicija_radovas,id',
            'podpozicija_radova_id' => 'nullable|exists:podpozicija_radovas,id',
            'opis_radova' => 'nullable|string',
            'napomene' => 'nullable|string',
            'pocetak_ir' => 'nullable|date',
            'kraj_ir' => 'nullable|date',
            'realni_pocetak' => 'nullable|date',
            'realni_kraj' => 'nullable|date',
            'status_aktivnosti' => 'nullable|string|max:255',
            'planirana_vrednost_radova' => 'nullable|numeric',
        ]);

        $dinamika->update([
            'sifra_ugovaranja' => $request->sifra_ugovaranja,
            'grupa_radova_id' => $request->grupa_radova_id,
            'vrsta_radova_id' => $request->vrsta_radova_id,
            'pozicija_radova_id' => $request->pozicija_radova_id,
            'podpozicija_radova_id' => $request->podpozicija_radova_id,
            'opis_radova' => $request->opis_radova,
            'napomene' => $request->napomene,
            'pocetak_ir' => $request->pocetak_ir,
            'kraj_ir' => $request->kraj_ir,
            'realni_pocetak' => $request->realni_pocetak,
            'realni_kraj' => $request->realni_kraj,
            'status_aktivnosti' => $request->status_aktivnosti,
            'planirana_vrednost_radova' => $request->planirana_vrednost_radova,
            'updated_by' => auth()->id(),
        ]);

        return redirect()
            ->route('dinamika.manage', ['project' => $projectId, 'verzija' => $dinamika->verzija_br])
            ->with('success', 'Stavka dinamike uspešno ažurirana!');
    }

    /**
     * Delete a dinamika item
     */
    public function destroy($projectId, $dinamikaId)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za brisanje stavki dinamike.');
        }

        $dinamika = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('id', $dinamikaId)
            ->firstOrFail();

        if ($dinamika->isConfirmed()) {
            return back()->with('error', 'Ne možete brisati stavke potvrđene verzije. Kreirajte novu verziju za izmene.');
        }
        
        $verzija = $dinamika->verzija_br;
        $dinamika->delete();

        return redirect()
            ->route('dinamika.manage', ['project' => $projectId, 'verzija' => $verzija])
            ->with('success', 'Stavka dinamike uspešno obrisana!');
    }

    /**
     * Create a new version based on existing one
     */
    public function createNewVersion(Request $request, $projectId)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za kreiranje novih verzija dinamike.');
        }

        $currentVersion = $request->input('current_version');
        $updatePlanUgovaranja = $request->input('update_plan_ugovaranja', false);
        
        // Get latest version number
        $latestVersion = DinamikaIzvodjenja::where('project_id', $projectId)
            ->orderBy('verzija_br', 'desc')
            ->value('verzija_br') ?? 0;
        
        $newVersion = $latestVersion + 1;
        
        // Copy all items from current version to new version
        $stavke = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $currentVersion)
            ->get();

        foreach ($stavke as $stavka) {
            DinamikaIzvodjenja::create([
                'project_id' => $stavka->project_id,
                'tender_id' => $stavka->tender_id ?: null,
                'user_id' => auth()->id(),
                'sifra_ugovaranja' => $stavka->sifra_ugovaranja,
                'plan_ugovaranja_id' => $stavka->plan_ugovaranja_id,
                'grupa_radova_id' => $stavka->grupa_radova_id,
                'vrsta_radova_id' => $stavka->vrsta_radova_id,
                'pozicija_radova_id' => $stavka->pozicija_radova_id,
                'podpozicija_radova_id' => $stavka->podpozicija_radova_id,
                'opis_radova' => $stavka->opis_radova,
                'napomene' => $stavka->napomene,
                'pocetak_ir' => $stavka->pocetak_ir,
                'kraj_ir' => $stavka->kraj_ir,
                'realni_pocetak' => $stavka->realni_pocetak,
                'realni_kraj' => $stavka->realni_kraj,
                'status_aktivnosti' => $stavka->status_aktivnosti,
                'planirana_vrednost_radova' => $stavka->planirana_vrednost_radova,
                'verzija_br' => $newVersion,
                'status_verzije' => 'draft',
            ]);
        }

        // Update plan ugovaranja if requested
        // ZAKOMENTARISANO: Automatsko ažuriranje plana ugovaranja pri kreiranju nove verzije
        // if ($updatePlanUgovaranja) {
        //     $this->syncToPlanUgovaranja($projectId, $newVersion);
        // }

        return redirect()
            ->route('dinamika.manage', ['project' => $projectId, 'verzija' => $newVersion])
            ->with('success', "Nova verzija {$newVersion} kreirana kao DRAFT. Možete vršiti izmene i dodavati stavke. Kliknite 'Potvrdi verziju' kada završite.");
    }

    /**
     * Confirm a version (change status from draft to confirmed)
     */
    public function confirmVersion(Request $request, $projectId, $verzija)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za potvrđivanje verzija dinamike.');
        }

        $updated = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->update([
                'status_verzije' => 'confirmed',
                'potvrdjena_verzija_at' => now(),
                'potvrdio_user_id' => auth()->id(),
            ]);

        if ($updated > 0) {
            // NOTE: Plan Ugovaranja updates are performed only during Excel import.
            // Do NOT sync plans here to avoid unexpected changes from UI versioning.

            // Send notifications
            \Log::info("Starting to send version confirmed notifications", ['project_id' => $projectId, 'verzija' => $verzija]);
            $this->sendVersionConfirmedNotifications($projectId, $verzija);

            return redirect()
                ->route('dinamika.manage', ['project' => $projectId, 'verzija' => $verzija])
                ->with('success', "Verzija {$verzija} je uspešno potvrđena i finalizovana!" . ($updatePlanUgovaranja ? ' Plan ugovaranja je ažuriran.' : ''));
        }

        return back()->with('error', 'Greška pri potvrđivanju verzije.');
    }

    /**
     * Send notifications when version is confirmed
     */
    private function sendVersionConfirmedNotifications($projectId, $verzija)
    {
        $project = \App\Models\Project::findOrFail($projectId);
        $dinamikaCount = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->count();
        $potvrdioUser = auth()->user();
        
        // Proveri da li je verzija iz importa
        $prvaStavka = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->first();
        
        $izImporta = !empty($prvaStavka->import_file_name);
        $importFileName = $prvaStavka->import_file_name ?? null;

        // Detektuj izmene između prethodne i trenutne verzije
        $izmene = [];
        $prethodnaVerzija = $verzija - 1;
        
        if ($prethodnaVerzija > 0) {
            $trenutneStavke = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
                ->get()
                ->keyBy('id');

            $prethodneStavke = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('verzija_br', $prethodnaVerzija)
                ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
                ->get()
                ->keyBy(function($stavka) {
                    return $stavka->opis_radova . '_' . ($stavka->grupa_radova_id ?? '') . '_' . ($stavka->vrsta_radova_id ?? '') . '_' . ($stavka->pozicija_radova_id ?? '');
                });

            foreach ($trenutneStavke as $stavka) {
                $key = $stavka->opis_radova . '_' . ($stavka->grupa_radova_id ?? '') . '_' . ($stavka->vrsta_radova_id ?? '') . '_' . ($stavka->pozicija_radova_id ?? '');
                $prethodna = $prethodneStavke->get($key);

                if (!$prethodna) {
                    // Nova stavka
                    $izmene[] = [
                        'tip' => 'nova',
                        'sifra_ugovaranja' => $stavka->sifra_ugovaranja ?? 'Stavka nije ugovarana.',
                        'sifra' => $stavka->sifra ?? 'N/A',
                        'opis' => $stavka->opis_radova,
                        'izmena' => 'Nova stavka dodata u dinamiku'
                    ];
                } else {
                    // Proveri izmene
                    $promene = [];
                    
                    if ($stavka->pocetak_ir != $prethodna->pocetak_ir) {
                        $promene[] = 'Planirani početak: ' . ($prethodna->pocetak_ir ? $prethodna->pocetak_ir->format('d.m.Y') : '-') . ' → ' . ($stavka->pocetak_ir ? $stavka->pocetak_ir->format('d.m.Y') : '-');
                    }
                    
                    if ($stavka->kraj_ir != $prethodna->kraj_ir) {
                        $promene[] = 'Planirani kraj: ' . ($prethodna->kraj_ir ? $prethodna->kraj_ir->format('d.m.Y') : '-') . ' → ' . ($stavka->kraj_ir ? $stavka->kraj_ir->format('d.m.Y') : '-');
                    }
                    
                    if ($stavka->potpisivanje_ugovora != $prethodna->potpisivanje_ugovora) {
                        $promene[] = 'Datum ugovaranja: ' . ($prethodna->potpisivanje_ugovora ? $prethodna->potpisivanje_ugovora->format('d.m.Y') : '-') . ' → ' . ($stavka->potpisivanje_ugovora ? $stavka->potpisivanje_ugovora->format('d.m.Y') : '-');
                    }
                    
                    if ($stavka->realni_pocetak != $prethodna->realni_pocetak) {
                        $promene[] = 'Realni početak: ' . ($prethodna->realni_pocetak ? $prethodna->realni_pocetak->format('d.m.Y') : '-') . ' → ' . ($stavka->realni_pocetak ? $stavka->realni_pocetak->format('d.m.Y') : '-');
                    }
                    
                    if ($stavka->realni_kraj != $prethodna->realni_kraj) {
                        $promene[] = 'Realni kraj: ' . ($prethodna->realni_kraj ? $prethodna->realni_kraj->format('d.m.Y') : '-') . ' → ' . ($stavka->realni_kraj ? $stavka->realni_kraj->format('d.m.Y') : '-');
                    }
                    
                    if ($stavka->status_aktivnosti != $prethodna->status_aktivnosti) {
                        $promene[] = 'Status: ' . ($prethodna->status_aktivnosti ?? '-') . ' → ' . ($stavka->status_aktivnosti ?? '-');
                    }
                    
                    if ($stavka->napomene != $prethodna->napomene) {
                        $oldNapomena = $prethodna->napomene ? (strlen($prethodna->napomene) > 50 ? substr($prethodna->napomene, 0, 50) . '...' : $prethodna->napomene) : '-';
                        $newNapomena = $stavka->napomene ? (strlen($stavka->napomene) > 50 ? substr($stavka->napomene, 0, 50) . '...' : $stavka->napomene) : '-';
                        $promene[] = 'Napomena: ' . $oldNapomena . ' → ' . $newNapomena;
                    }
                    
                    if ($stavka->planirana_vrednost_radova != $prethodna->planirana_vrednost_radova) {
                        $promene[] = 'Planirana vrednost: ' . number_format($prethodna->planirana_vrednost_radova ?? 0, 2) . ' → ' . number_format($stavka->planirana_vrednost_radova ?? 0, 2);
                    }

                    if (!empty($promene)) { 
                        $izmene[] = [
                            'tip' => 'izmenjena',
                            'sifra' => $stavka->sifra,
                            'opis' => $stavka->opis_radova,
                            'izmena' => implode(', ', $promene)
                        ];
                    }
                }
            }
        } else {
            // Prva verzija - sve su nove stavke
            $stavke = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('verzija_br', $verzija)
                ->limit(10)
                ->get();
            
            foreach ($stavke as $stavka) {
                $izmene[] = [
                    'tip' => 'nova',
                    'sifra_ugovaranja' => $stavka->sifra_ugovaranja ?? 'Stavka nije ugovarana.',
                    'sifra' => $stavka->sifra ?? 'N/A',
                    'opis' => $stavka->opis_radova,
                    'izmena' => 'Nova stavka u prvoj verziji dinamike'
                ];
            }
        }

        $recipients = collect();

        // 1. Nađi koordinatora projekta iz matrice komunikacije
        $koordinator = \App\Models\CommunicationPlan::where('project_id', $projectId)
            ->where(function($query) {
                $query->where('position', 'like', '%Koordinator projekta%');
            })
            ->whereHas('user')
            ->with('user')
            ->first();

        if ($koordinator && $koordinator->user) {
            $recipients->push($koordinator->user);
            \Log::info("Notification: Adding Koordinator projekta", ['user' => $koordinator->user->name]);
        } else {
            \Log::warning("Notification: Koordinator projekta not found for project {$projectId}");
        }

        // 2. Nađi planera iz matrice komunikacije
        $planer = \App\Models\CommunicationPlan::where('project_id', $projectId)
            ->where(function($query) {
                $query->where('position', '=', 'Plan i analiza');
            })
            ->whereHas('user')
            ->with('user')
            ->first();

        if ($planer && $planer->user) {
            $recipients->push($planer->user);
        } else {
        }

        // 3. Dodaj sve admin i superadmin korisnike
        $admins = \App\Models\User::role(['admin', 'superadmin', 'Plan i analiza', 'Koordinator projekta'])->get();
        foreach ($admins as $admin) {
            $recipients->push($admin);
            \Log::info("Notification: Adding admin/superadmin", ['user' => $admin->name]);
        }

        // Remove duplicates
        $recipients = $recipients->unique('id');

        \Log::info("Notification: Total recipients", ['count' => $recipients->count(), 'izmene_count' => count($izmene)]);

        // Send notification to each recipient
        foreach ($recipients as $user) {
            try {
                $user->notify(new \App\Notifications\DinamikaVersionConfirmed(
                    $project, 
                    $verzija, 
                    $dinamikaCount, 
                    $potvrdioUser,
                    $izmene,
                    $izImporta,
                    $importFileName
                ));
                \Log::info("Notification sent successfully", ['user' => $user->name]);
            } catch (\Exception $e) {
                \Log::error("Notification failed", ['user' => $user->name, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Sync dinamika data to plan ugovaranja
     */
    private function syncToPlanUgovaranja($projectId, $verzija)
    {
        $project = Project::findOrFail($projectId);
        $updatedCount = 0;
        $createdCount = 0;

        // Get all dinamika items and group by composite key: sifra_ugovaranja + first token of napomene
        $allStavke = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->whereNotNull('sifra_ugovaranja')
            ->get()
            ->groupBy(function($item) {
                $sifra = $item->sifra_ugovaranja ?? '';
                $nap = $item->napomene ?? '';
                $token = '';
                if (!empty($nap)) {
                    $parts = explode(',', $nap, 2);
                    $token = trim(strtolower($parts[0] ?? ''));
                }
                return $sifra . '||' . $token;
            });

        foreach ($allStavke as $compositeKey => $stavkeGroup) {
            // compositeKey is like "{sifra_ugovaranja}||{napomena_token}"
            [$sifraUgovaranja, $napToken] = array_pad(explode('||', $compositeKey, 2), 2, '');
            $firstStavka = $stavkeGroup->first();
            
            // Find or create PlanUgovaranja
            $plan = null;
            
            // Try to find by plan_ugovaranja_id if exists
            if ($firstStavka->plan_ugovaranja_id) {
                $plan = \App\Models\PlanUgovaranja::find($firstStavka->plan_ugovaranja_id);
            }
            
            // If not found, try to find by matching grupa/vrsta/pozicija
            if (!$plan) {
                $plan = \App\Models\PlanUgovaranja::where('project_id', $projectId)
                    ->where('grupa_radova_id', $firstStavka->grupa_radova_id)
                    ->where('vrsta_radova_id', $firstStavka->vrsta_radova_id)
                    ->where('pozicija_radova_id', $firstStavka->pozicija_radova_id)
                    ->first();
            }

            // If still not found, try to match by sifra_ugovaranja + napomena token (location/phase)
            if (!$plan) {
                $lokacija = $napToken ?: trim(strtolower(explode(',', $firstStavka->napomene ?? '')[0] ?? ''));

                if (!empty($sifraUgovaranja)) {
                    $planQuery = \App\Models\PlanUgovaranja::where('project_id', $projectId)
                        ->where('sifra_ugovaranja', $sifraUgovaranja);

                    if (!empty($lokacija)) {
                        $like = "%{$lokacija}%";
                        $planQuery->where(function($q) use ($like) {
                            $q->whereRaw('LOWER(napomene) LIKE ?', [$like])
                              ->orWhereRaw('LOWER(opis) LIKE ?', [$like]);
                        });
                    }

                    $plan = $planQuery->first();
                }
            }

            // Final fallback: try to find any plan where napomena/opis contains the token
            if (!$plan && !empty($napToken)) {
                $like = "%{$napToken}%";
                $plan = \App\Models\PlanUgovaranja::where('project_id', $projectId)
                    ->where(function($q) use ($like) {
                        $q->whereRaw('LOWER(napomene) LIKE ?', [$like])
                          ->orWhereRaw('LOWER(opis) LIKE ?', [$like]);
                    })->first();
            }

            // Aggregate data from all stavke with this sifra_ugovaranja
            $earliestStart = $stavkeGroup->whereNotNull('pocetak_ir')->min('pocetak_ir');
            $latestEnd = $stavkeGroup->whereNotNull('kraj_ir')->max('kraj_ir');
            $napomene = $stavkeGroup->whereNotNull('napomene')->pluck('napomene')->implode(' | ');

            if ($plan) {
                // Update existing plan
                $plan->update([
                    'pocetak_ir' => $earliestStart ?: $plan->pocetak_ir,
                    'kraj_ir' => $latestEnd ?: $plan->kraj_ir,
                    'napomene' => $napomene ?: $plan->napomene,
                    'verzija_dinamike_br' => $verzija,
                ]);
                
                // Update plan_ugovaranja_id in all related dinamika items
                DinamikaIzvodjenja::where('project_id', $projectId)
                    ->where('verzija_br', $verzija)
                    ->where('sifra_ugovaranja', $sifraUgovaranja)
                    ->update(['plan_ugovaranja_id' => $plan->id]);
                
                $updatedCount++;
            } else {
                // Create new plan
                $newPlan = \App\Models\PlanUgovaranja::create([
                    'project_id' => $projectId,
                    'user_id' => auth()->id(),
                    'grupa_radova_id' => $firstStavka->grupa_radova_id,
                    'vrsta_radova_id' => $firstStavka->vrsta_radova_id,
                    'pozicija_radova_id' => $firstStavka->pozicija_radova_id,
                    'opis' => $firstStavka->opis_radova,
                    'pocetak_ir' => $earliestStart,
                    'kraj_ir' => $latestEnd,
                    'napomene' => $napomene,
                    'status' => 'nije_ugovoreno',
                    'verzija_dinamike_br' => $verzija,
                ]);
                
                // Link all dinamika items to this new plan
                DinamikaIzvodjenja::where('project_id', $projectId)
                    ->where('verzija_br', $verzija)
                    ->where('sifra_ugovaranja', $sifraUgovaranja)
                    ->update(['plan_ugovaranja_id' => $newPlan->id]);
                
                $createdCount++;
            }
        }

        \Log::info("Plan Ugovaranja sync: Updated {$updatedCount}, Created {$createdCount}");
        return ['updated' => $updatedCount, 'created' => $createdCount];
    }

    /**
     * Export dinamika to Excel
     */
    public function export($projectId, $verzija)
    {
        $project = Project::findOrFail($projectId);
        $fileName = "Dinamika_Izvodjenja_{$project->name}_v{$verzija}_" . date('Y-m-d') . ".xlsx";
        
        return Excel::download(
            new DinamikaIzvodjenjaExport($projectId, $verzija),
            $fileName
        );
    }

    /**
     * Download Excel template for importing dinamika
     */
    public function exportTemplate()
    {
        $fileName = "Dinamika_Template_" . date('Y-m-d') . ".xlsx";
        
        return Excel::download(
            new DinamikaTemplateExport(),
            $fileName
        );
    }

    /**
     * Accept uploaded dinamika Excel file and attempt import.
     * If an import class is available it will be used; otherwise file is stored.
     */
    public function import(Request $request)
    {
        if (!$this->canEdit()) {
            abort(403, 'Nemate dozvolu za import dinamike.');
        }

        $request->validate([
            'file' => 'required|file',
            'project_id' => 'nullable|integer'
        ]);

        $file = $request->file('file');

        try {
            // If a dedicated import class exists, use it
            if (class_exists('\App\Imports\DinamikaIzvodjenjaImport')) {
                $extra = [
                    'project_id' => $request->input('project_id') ?: null,
                    'tender_id' => $request->input('tender_id') ?: null,
                    'user_id' => auth()->id(),
                    'plan_ugovaranja_id' => $request->input('plan_ugovaranja_id') ?: null,
                    'verzija_br' => $request->input('verzija_br') ?: 1,
                    'import_file_name' => $file->getClientOriginalName(),
                    'import_file_google_id' => $request->input('import_file_google_id') ?? null,
                    'import_date' => now(),
                ];

                $importClass = new \App\Imports\DinamikaIzvodjenjaImport($extra);
                Excel::import($importClass, $file);
                return back()->with('success', 'Dinamika uspešno importovana.');
            }

            // Otherwise just store the uploaded file for manual processing
            $path = $file->store('imports/dinamika');
            return back()->with('success', 'Fajl uploadovan: ' . $path . '. Import handler nije instaliran.');
        } catch (\Exception $e) {
            \Log::error('Dinamika import failed: ' . $e->getMessage());
            return back()->with('error', 'Greška pri importu dinamike: ' . $e->getMessage());
        }
    }
}
