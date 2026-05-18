<?php

namespace App\Http;

use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use App\Exports\NalogExport;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\PlanNabavka;
use App\Models\Nalog;
use App\Models\NalogItem;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

class NabavkeController extends Controller
{
    private const NALOZI_FULL_ACCESS_ROLES = [
        'admin',
        'superadmin',
        'Rukovodilac službe nabavke',
        'Rukovodilac sluzbe nabavke',
        'Rukovodilac nabavke',
        'Referent službe nabavke',
        'Referent sluzbe nabavke',
        'Menadžer službe nabavke',
        'Menadzer sluzbe nabavke',
        'Menadzer sluzbe nabavke',
    ];

    public function nalogForm()
    {
        $projects = Project::orderBy('name')->get();
        $categories = [
            'Mobilizacija gradilista',
            'Kancelarijski materijal',
            'Sredstva za higijenu',
            'LaFantana',
            'WC mobilne kabine',
            'Sanitarni kontejner',
            'Stampaci',
            'Odnosenje suta',
            'HTZ oprema',
            'Obroci',
            'Transport',
            'Mehanizacija',
        ];

        return view('nabavke.nalog', compact('projects', 'categories'));
    }

    public function exportNalog(Request $request)
    {
        $request->validate([
            'project_id' => 'required|integer|exists:projects,id',
            'category' => 'required|string',
            'items' => 'required|array',
            'items.*.naziv' => 'required|string',
            'items.*.jedinica' => 'nullable|string',
            'items.*.kolicina' => 'nullable',
            'items.*.napomena' => 'nullable|string',
        ]);

        $project = Project::find($request->project_id);
        $items = $request->input('items', []);

        $rows = [];
        $i = 1;
        foreach ($items as $it) {
            $rows[] = [
                $i++,
                $it['naziv'] ?? '',
                $it['jedinica'] ?? '',
                $it['kolicina'] ?? '',
                $it['napomena'] ?? '',
            ];
        }

        $fileName = 'nalog_' . ($project->id ?? 'project') . '_' . now()->format('Ymd_His') . '.xlsx';
        if ($request->has('save') && $request->input('save')) {
            $nalogData = [
                'nalog' => null, // set below (per-project increment)
                'datum_naloga' => now(),
                'projekat' => $project->id ?? null,
                'project_id' => $project->id ?? null,
                'dokument' => $request->input('category'),
                'category' => $request->input('category'),
                'naziv_konta' => $rows[0][1] ?? null,
                'opis' => json_encode($items, JSON_UNESCAPED_UNICODE),
                'status' => $request->input('status', 'U pripremi'),
                'created_by' => auth()->id() ?? null,
            ];

            try {
                $nalog = DB::transaction(function () use ($nalogData, $items, $project) {
                    $projectId = (int) ($project->id ?? 0);
                    if ($projectId <= 0) {
                        throw new \RuntimeException('Project ID is missing for nalog numbering.');
                    }

                    // Per-project increment: NALOG-{projectId}-{0001}
                    // Ignore legacy timestamp suffixes (14 digits) by accepting only up to 6 digits.
                    $prefix = 'NALOG-' . $projectId . '-';
                    $recentCodes = Nalog::query()
                        ->where(function ($qb) use ($projectId) {
                            $qb->where('project_id', $projectId)
                               ->orWhere('projekat', $projectId);
                        })
                        ->where('nalog', 'like', $prefix . '%')
                        ->orderByDesc('id')
                        ->lockForUpdate()
                        ->limit(300)
                        ->pluck('nalog');

                    $maxSeq = 0;
                    foreach ($recentCodes as $code) {
                        if (!is_string($code) || !str_starts_with($code, $prefix)) {
                            continue;
                        }
                        $suffix = substr($code, strlen($prefix));
                        if ($suffix === '' || !ctype_digit($suffix)) {
                            continue;
                        }
                        // legacy format: YYYYMMDDHHIISS (14 digits) -> skip
                        if (strlen($suffix) > 6) {
                            continue;
                        }
                        $n = (int) $suffix;
                        if ($n > $maxSeq) {
                            $maxSeq = $n;
                        }
                    }

                    $nextSeq = $maxSeq + 1;
                    $nalogCode = $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);

                    $data = $nalogData;
                    $data['nalog'] = $nalogCode;

                    $nalog = Nalog::create($data);

                    // Store items in relational table (avoid JSON as source of truth)
                    try {
                        $rb = 1;
                        foreach ($items as $it) {
                            $naziv = trim((string)($it['naziv'] ?? ''));
                            if ($naziv === '') continue;
                            NalogItem::create([
                                'nalog_id' => $nalog->id,
                                'rb' => $rb++,
                                'naziv' => $naziv,
                                'jedinica' => $it['jedinica'] ?? null,
                                'kolicina' => $it['kolicina'] ?? null,
                                'napomena' => $it['napomena'] ?? null,
                                'created_by' => auth()->id() ?? null,
                            ]);
                        }
                    } catch (\Throwable $ie) {
                        \Log::warning('Nalog: snimanje stavki nije uspelo: ' . $ie->getMessage());
                    }

                    return $nalog;
                });

                try {
                    $rolesToNotify = [
                        'Rukovodilac službe nabavke',
                        'Referent službe nabavke',
                        'admin',
                        'Project Manager',
                        'Koordinator projekta',
                        'Menadžer gradilišne dokumentacije'
                    ];

                    $usersToNotify = \App\Models\User::query()
                        ->whereHas('roles', function ($qb) use ($rolesToNotify) {
                            $qb->whereIn('name', $rolesToNotify);
                        })
                        ->get();

                    if ($usersToNotify->isEmpty()) {
                        \Log::warning('Nalog: nema korisnika za notifikaciju', [
                            'roles' => $rolesToNotify,
                            'nalog_id' => $nalog->id ?? null,
                            'project_id' => $project->id ?? null,
                        ]);
                    }
                    $projectName = $project->name ?? 'Nepoznato';
                    $creatorName = auth()->user()->name ?? 'Nepoznat';
                    $usersToNotify = \App\Support\NotificationSubscriptions::filterUsers(
                        $usersToNotify,
                        \App\Notifications\NalogCreatedNotification::class
                    );
                    foreach ($usersToNotify as $u) {
                        $u->notify(new \App\Notifications\NalogCreatedNotification($nalog, $projectName, $creatorName));
                    }
                } catch (\Exception $ne) {
                    \Log::warning('Greška pri slanju notifikacije za nalog: ' . $ne->getMessage());
                }
            } catch (\Exception $e) {
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json(['error' => 'Greška pri čuvanju naloga: ' . $e->getMessage()], 500);
                }
                return back()->with('error', 'Greška pri čuvanju naloga.');
            }

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => true, 'nalog' => $nalog->nalog]);
            }

            return redirect()->route('nabavke.nalozi')->with('success', 'Nalog sačuvan: ' . ($nalog->nalog ?? ''));
        }

        return Excel::download(new NalogExport($rows), $fileName);
    }

    /**
     * Store invoice (račun) for a nalog and optionally update its status
     */
    public function storeRacun(Request $request, $nalogId)
    {
        $request->validate([
            'broj_racuna' => 'required|string',
            'datum_racuna' => 'nullable|date',
            'iznos' => 'nullable|numeric',
            'dobavljac' => 'nullable|string',
            'status' => 'nullable|string',
        ]);

        $nalog = \App\Models\Nalog::find($nalogId);
        if (!$nalog) {
            return back()->with('error', 'Nalog nije pronađen.');
        }

        $data = $request->only(['broj_racuna','datum_racuna','iznos','dobavljac']);
        $data['nalog_id'] = $nalog->id;
        $data['created_by'] = auth()->id() ?? null;

        try {
            \App\Models\RacunNaloga::create($data);

            if ($request->filled('status')) {
                $nalog->status = $request->input('status');
                $nalog->save();
            }
        } catch (\Exception $e) {
            return back()->with('error', 'Greška pri čuvanju računa: ' . $e->getMessage());
        }

        return redirect()->route('nabavke.nalozi')->with('success', 'Račun sačuvan i nalog ažuriran.');
    }

    /**
     * Update only the status of a nalog (no invoice).
     */
    public function updateStatus(Request $request, $nalogId)
    {
        $request->validate([
            'status' => 'required|string|in:U pripremi,Poruceno,U toku,Isporuceno,Otkazano',
        ]);

        $nalog = \App\Models\Nalog::find($nalogId);
        if (!$nalog) {
            return back()->with('error', 'Nalog nije pronađen.');
        }

        $oldStatus = $nalog->status;
        $nalog->status = $request->input('status');
        $nalog->save();

        // Notify PM + Menadžer gradilišne dokumentacije when status becomes "Poruceno"
        if ($oldStatus !== 'Poruceno' && $nalog->status === 'Poruceno') {
            try {
                $projectId = $nalog->project_id ?? $nalog->projekat ?? null;
                if ($projectId) {
                    $project = $nalog->project ?? \App\Models\Project::find($projectId);
                    $projectName = $project->name ?? $project->naziv ?? 'Nepoznato';
                    $changedByName = auth()->user()->name ?? 'Nepoznat';

                    $recipients = \App\Models\CommunicationPlan::query()
                        ->where('project_id', $projectId)
                        ->whereNull('deleted_at')
                        ->whereHas('user', function ($qb) {
                            $qb->whereHas('roles', function ($rqb) {
                                $rqb->whereIn('name', ['Menadžer projekta', 'Menadžer gradilišne dokumentacije']);
                            });
                        })
                        ->with('user')
                        ->get()
                        ->pluck('user')
                        ->filter()
                        ->unique('id')
                        ->values();

                        $recipients = \App\Support\NotificationSubscriptions::filterUsers(
                            $recipients,
                            \App\Notifications\NalogStatusPorucenoNotification::class
                        );
                    foreach ($recipients as $u) {
                        $u->notify(new \App\Notifications\NalogStatusPorucenoNotification($nalog, $projectName, $changedByName));
                    }
                }
            } catch (\Throwable $e) {
                \Log::warning('Nalog: slanje notifikacije za status Poruceno nije uspelo: ' . $e->getMessage(), [
                    'nalog_id' => $nalog->id,
                ]);
            }
        }

        // Notify Referent nabavke when status becomes "Isporuceno"
        if ($oldStatus !== 'Isporuceno' && $nalog->status === 'Isporuceno') {
            try {
                $projectId = $nalog->project_id ?? $nalog->projekat ?? null;
                $project = $projectId ? ($nalog->project ?? \App\Models\Project::find($projectId)) : null;
                $projectName = $project->name ?? $project->naziv ?? 'Nepoznato';
                $changedByName = auth()->user()->name ?? 'Nepoznat';

                $rolesToNotify = [
                    'nabavka',
                    'Nabavka',
                    'referent_nabavke',
                    'Referent nabavke',
                    'referent nabavke',
                ];

                $usersToNotify = \App\Models\User::query()
                    ->whereHas('roles', function ($qb) use ($rolesToNotify) {
                        $qb->whereIn('name', $rolesToNotify);
                    })
                    ->get();

                $usersToNotify = \App\Support\NotificationSubscriptions::filterUsers(
                    $usersToNotify,
                    \App\Notifications\NalogStatusIsporucenoNotification::class
                );
                foreach ($usersToNotify as $u) {
                    $u->notify(new \App\Notifications\NalogStatusIsporucenoNotification($nalog, $projectName, $changedByName));
                }
            } catch (\Throwable $e) {
                \Log::warning('Nalog: slanje notifikacije za status Isporuceno nije uspelo: ' . $e->getMessage(), [
                    'nalog_id' => $nalog->id,
                ]);
            }
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'status' => $nalog->status]);
        }

        return redirect()->route('nabavke.nalozi')->with('success', 'Status naloga ažuriran.');
    }

    /**
     * Search and list all 'nalog' entries
     */
    public function nalozi(Request $request)
    {
        $q = $request->query('q');
        $from = $request->query('from');
        $to = $request->query('to');

        $query = Nalog::query();

        // Access control:
        // - Nabavka (rukovodilac/referent/menadžer), admin: svi nalozi
        // - Menadžer projekta: samo projekti iz matrice komunikacije
        // - Menadžer gradilišne dokumentacije: matrica + sopstveni nalozi
        $user = auth()->user();
        if ($user && ! $user->hasAnyRole(self::NALOZI_FULL_ACCESS_ROLES) && $user->hasAnyRole(['Menadžer projekta', 'Menadžer gradilišne dokumentacije'])) {
            $projectIds = \App\Models\CommunicationPlan::where('user_id', $user->id)
                ->whereNull('deleted_at')
                ->pluck('project_id')
                ->map(fn($v) => (int) $v)
                ->filter()
                ->unique()
                ->values()
                ->all();

            if ($user->hasRole('Menadžer projekta')) {
                // Strict: only projects from communication matrix
                if (empty($projectIds)) {
                    $query->whereRaw('1 = 0');
                } else {
                    $query->where(function ($qb) use ($projectIds) {
                        $qb->whereIn('projekat', $projectIds)
                           ->orWhereIn('project_id', $projectIds);
                    });
                }
            } else {
                // Menadžer gradilišne dokumentacije: matrix projects + own created nalogs
                if (empty($projectIds)) {
                    $query->where('created_by', $user->id);
                } else {
                    $query->where(function ($qb) use ($projectIds, $user) {
                        $qb->whereIn('projekat', $projectIds)
                           ->orWhereIn('project_id', $projectIds)
                           ->orWhere('created_by', $user->id);
                    });
                }
            }
        }

        if ($q) {
            $like = '%' . Str::of($q)->trim() . '%';
            $query->where(function($qb) use ($like) {
                $qb->where('nalog', 'like', $like)
                   ->orWhere('dokument', 'like', $like)
                   ->orWhere('naziv_konta', 'like', $like)
                   ->orWhere('opis', 'like', $like);
            });
        }

        if ($from) {
            $query->whereDate('datum_naloga', '>=', $from);
        }
        if ($to) {
            $query->whereDate('datum_naloga', '<=', $to);
        }

        $results = $query->with(['creator', 'otpremnice', 'racuni', 'project', 'items'])->orderBy('datum_naloga', 'desc')->paginate(25)->withQueryString();

        return view('nabavke.nalozi', compact('results', 'q', 'from', 'to'));
    }

    public function destroyNalog($nalogId)
    {
        $nalog = Nalog::findOrFail($nalogId);

        if ($nalog->created_by !== auth()->id() && !auth()->user()->hasAnyRole(['superadmin', 'admin'])) {
            return back()->with('error', 'Nemate dozvolu za brisanje ovog naloga.');
        }

        $nalog->delete();

        return back()->with('success', 'Nalog obrisan.');
    }

    public function storeOtpremnica(Request $request, $nalogId)
    {
        $request->validate([
            'broj_otpremnice' => 'nullable|string',
            'datum_otpremnice' => 'nullable|date',
            'dobavljac' => 'nullable|string',
            'napomena' => 'nullable|string',
            'fajl' => 'required|file|max:20480',
        ]);

        $nalog = Nalog::findOrFail($nalogId);
        $project = $nalog->project;

        $uploadedFile = $request->file('fajl');
        $filename = $uploadedFile->getClientOriginalName();
        $googleFileId = null;

        if ($project && $project->google_refresh_token) {
            $googleCtrl = app(\App\Http\Controllers\GoogleAuthController::class);
            $drivePath = '4.0 Izvođenje/4.06 Nabavka/4.06.02 Nalozi';
            $result = $googleCtrl->upload($project, $request, $uploadedFile, $filename, null, $drivePath);
            $googleFileId = $result['id'] ?? null;
        }

        \App\Models\NalogOtpremnica::create([
            'nalog_id' => $nalog->id,
            'broj_otpremnice' => $request->input('broj_otpremnice'),
            'datum_otpremnice' => $request->input('datum_otpremnice'),
            'dobavljac' => $request->input('dobavljac'),
            'napomena' => $request->input('napomena'),
            'filename' => $filename,
            'google_file_id' => $googleFileId,
            'path' => $googleFileId,
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('nabavke.nalozi')->with('success', 'Otpremnica sačuvana.');
    }

    public function storeSignedNalog(Request $request, $nalogId)
    {
        $request->validate([
            'fajl' => 'required|file|max:20480',
        ]);

        $nalog = Nalog::findOrFail($nalogId);
        $project = $nalog->project;

        $uploadedFile = $request->file('fajl');
        $filename = $uploadedFile->getClientOriginalName();
        $googleFileId = null;

        if ($project && $project->google_refresh_token) {
            $googleCtrl = app(\App\Http\Controllers\GoogleAuthController::class);
            $drivePath = '4.0 Izvođenje/4.06 Nabavka/4.06.02 Nalozi/Potpisani';
            $result = $googleCtrl->upload($project, $request, $uploadedFile, $filename, null, $drivePath);
            $googleFileId = $result['id'] ?? null;
        }

        $nalog->signed_filename = $filename;
        $nalog->signed_google_file_id = $googleFileId;
        $nalog->signed_uploaded_at = now();
        $nalog->save();

        return redirect()->route('nabavke.nalozi')->with('success', 'Potpisani nalog je uploadovan.');
    }

    public function updateNalogItem(Request $request, NalogItem $item)
    {
        $validated = $request->validate([
            'obradjena' => 'nullable|boolean',
        ]);

        $item->obradjena = (bool) ($validated['obradjena'] ?? false);
        $item->save();

        return back()->with('success', 'Stavka je ažurirana.');
    }

    public function updateNalogItemNote(Request $request, NalogItem $item)
    {
        $validated = $request->validate([
            'napomena_obrade' => 'nullable|string|max:2000',
        ]);

        $item->napomena_obrade = $validated['napomena_obrade'] ?? null;
        $item->save();

        return back()->with('success', 'Napomena je sačuvana.');
    }

    public function replaceOtpremnica(Request $request, $otpremnicaId)
    {
        $request->validate([
            'fajl' => 'required|file|max:20480',
        ]);

        $otpremnica = \App\Models\NalogOtpremnica::findOrFail($otpremnicaId);
        $nalog = $otpremnica->nalog;
        $project = $nalog->project;

        if ($otpremnica->google_file_id && $project && $project->google_refresh_token) {
            try {
                $googleCtrl = app(\App\Http\Controllers\GoogleAuthController::class);
                $service = $googleCtrl->getDriveServiceForProject($project);
                $service->files->delete($otpremnica->google_file_id);
            } catch (\Exception $e) {
                \Log::warning('Failed to delete old otpremnica from Drive: ' . $e->getMessage());
            }
        }

        $uploadedFile = $request->file('fajl');
        $filename = $uploadedFile->getClientOriginalName();
        $googleFileId = null;

        if ($project && $project->google_refresh_token) {
            $googleCtrl = app(\App\Http\Controllers\GoogleAuthController::class);
            $drivePath = '4.0 Izvođenje/4.06 Nabavka/4.06.02 Nalozi';
            $result = $googleCtrl->upload($project, $request, $uploadedFile, $filename, null, $drivePath);
            $googleFileId = $result['id'] ?? null;
        }

        $otpremnica->update([
            'filename' => $filename,
            'google_file_id' => $googleFileId,
            'path' => $googleFileId,
        ]);

        return redirect()->route('nabavke.nalozi')->with('success', 'Fajl otpremnice zamenjen.');
    }

    public function destroyOtpremnica($otpremnicaId)
    {
        $otpremnica = \App\Models\NalogOtpremnica::findOrFail($otpremnicaId);
        $nalog = $otpremnica->nalog;
        $project = $nalog->project;

        if ($otpremnica->google_file_id && $project && $project->google_refresh_token) {
            try {
                $googleCtrl = app(\App\Http\Controllers\GoogleAuthController::class);
                $service = $googleCtrl->getDriveServiceForProject($project);
                $service->files->delete($otpremnica->google_file_id);
            } catch (\Exception $e) {
                \Log::warning('Failed to delete otpremnica from Drive: ' . $e->getMessage());
            }
        }

        $otpremnica->delete();

        return redirect()->route('nabavke.nalozi')->with('success', 'Otpremnica obrisana.');
    }
}
