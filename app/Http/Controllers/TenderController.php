<?php

namespace App\Http\Controllers;

use App\Http\Adapter\TenderStorage;
use App\Models\Tender;
use App\Models\TenderDocument;
use App\Models\TenderPonuda;
use App\Models\User;
use App\Services\ProjectLicnaKartaTep0Sync;
use App\Support\TechnicalDirectorRoles;
use App\Support\TenderTep0Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Exception;
use Illuminate\Support\Str;

class TenderController extends Controller
{
    private const GLOBAL_TENDER_VIEW_ROLES = [
        'admin',
        'superadmin',
        'Direktor',
        'Izvrsni direktor',
        'Operativni',
        'Rukovodilac službe tehnicke pripreme',
        'Rukovodilac službe nabavke',
        'Rukovodilac projektnog biroa',
        'Rukovodilac sektora projektovanja',
        'Rukovodilac pravne službe',
        'Istraživanje i razvoj',
    ];

    private const TENDER_CREATE_ROLES = [
        'admin',
        'superadmin',
        'Direktor',
        'Izvrsni direktor',
        'Operativni',
        'Rukovodilac službe tehnicke pripreme',
        'Rukovodilac službe nabavke',
        'Rukovodilac projektnog biroa',
        'Rukovodilac sektora projektovanja',
        'Rukovodilac pravne službe',
        'Istraživanje i razvoj',
    ];

    private const TENDER_EDIT_ROLES = [
        'admin',
        'superadmin',
        'Direktor',
        'Izvrsni direktor',
        'Operativni',
        'Rukovodilac službe tehnicke pripreme',
        'Referent tehnicke pripreme',
        'Rukovodilac službe nabavke',
        'Rukovodilac projektnog biroa',
        'Rukovodilac sektora projektovanja',
        'Rukovodilac pravne službe',
        'Koordinator projekta',
    ];

    /**
     * Uloge "Rukovodilac sluzbe tehnicke pripreme" sa svim varijantama dijakritike.
     */
    private const RSP_TP_ROLES = [
        'Rukovodilac službe tehnicke pripreme',
        'Rukovodilac sluzbe tehnicke pripreme',
        'Rukovodilac službe tehničke pripreme',
        'Rukovodilac sluzbe tehničke pripreme',
    ];

    /** @return list<string> */
    private function rolesIncludingTechnicalDirector(array $roles): array
    {
        return array_values(array_unique(array_merge($roles, TechnicalDirectorRoles::NAMES)));
    }

    /**
     * Normalizuj naziv sektora za poredjenje (skida dijakritike, ide na lower).
     */
    private function normalizeSektor(?string $s): string
    {
        $s = trim((string) $s);
        if ($s === '') return '';
        $map = [
            'š' => 's', 'Š' => 's',
            'đ' => 'dj', 'Đ' => 'dj',
            'č' => 'c', 'Č' => 'c',
            'ć' => 'c', 'Ć' => 'c',
            'ž' => 'z', 'Ž' => 'z',
        ];
        return mb_strtolower(strtr($s, $map));
    }

    /**
     * "Tehnicka priprema" sektor je specijalan i znaci "vidi sve sektore".
     */
    private function userSeesAllSectors($u): bool
    {
        $sektor = $this->normalizeSektor($u->sektor ?? null);
        if ($sektor === '') return true;
        return in_array($sektor, ['tehnicka priprema', 'tehnicka', 'tp'], true);
    }

    /**
     * Da li korisniku treba primeniti filter po sektoru
     * (npr. Rukovodilac sluzbe tehnicke pripreme ciji sektor je "Opremanje").
     */
    private function isSectorScopedUser($u): bool
    {
        if (!$u) return false;
        // Admin/superadmin/direktori uvek vide sve - bez filtera po sektoru.
        if ($u->hasAnyRole($this->rolesIncludingTechnicalDirector([
            'admin', 'superadmin', 'Direktor', 'direktor', 'Izvrsni direktor', 'izvrsni direktor',
        ]))) {
            return false;
        }
        if (!$u->hasAnyRole(self::RSP_TP_ROLES)) {
            return false;
        }
        // Filter se primenjuje samo ako korisnik ima specifican sektor (ne "Tehnicka priprema").
        return !$this->userSeesAllSectors($u);
    }

    private function canViewTender(Tender $tender): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        if (TechnicalDirectorRoles::seesAllTendersAndProjects($u)) {
            return true;
        }
        if ($u->hasAnyRole($this->rolesIncludingTechnicalDirector([
            'admin', 'superadmin', 'Direktor', 'direktor', 'Izvrsni direktor', 'izvrsni direktor', 'Istraživanje i razvoj',
        ]))) {
            return true;
        }

        // Special rule: If tender was created by "Rukovodilac projektnog biroa",
        // it is visible only to the creator and users in the tender team.
        try {
            $createdByRpb = $tender->created_by
                ? User::role('Rukovodilac projektnog biroa')->whereKey((int) $tender->created_by)->exists()
                : false;
        } catch (\Throwable $e) {
            $createdByRpb = false;
        }
        if ($createdByRpb) {
            if ((int) $tender->created_by === (int) $u->id) return true;
            return $tender->teamMembers()->where('user_id', $u->id)->exists();
        }

        // Sektor-skopovan rukovodilac TP: vidi tendere samo svog sektora
        // (ili one gde je u team-u).
        if ($this->isSectorScopedUser($u)) {
            $userSektor = $this->normalizeSektor($u->sektor);
            $tenderSektor = $this->normalizeSektor($tender->sektor);
            if ($tenderSektor !== '' && $tenderSektor === $userSektor) return true;
            // fallback: ako je u team-u tendera, vidi ga svejedno
            return $tender->teamMembers()->where('user_id', $u->id)->exists();
        }

        if ($u->hasAnyRole($this->rolesIncludingTechnicalDirector(self::GLOBAL_TENDER_VIEW_ROLES))) {
            return true;
        }

        return $tender->teamMembers()->where('user_id', $u->id)->exists();
    }

    private function canManageTender(Tender $tender): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        if ($u->hasAnyRole(['admin', 'superadmin'])) return true;

        return (int) ($tender->created_by ?? 0) === (int) $u->id;
    }

    private function canEditTender(Tender $tender): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        if ($u->hasAnyRole($this->rolesIncludingTechnicalDirector(self::TENDER_EDIT_ROLES))) {
            return true;
        }
        return $this->canManageTender($tender);
    }

    private function canCreateTender(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        return $u->hasAnyRole($this->rolesIncludingTechnicalDirector(self::TENDER_CREATE_ROLES));
    }

    public function updatePonudaStatus(Request $request)
    {
        $request->validate([
            'tender_id' => 'required|exists:tenders,id',
            'ponuda_id' => 'required|exists:tender_ponudas,id',
        ]);

        try {
            $tender = Tender::findOrFail($request->tender_id);
            $ponuda = TenderPonuda::findOrFail($request->ponuda_id);

            // Provera da li tender već ima odobrenu ponudu
            $existingApproved = TenderPonuda::where('tender_id', $tender->id)
                ->where('prihvacena', 'da')
                ->first();

            if ($existingApproved && $existingApproved->id != $ponuda->id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Ovaj tender već ima odobrenu ponudu (#' . $existingApproved->verzija_br . ').',
                ], 400);
            }

            // Odbriši prethodnu ako želiš da bude automatski "ne"
            // TenderPonuda::where('tender_id', $tender->id)->update(['prihvacena' => 'ne']);

            // Odožri novu ponudu
            $ponuda->prihvacena = 'da';
            $ponuda->save();

            return response()->json([
                'success' => true,
                'message' => 'Ponuda je sada odobrena.',
                'ponuda_id' => $ponuda->id,
                'status' => $ponuda->prihvacena
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Već postoji odobrena Ponuda. Ili proverite da li je došlo je do greške: ' . $e->getMessage(),
            ], 500);
        }
    }

    // public function updatePonudaStatus(Request $request)
    // {
    //     $request->validate([
    //         'ponuda_id' => 'required|exists:tender_ponudas,id',
    //         'status' => 'required|in:da,ne',
    //     ]);

    //     try {
    //         $ponuda = TenderPonuda::findOrFail($request->ponuda_id);
    //         $ponuda->prihvacena = $request->status;
    //         $ponuda->save();

    //         return response()->json([
    //             'success' => true,
    //             'message' => 'Status ponude uspešno ažuriran.',
    //             'status' => $ponuda->prihvacena
    //         ]);

    //     } catch (Exception $e) {
    //         return response()->json([
    //             'success' => false,
    //             'message' => 'Došlo je do greške: ' . $e->getMessage(),
    //         ], 500);
    //     }
    // }
    public function index(Request $request)
    {
        $user = auth()->user();
        if (!$user) {
            abort(403, 'Morate biti prijavljeni.');
        }
        $query = Tender::query();

        // Tehnički direktor — svi tenderi, bez filtera.
        if (TechnicalDirectorRoles::seesAllTendersAndProjects($user)) {
            if ($request->filled('statusFilter')) {
                $query->where('status', $request->statusFilter);
            }
            $tenders = $query->orderBy('rok_za_predaju', 'desc')->with(['teamMembers', 'creator', 'tep0UpdatedBy'])->get();
            $config = Tender::where('name', 'CONFIG')->first();
            $statusFilter = $request->input('statusFilter', '');

            return view('tenders.index', compact('tenders', 'config', 'statusFilter'));
        }

        // Special restriction: tenders created by "Rukovodilac projektnog biroa" are visible
        // only to creator + tender team (admin/director bypass).
        if (!$user->hasAnyRole($this->rolesIncludingTechnicalDirector([
            'admin', 'superadmin', 'Direktor', 'direktor', 'Izvrsni direktor', 'izvrsni direktor', 'Istraživanje i razvoj',
        ]))) {
            $rpbIds = [];
            try {
                $rpbIds = User::role('Rukovodilac projektnog biroa')->pluck('id')->map(fn ($v) => (int) $v)->all();
            } catch (\Throwable $e) {
                $rpbIds = [];
            }

            if (!empty($rpbIds)) {
                $query->where(function ($q) use ($rpbIds, $user) {
                    $q->whereNotIn('created_by', $rpbIds)
                        ->orWhere('created_by', $user->id)
                        ->orWhereHas('teamMembers', function ($tm) use ($user) {
                            $tm->where('user_id', $user->id)->whereNotNull('user_id');
                        });
                });
            }
        }

        // Sektor-skopovan rukovodilac TP: prikazi samo tendere svog sektora
        // (ili one gde je clan tima - kao fallback).
        if ($this->isSectorScopedUser($user)) {
            // Sektori se biraju iz fiksne liste (konstanta) - pa je case-insensitive
            // jednakost dovoljna; nije potrebna dijakritika-normalizacija u SQL upitu.
            $userSektor = trim((string) $user->sektor);
            $query->where(function ($q) use ($userSektor, $user) {
                $q->whereRaw('LOWER(sektor) = ?', [mb_strtolower($userSektor)])
                  ->orWhereHas('teamMembers', function ($tm) use ($user) {
                      $tm->where('user_id', $user->id)->whereNotNull('user_id');
                  });
            });
        } elseif (!$user->hasAnyRole($this->rolesIncludingTechnicalDirector(self::GLOBAL_TENDER_VIEW_ROLES))) {
            // Ako korisnik nema globalnu ulogu za pregled, vidi samo tendere gde je u team-u
            $query->whereHas('teamMembers', function ($q) use ($user) {
                $q->where('user_id', $user->id)->whereNotNull('user_id');
            });
        }

        if ($request->filled('statusFilter')) {
            $query->where('status', $request->statusFilter);
        }
        $tenders = $query->orderBy('rok_za_predaju', 'desc')->with(['teamMembers', 'creator', 'tep0UpdatedBy'])->get();
        $config = Tender::where('name', 'CONFIG')->first();
        $statusFilter = $request->input('statusFilter', '');

        return view('tenders.index', compact('tenders', 'config', 'statusFilter'));
    }

    public function uploadTenderskaPonuda($tenderId)
    {
        $tender = Tender::with('ponuda')->find($tenderId);

        return view('tenders.formaPonuda', compact('tender'));
    }

    public function uploadPonuda(Request $request)
    {
        // Konvertuj vrednost - ukloni tačke i zameni zarez sa tačkom
        if ($request->filled('vrednost')) {
            $vrednost = str_replace(['.', ','], ['', '.'], $request->vrednost);
            $request->merge(['vrednost' => $vrednost]);
        }
        
        $request->validate([
            'tender_id' => 'required|exists:tenders,id',
            'vrednost' => 'nullable|numeric',
            'valuta' => 'nullable|in:RSD,EUR',
            'pocetak_radova' => 'nullable|date',
            'datum_predavanja' => 'nullable|date',
            'zapisnik_sastanka' => 'nullable|file|max:512000', // ~500MB
            'files.*' => 'required|file|max:512000',
        ]);

        $tender = Tender::findOrFail($request->tender_id);

        // Verzija ponude
        $lastVersion = TenderPonuda::where('tender_id', $tender->id)->max('verzija_br') ?? 0;
        $nextVersion = $lastVersion + 1;

        // Kreiranje ponude
        $ponuda = TenderPonuda::create([
            'tender_id' => $tender->id,
            'user_id' => Auth::id(),
            'prihvacena' => $request->prihvacena ?? 'ne',
            'vrednost' => $request->vrednost,
            'valuta' => $request->valuta ?? 'RSD',
            'pocetak_radova' => $request->pocetak_radova,
            'datum_predavanja' => $request->datum_predavanja,
            'verzija_br' => $nextVersion,
        ]);

        $tenderStorage = new \App\Http\Adapter\TenderStorage();

        // Upload zapisnika sastanka
        if ($request->hasFile('zapisnik_sastanka')) {
            $folderPath = 'Tenderi/' . $tender->name . '/ZapisniciSastanaka';
            $file = $request->file('zapisnik_sastanka');

            $uploaded = $tenderStorage->uploadFile($folderPath, $file);

            $ponuda->zapisnik_sastanka_google_id = $uploaded['file_id'];
            $ponuda->save();
        }

        // Upload više fajlova ponude
        if ($request->hasFile('files')) {
            $folderPath = 'Tenderi/' . $tender->name . '/Tenderske Ponude/Ponuda_' . $nextVersion;

            foreach ($request->file('files') as $file) {
                $uploaded = $tenderStorage->uploadFile($folderPath, $file);

                TenderDocument::create([
                    'tender_id' => $tender->id,
                    'tender_ponuda_id' => $ponuda->id,
                    'folder_id' => $uploaded['folder_id'],
                    'file_id' => $uploaded['file_id'],
                    'name' => $uploaded['name'],
                    'path' => $folderPath,
                    'link' => 'https://drive.google.com/file/d/' . $uploaded['file_id'] . '/view',
                ]);
            }
        }

        return back()->with('success', 'Ponuda uspešno uploadovana.');
    }

    public function updatePonuda(Request $request, TenderPonuda $ponuda)
    {
        // Konvertuj vrednost - ukloni tačke i zameni zarez sa tačkom
        if ($request->filled('vrednost')) {
            $vrednost = str_replace(['.', ','], ['', '.'], $request->vrednost);
            $request->merge(['vrednost' => $vrednost]);
        }
        
        $request->validate([
            'vrednost' => 'nullable|numeric',
            'valuta' => 'nullable|in:RSD,EUR',
            'pocetak_radova' => 'nullable|date',
            'datum_predavanja' => 'nullable|date',
            'prihvacena' => 'nullable|in:da,ne',
        ]);

        // If marking this offer as approved, unset any other approved offers for the tender
        if (($request->prihvacena ?? 'ne') === 'da') {
            \App\Models\TenderPonuda::where('tender_id', $ponuda->tender_id)
                ->where('id', '!=', $ponuda->id)
                ->update(['prihvacena' => 'ne']);
        }

        $ponuda->update([
            'vrednost' => $request->vrednost,
            'valuta' => $request->valuta ?? 'RSD',
            'pocetak_radova' => $request->pocetak_radova,
            'datum_predavanja' => $request->datum_predavanja,
            'prihvacena' => $request->prihvacena ?? 'ne',
        ]);

        return back()->with('success', 'Ponuda uspešno ažurirana.');
    }

    public function createFolder(Request $request)
    {
        $tenderId = (int) ($request->tender_id ?? 0);
        if ($tenderId > 0) {
            $t = Tender::find($tenderId);
            if ($t && !$this->canManageTender($t)) {
                abort(403, 'Nemate dozvolu da menjate ovaj tender.');
            }
        }

        $folderName = trim($request->folder_name);
        $currentPath = $request ? urldecode(Str::after((string) $request->current_path, 'folders/')) : '';
        $newFolderPath = $currentPath
            ? $currentPath . '/' . $folderName
            : $folderName;
        try {
            $storage = new TenderStorage();
            $storage->createFolder($newFolderPath);

            return redirect()
                ->back()
                ->with('success', 'Folder uspešno kreiran.');
        } catch (Exception $e) {
            return redirect()
                ->back()
                ->with('error', 'Greška pri kreiranju foldera: ' . $e->getMessage());
        }
    }

    public function deleteFolder(Request $request)
    {
        $request->validate([
            'folder_path' => 'required|string',
        ]);

        $tenderId = (int) ($request->tender_id ?? 0);
        if ($tenderId > 0) {
            $t = Tender::find($tenderId);
            if ($t && !$this->canManageTender($t)) {
                abort(403, 'Nemate dozvolu da menjate ovaj tender.');
            }
        }

        try {
            $storage = new TenderStorage();
            $storage->deleteFolder($request->folder_path);

            return back()->with('success', 'Folder uspešno obrisan.');
        } catch (Exception $e) {
            return back()->with('error', 'Greška pri brisanju foldera: ' . $e->getMessage());
        }
    }

    public function uploadFile(Request $request)
    {
        $request->validate([
            'tender_id' => 'required|exists:tenders,id',
            'files.*' => 'required|file', // 20MB
        ]);

        $tender = Tender::findOrFail($request->tender_id);
        if (!$this->canManageTender($tender)) {
            abort(403, 'Nemate dozvolu da menjate ovaj tender.');
        }
        $tenderStorage = new TenderStorage();

        $currentPath = trim($request->current_path ?? '', '/');

        if (str_starts_with($currentPath, 'Tenderi/')) {
            $currentPath = substr($currentPath, strlen('Tenderi/'));
        }

        $folderPath = 'Tenderi/' . $tender->name;
        if ($currentPath !== '') {
            $folderPath .= '/' . $currentPath;
        }
        $folderPath = trim($folderPath, '/');

        foreach ($request->file('files') as $file) {

            $uploaded = $tenderStorage->uploadFile($folderPath, $file);

            TenderDocument::create([
                // 'tender_ponuda_id' => '', //prazno je za manuelni uplaod ne krozfromu
                'tender_id' => $tender->id,
                'folder_id' => $uploaded['folder_id'],
                'file_id' => $uploaded['file_id'],
                'name' => $uploaded['name'],
                'path' => $folderPath,
                'link' => 'https://drive.google.com/file/d/' . $uploaded['file_id'] . '/view',
            ]);
        }

        return back()->with('success', 'Dokumenti uspešno uploadovani.');
    }

    // --- Brisanje fajla ---
    public function deleteFile(Request $request)
    {
        $request->validate([
            'file_path' => 'required|string',
        ]);

        $tenderId = (int) ($request->tender_id ?? 0);
        if ($tenderId > 0) {
            $t = Tender::find($tenderId);
            if ($t && !$this->canManageTender($t)) {
                abort(403, 'Nemate dozvolu da menjate ovaj tender.');
            }
        }

        try {
            $storage = new TenderStorage();
            $storage->deleteFile($request->file_path);

            return back()->with('success', 'Fajl uspešno obrisan.');
        } catch (Exception $e) {
            return back()->with('error', 'Greška pri brisanju fajla: ' . $e->getMessage());
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        if (!$this->canCreateTender()) {
            abort(403, 'Nemate dozvolu da dodate novi tender.');
        }

        $data = $request->all();
        $data['created_by'] = auth()->id();

        // dd($request);
        Tender::create($data);

        return redirect()->route('tenders.index')
            ->with('success', 'Tender created successfully.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Tender $tender)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Tender $tender)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Tender $tender)
    {
        if (!$this->canEditTender($tender)) {
            abort(403, 'Nemate dozvolu da menjate ovaj tender.');
        }
        $data = $request->all();
        // dd($data);
        try {
            $tender->update($data);
        } catch (Exception $e) {
            dd($e->getMessage());
        }

        return redirect()->route('tenders.index')
            ->with('success', 'Lista Tendera je ažurirana.');
    }

    public function updateTep0(Request $request, Tender $tender)
    {
        if (!TenderTep0Access::canEdit(auth()->user())) {
            abort(403, 'TEP 0 na tenderu može da menja samo Rukovodilac službe tehničke pripreme.');
        }
        if (!TenderTep0Access::canView(auth()->user()) || !$this->canViewTender($tender)) {
            abort(403, 'Nemate pristup ovom tenderu.');
        }

        $validated = $request->validate([
            'tep0_osnovni_parametri' => 'nullable|string|max:20000',
            'tep0_ocekivani_prihod' => 'nullable|string|max:20000',
            'tep0_ocekivani_trosak' => 'nullable|string|max:20000',
            'tep0_planirani_pokazatelji' => 'nullable|string|max:20000',
            'tep0_opsti_trosak_gradilista' => 'nullable|string|max:20000',
        ]);

        $tender->update(array_merge($validated, [
            'tep0_updated_by' => auth()->id(),
            'tep0_updated_at' => now(),
        ]));
        $tender->load('tep0UpdatedBy');
        ProjectLicnaKartaTep0Sync::syncTep0ToLinkedProject($tender, auth()->id());

        return redirect()
            ->route('tenders.index')
            ->with('success', 'TEP 0 podaci su sačuvani.' . ($tender->zavodni_broj ? ' Preneseni su na ličnu kartu povezanog projekta.' : ''));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Tender $tender)
    {
        //
    }

    public function folder(Tender $tender, $path = '')
    {
        if (!$this->canViewTender($tender)) {
            abort(403, "Nemate pristup ovom tenderu.");
        }

        $storage = new \App\Http\Adapter\TenderStorage();

        // Sanitize: ukloni nelegalne karaktere koji bi razbili Drive listing
        // (npr. zalutali "|" iz breadcrumb linka, kontrolni karakteri itd.)
        $rawPath = trim((string) $path, "/ \t\n\r\0\x0B");
        $segmentsClean = array_values(array_filter(
            array_map(fn ($s) => trim($s, " \t\n\r\0\x0B|"), explode('/', $rawPath)),
            fn ($s) => $s !== '' && !preg_match('/[\x00-\x1F\|]/u', $s)
        ));
        $currentPath = implode('/', $segmentsClean);

        // Ako nema path, kreiraj folder za tender
        if (!$currentPath) {
            $currentPath = $storage->getOrCreateTenderFolder($tender->name);
        } else {
            // Kreiraj sve foldere u putanji ako ne postoje
            $segments = $segmentsClean;
            $parent = '';
            foreach ($segments as $segment) {
                $parent = $parent ? $parent . '/' . $segment : $segment;
                try {
                    $storage->createFolder($parent);
                } catch (\Throwable $e) {
                    \Log::warning('Tender folder ensure failed', [
                        'tender_id' => $tender->id,
                        'path' => $parent,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        // Dohvati sadržaj (sa graceful fallback na koren ako putanja nije validna)
        try {
            $contents = collect($storage->listContents($currentPath, false));
        } catch (\Throwable $e) {
            \Log::warning('Tender folder listing failed', [
                'tender_id' => $tender->id,
                'path' => $currentPath,
                'error' => $e->getMessage(),
            ]);
            $rootPath = 'Tenderi/' . $tender->name;
            if ($currentPath === $rootPath || $currentPath === $tender->name) {
                $contents = collect();
            } else {
                return redirect()
                    ->route('tender.folder', ['tender' => $tender->id, 'path' => $rootPath])
                    ->with('warning', 'Putanja nije validna ili više ne postoji. Vraćeno na koren tenderske dokumentacije.');
            }
        }
        // dd($contents);
        $folders = $contents->filter(fn($item) => $item->type() === 'dir')
            ->map(fn($dir) => [
                'name' => basename($dir->path()),
                'path' => $dir->path(),
                'link' => '#',
                'last_modified' => isset($dir->lastModified) ? \Carbon\Carbon::createFromTimestamp($dir->lastModified) : null,
            ])->values()->toArray() ?? [];

        // Dokumenti / fajlovi
        $documents = $contents->filter(fn($item) => $item->type() === 'file')
            ->map(fn($file) => [
                'name' => basename($file->path()),
                'path' => $file->path(),
                'link' => 'https://drive.google.com/file/d/' . ($file->extraMetadata()['id'] ?? '#') . '/view'  ?? '#',
                'last_modified' => isset($file->lastModified) ? \Carbon\Carbon::createFromTimestamp($file->lastModified) : null,
            ])->values()->toArray() ?? [];

        return view('tenders.folder', compact('tender', 'currentPath', 'folders', 'documents'));
    }



    /**
     * Proveri i kreiraj folder za tender ako ne postoji.
     */
    private function ensureTenderFolder($tender, $disk)
    {
        $rootFolderName = 'Tenderi';

        $rootDirs = collect($disk->directories(''))->map(fn($d) => basename($d));
        if (!$rootDirs->contains($rootFolderName)) {
            $disk->createDir($rootFolderName);
        }

        $tenderFolderName = $tender->name;
        $tenderDirs = collect($disk->directories($rootFolderName))->map(fn($d) => basename($d));
        if (!$tenderDirs->contains($tenderFolderName)) {
            $disk->createDir($rootFolderName . '/' . $tenderFolderName);
        }
    }
}
