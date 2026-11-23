<?php

namespace App\Http\Controllers;

use App\Http\Adapter\TenderStorage;
use App\Models\AnalizaFile;
use App\Models\CommunicationPlan;
use App\Models\ListaPonuda;
use App\Models\OfferComparison;
use App\Models\OfferComparisonIzlaznaDraft;
use App\Models\PonudaDokument;
use App\Models\Project;
use App\Models\Tender;
use App\Models\TenderDocument;
use App\Models\TenderPonuda;
use App\Models\User;
use App\Services\MailService;
use App\Services\OfferComparison\OfferComparisonStyledIzlaznaExporter;
use App\Services\Ponude\GmailUpitReplyService;
use App\Services\Tender\TenderTeamNotifier;
use App\Services\OfferComparison\OfferComparisonActivityLogger;
use App\Services\ProjectLicnaKartaTep0Sync;
use App\Support\TechnicalDirectorRoles;
use App\Support\TenderDepartmentRoles;
use App\Support\TenderProcessAccess;
use App\Support\TenderSektori;
use App\Models\TenderDokumentComment;
use App\Models\TenderIzvodjenjeDokument;
use App\Support\TenderIzvodjenjeDocs;
use App\Support\TenderTeamAccess;
use App\Support\WorksSiteRoles;
use App\Support\TenderTep0Access;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Exception;
use Illuminate\Support\Str;

class TenderController extends Controller
{
    /** Admin i direktori — pregled svih tendera (bez matrice). */
    private const TENDER_VIEW_ALL_ROLES = [
        'admin',
        'superadmin',
        'Direktor',
        'direktor',
        'Izvrsni direktor',
        'izvrsni direktor',
        'Operativni direktor',
    ];

    private const TENDER_CREATE_ROLES = [
        'admin',
        'superadmin',
        'Direktor',
        'Izvrsni direktor',
        'Operativni',
        'Rukovodilac službe tehnicke pripreme',
        'Referent tehnicke pripreme',
        'Referent tehničke pripreme',
        'Rukovodilac službe nabavke',
        'Rukovodilac projektnog biroa',
        'Rukovodilac sektora projektovanja',
        'Rukovodilac sektora za MEP',
        'Rukovodilac sektora MEP',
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

    /** Tenderska dokumentacija i izlazne ponude (matrica komunikacije + pregled tendera). */
    private const TENDER_DOCS_AND_OFFER_ROLES = [
        'admin',
        'superadmin',
        'Direktor',
        'Izvrsni direktor',
        'Tehnicki direktor',
        'Operativni',
        'Rukovodilac službe tehnicke pripreme',
        'Rukovodilac sluzbe tehnicke pripreme',
        'Referent tehnicke pripreme',
        'Rukovodilac službe nabavke',
        'Rukovodilac sluzbe nabavke',
        'Rukovodilac nabavke',
        'Menadžer službe nabavke',
        'Pravnik',
        'Rukovodilac pravne službe',
        'Rukovodilac pravne sluzbe',
    ];

    private const TENDER_SORT_FIELDS = ['rok_za_predaju', 'prioritet', 'status', 'name'];

    private const TENDER_PRIORITET_ORDER_DESC = ['Visok', 'Srednji', 'Nizak'];

    private const TENDER_STATUS_ORDER_DESC = ['Aktivan', 'Zamrznut', 'Dobijen', 'Odbijen', 'Odustali', 'Otkazan'];

    /** @return list<string> */
    private function rolesIncludingTechnicalDirector(array $roles): array
    {
        return array_values(array_unique(array_merge($roles, TechnicalDirectorRoles::NAMES)));
    }

    private function userSeesAllTenders(?User $u): bool
    {
        if (! $u) {
            return false;
        }

        return TechnicalDirectorRoles::seesAllTendersAndProjects($u)
            || $u->hasAnyRole(self::TENDER_VIEW_ALL_ROLES);
    }

    private function applyCommunicationMatrixConstraints($query, User $u): void
    {
        $email = mb_strtolower(trim((string) $u->email));
        $query->where('inactive', false)
            ->where(function ($q) use ($u, $email) {
                $q->where('user_id', $u->id);
                if ($email !== '') {
                    $q->orWhereRaw('LOWER(email) = ?', [$email]);
                }
            });
    }

    private function userInTenderCommunicationMatrix(Tender $tender, User $u): bool
    {
        return TenderTeamAccess::userInTenderTeam($u, $tender);
    }

    private function userHasTeamFullAccessOnTender(User $u, Tender $tender): bool
    {
        return TenderTeamAccess::hasTeamFullAccess($u, $tender);
    }

    /**
     * Rukovodilac TP: tenderi svog sektora ILI tenderi gde je u matrici komunikacije.
     */
    private function applyRspTpSectorOrMatrixScope($query, User $user): void
    {
        $query->where(function ($q) use ($user) {
            $q->whereHas('teamMembers', function ($tm) use ($user) {
                $this->applyCommunicationMatrixConstraints($tm, $user);
            });
            if (TenderSektori::isConcreteUserSektor($user->sektor ?? null)) {
                $q->orWhere(function ($q2) use ($user) {
                    TenderSektori::scopeTenderMatchesUserSektor($q2, $user->sektor);
                });
            }
        });
    }

    private function rspTpCanViewTender(Tender $tender, User $u): bool
    {
        if ((int) ($tender->created_by ?? 0) === (int) $u->id) {
            return true;
        }

        if ($this->userInTenderCommunicationMatrix($tender, $u)) {
            return true;
        }

        return TenderSektori::isConcreteUserSektor($u->sektor ?? null)
            && TenderSektori::tenderMatchesUserSektor($tender, $u->sektor ?? null);
    }

    /**
     * TODO: filter po office korisnika (office_srbija, office_hrvatska, …) kada tender dobije office polja.
     */
    private function applyOfficeVisibilityScope($query, User $user): void
    {
        // Sledeći sloj — npr. uskladiti users.office_* sa tenders.office ili državom projekta.
    }

    /** Ostali korisnici (ne direktori): samo matrica komunikacije. */
    private function applyMatrixOnlyVisibilityScope($query, User $user): void
    {
        $query->whereHas('teamMembers', function ($q) use ($user) {
            $this->applyCommunicationMatrixConstraints($q, $user);
        });
    }

    private function canViewTender(Tender $tender): bool
    {
        $u = auth()->user();
        if (! $u) {
            return false;
        }

        if ($this->userSeesAllTenders($u)) {
            return true;
        }

        if ((int) ($tender->created_by ?? 0) === (int) $u->id) {
            return true;
        }

        if (TenderTeamAccess::requiresDocumentationTeamForTenderAccess($u)) {
            return $this->userInTenderCommunicationMatrix($tender, $u);
        }

        if (TenderSektori::userIsRspTp($u)) {
            return $this->rspTpCanViewTender($tender, $u);
        }

        if ($u->hasAnyRole(TenderTeamAccess::DOCUMENTATION_REVIEW_ROLES)
            && TenderTeamAccess::canReviewIncomingDocumentation($u, $tender)) {
            return true;
        }

        return $this->userInTenderCommunicationMatrix($tender, $u);
    }

    private function canManageTender(Tender $tender): bool
    {
        $u = auth()->user();
        if (! $u) {
            return false;
        }
        if ($u->hasAnyRole(['admin', 'superadmin'])) {
            return true;
        }

        if ((int) ($tender->created_by ?? 0) === (int) $u->id) {
            return true;
        }

        if (TenderProcessAccess::canManageProcess($u) && $this->canViewTender($tender)) {
            return true;
        }

        if ($u->hasAnyRole(['Pravnik', 'Rukovodilac pravne službe', 'Rukovodilac pravne sluzbe'])
            && $this->canViewTender($tender)) {
            return true;
        }

        if ($this->userHasTeamFullAccessOnTender($u, $tender)) {
            return true;
        }

        return false;
    }

    private function canManageTenderDocsAndOffers(?User $u, Tender $tender): bool
    {
        if (! $u) {
            return false;
        }

        return (($u->hasAnyRole($this->rolesIncludingTechnicalDirector(self::TENDER_DOCS_AND_OFFER_ROLES))
                || TenderProcessAccess::canManageProcess($u))
                && $this->canViewTender($tender))
            || $this->userHasTeamFullAccessOnTender($u, $tender);
    }

    private function canEditTender(Tender $tender): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        if ($u->hasAnyRole($this->rolesIncludingTechnicalDirector(self::TENDER_EDIT_ROLES))
            || TenderProcessAccess::canManageProcess($u)) {
            // Referent TP sme da menja samo tender na kome je u timu / koji je kreirao.
            if (TenderTeamAccess::requiresDocumentationTeamForTenderAccess($u)) {
                return $this->canViewTender($tender);
            }

            return true;
        }

        return $this->canManageTender($tender);
    }

    private function canCreateTender(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        return $u->hasAnyRole($this->rolesIncludingTechnicalDirector(self::TENDER_CREATE_ROLES))
            || TenderProcessAccess::canManageProcess($u);
    }

    private function canDeleteTender(Tender $tender): bool
    {
        return TenderTeamAccess::canDeleteTenderUi(auth()->user(), $tender);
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
        $openTeamTenderId = (int) $request->input('tim');

        if (! $this->userSeesAllTenders($user)) {
            $query->where(function ($q) use ($user, $openTeamTenderId) {
                $q->where('created_by', $user->id);
                $q->orWhere(function ($sub) use ($user) {
                    if (TenderTeamAccess::requiresDocumentationTeamForTenderAccess($user)) {
                        $this->applyMatrixOnlyVisibilityScope($sub, $user);
                    } elseif (TenderSektori::userIsRspTp($user)) {
                        $this->applyRspTpSectorOrMatrixScope($sub, $user);
                    } else {
                        $this->applyMatrixOnlyVisibilityScope($sub, $user);
                    }
                });
                if ($openTeamTenderId > 0 && TenderDepartmentRoles::isDepartmentHead($user)) {
                    $q->orWhere('id', $openTeamTenderId);
                }
            });
            $this->applyOfficeVisibilityScope($query, $user);
        }

        if ($request->filled('statusFilter')) {
            $query->where('status', $request->statusFilter);
        }

        $sortBy = $request->input('sortBy', 'rok_za_predaju');
        $sortDir = $request->input('sortDir', 'desc');
        $this->applyTenderListSorting($query, $sortBy, $sortDir);

        // Keep list query light: teamMembers load lazily when accordion body renders.
        $tenders = $query->with(['creator:id,name', 'tep0UpdatedBy:id,name'])->get();
        $config = Tender::where('name', 'CONFIG')->first(['id', 'name', 'google_client_id', 'google_client_secret', 'google_refresh_token', 'google_folder_id']);
        $statusFilter = $request->input('statusFilter', '');

        return view('tenders.index', compact('tenders', 'config', 'statusFilter', 'sortBy', 'sortDir'));
    }

    private function applyTenderListSorting($query, string $sortBy, string $sortDir): void
    {
        if (! in_array($sortBy, self::TENDER_SORT_FIELDS, true)) {
            $sortBy = 'rok_za_predaju';
        }

        $sortDir = strtolower($sortDir) === 'asc' ? 'asc' : 'desc';

        if ($sortBy === 'prioritet') {
            $order = $sortDir === 'desc'
                ? self::TENDER_PRIORITET_ORDER_DESC
                : array_reverse(self::TENDER_PRIORITET_ORDER_DESC);
            $query->orderByRaw($this->tenderFieldOrderSql('prioritet_tendera', $order));
            $query->orderByDesc('rok_za_predaju');

            return;
        }

        if ($sortBy === 'status') {
            $order = $sortDir === 'desc'
                ? self::TENDER_STATUS_ORDER_DESC
                : array_reverse(self::TENDER_STATUS_ORDER_DESC);
            $query->orderByRaw($this->tenderFieldOrderSql('status', $order));
            $query->orderByRaw($this->tenderFieldOrderSql('prioritet_tendera', self::TENDER_PRIORITET_ORDER_DESC));
            $query->orderByDesc('rok_za_predaju');

            return;
        }

        $query->orderBy($sortBy, $sortDir);
        $query->orderBy('name', 'asc');
    }

    private function tenderFieldOrderSql(string $column, array $values): string
    {
        $allowedColumns = ['prioritet_tendera', 'status'];
        if (! in_array($column, $allowedColumns, true)) {
            throw new \InvalidArgumentException('Nepoznata kolona za sortiranje tendera.');
        }

        $escaped = collect($values)
            ->map(fn ($value) => "'" . str_replace("'", "''", (string) $value) . "'")
            ->implode(', ');

        return "CASE WHEN {$column} IS NULL OR {$column} = '' THEN 1 ELSE 0 END, FIELD({$column}, {$escaped})";
    }

    public function uploadTenderskaPonuda(Request $request, $tenderId)
    {
        $tender = Tender::with(['ponuda.documents', 'ponuda.mailUser'])->findOrFail($tenderId);
        if (! $this->canManageTenderDocsAndOffers(auth()->user(), $tender)) {
            abort(403, 'Nemate dozvolu za izlazne ponude na ovom tenderu.');
        }
        $stagedZip = $this->stagedIzlaznaZip($request, $tender);
        $mailByPonuda = $this->mailRepliesFor($tender->ponuda);
        $preparedByPonuda = $this->preparedIzlazByPonuda($tender->ponuda);

        return view('tenders.formaPonuda', compact('tender', 'stagedZip', 'mailByPonuda', 'preparedByPonuda'));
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
            'files.*' => 'nullable|file|max:512000',
            'varijanta_draft_id' => 'nullable|integer',
            'akcija' => 'nullable|in:sacuvaj,sacuvaj_i_posalji',
            'mail_za' => 'required_if:akcija,sacuvaj_i_posalji|nullable|email|max:255',
            'mail_naslov' => 'nullable|string|max:200',
            'mail_poruka' => 'nullable|string|max:5000',
        ]);

        $tender = Tender::findOrFail($request->tender_id);
        if (! $this->canManageTenderDocsAndOffers(auth()->user(), $tender)) {
            abort(403, 'Nemate dozvolu za upload izlazne ponude na ovom tenderu.');
        }

        $staged = $this->stagedDraftForTender($tender, (int) $request->input('varijanta_draft_id'), true);
        $sendMail = $request->input('akcija') === 'sacuvaj_i_posalji';
        $mailFiles = [];

        // Verzija ponude
        $lastVersion = TenderPonuda::where('tender_id', $tender->id)->max('verzija_br') ?? 0;
        $nextVersion = $lastVersion + 1;

        // Kreiranje ponude
        $ponuda = TenderPonuda::create([
            'tender_id' => $tender->id,
            'user_id' => Auth::id(),
            'prihvacena' => $request->prihvacena ?? 'ne',
            'vrednost' => $request->vrednost,
            'valuta' => $request->valuta ?? 'EUR',
            'pocetak_radova' => $request->pocetak_radova,
            'datum_predavanja' => $request->datum_predavanja,
            'verzija_br' => $nextVersion,
        ]);

        $tenderStorage = new \App\Http\Adapter\TenderStorage();
        $ponudaFolder = 'Tenderi/' . $tender->name . '/Tenderske Ponude/Ponuda_' . $nextVersion;

        // Upload zapisnika sastanka
        if ($request->hasFile('zapisnik_sastanka')) {
            $zapisnikFolder = 'Tenderi/' . $tender->name . '/ZapisniciSastanaka';
            $file = $request->file('zapisnik_sastanka');

            $uploaded = $tenderStorage->uploadFile($zapisnikFolder, $file);

            $ponuda->zapisnik_sastanka_google_id = $uploaded['file_id'];
            $ponuda->save();
        }

        // Upload više fajlova ponude
        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                $uploaded = $tenderStorage->uploadFile($ponudaFolder, $file);
                $mailFiles[] = $file;

                TenderDocument::create([
                    'tender_id' => $tender->id,
                    'tender_ponuda_id' => $ponuda->id,
                    'folder_id' => $uploaded['folder_id'],
                    'file_id' => $uploaded['file_id'],
                    'name' => $uploaded['name'],
                    'path' => $ponudaFolder,
                    'link' => 'https://drive.google.com/file/d/' . $uploaded['file_id'] . '/view',
                ]);
            }
        }

        if ($staged) {
            $zip = $staged['file'];
            $uploaded = $tenderStorage->uploadFile($ponudaFolder, $zip);
            $mailFiles[] = $zip;
            TenderDocument::create([
                'tender_id' => $tender->id,
                'tender_ponuda_id' => $ponuda->id,
                'folder_id' => $uploaded['folder_id'],
                'file_id' => $uploaded['file_id'],
                'name' => $uploaded['name'],
                'path' => $ponudaFolder,
                'link' => 'https://drive.google.com/file/d/' . $uploaded['file_id'] . '/view',
            ]);
            if (Schema::hasColumn('tender_ponudas', 'izlazna_draft_id') && (int) $staged['draft']->tender_ponuda_id > 0) {
                TenderPonuda::query()
                    ->whereKey((int) $staged['draft']->tender_ponuda_id)
                    ->whereNull('izlazna_draft_id')
                    ->update(['izlazna_draft_id' => $staged['draft']->id]);
            }
            $staged['draft']->update([
                'status' => 'published',
                'tender_ponuda_id' => $ponuda->id,
            ]);
            if (Schema::hasColumn('tender_ponudas', 'izlazna_draft_id')) {
                $ponuda->izlazna_draft_id = $staged['draft']->id;
                $ponuda->save();
            }
            $comparison = $staged['draft']->comparison;
            if ($comparison) {
                $meta = is_array($comparison->meta) ? $comparison->meta : [];
                $meta['izlazna_ponuda_id'] = $ponuda->id;
                $meta['izlazna_draft_id'] = $staged['draft']->id;
                $meta['izlazna_ponuda_file_id'] = $uploaded['file_id'];
                $comparison->update(['meta' => $meta]);
                app(OfferComparisonActivityLogger::class)->log($comparison, 'objava', 'v'.$ponuda->verzija_br, [
                    'verzija' => (string) $staged['draft']->version_no,
                ]);
            }
        }

        if ($sendMail) {
            if ($mailFiles === []) {
                return back()->with('error', 'Ponuda je sačuvana, ali mejl nije poslat jer nema priloga.');
            }
            try {
                $subject = trim((string) $request->input('mail_naslov'));
                if ($subject === '') {
                    $subject = 'Izlazna ponuda — '.$tender->name.' v'.$ponuda->verzija_br;
                }
                $body = trim((string) $request->input('mail_poruka'));
                if ($body === '') {
                    $body = 'U prilogu je izlazna ponuda za tender '.$tender->name.', verzija '.$ponuda->verzija_br.'.';
                }
                $sent = (new MailService)->sendUpit(Auth::user(), (string) $request->input('mail_za'), $subject, $body, $mailFiles);
                $this->rememberSentMail($ponuda, (string) $request->input('mail_za'), $subject, $sent);
            } catch (\Throwable $e) {
                return back()->with('error', 'Ponuda je sačuvana. Mejl nije poslat: '.$e->getMessage());
            }

            $variantLabel = $staged
                ? 'varijanta v'.$staged['draft']->version_no.' (ponuda v'.$ponuda->verzija_br.')'
                : 'ponuda v'.$ponuda->verzija_br;
            app(TenderTeamNotifier::class)->variantSent(
                $tender,
                $variantLabel,
                (string) $request->input('mail_za')
            );

            return back()->with('success', 'Ponuda je sačuvana i mejl je poslat.');
        }

        return back()->with('success', 'Ponuda uspešno uploadovana.');
    }

    /**
     * @return array{draft_id: int, version: int, name: string, total: float|null, files: list<string>}|null
     */
    private function stagedIzlaznaZip(Request $request, Tender $tender): ?array
    {
        $reopen = $request->boolean('ponovo');
        $staged = $this->stagedDraftForTender($tender, (int) $request->query('varijanta', 0), $reopen);
        if (! $staged) {
            return null;
        }

        $snapshot = is_array($staged['draft']->snapshot_json) ? $staged['draft']->snapshot_json : [];
        $files = $snapshot['izlazna_zip_files'] ?? null;
        if (! is_array($files) || $files === []) {
            $files = app(OfferComparisonStyledIzlaznaExporter::class)->entryNames($staged['file']->getPathname());
        }

        $source = null;
        $sourceId = (int) $request->query('iz', 0);
        if ($reopen && $sourceId > 0) {
            $source = TenderPonuda::query()
                ->where('tender_id', $tender->id)
                ->whereKey($sourceId)
                ->first();
        }

        return [
            'draft_id' => (int) $staged['draft']->id,
            'version' => (int) $staged['draft']->version_no,
            'name' => $staged['name'],
            'total' => $staged['draft']->total,
            'files' => array_values(array_filter($files, fn ($name) => is_string($name) && $name !== '')),
            'reopen' => $reopen,
            'mail_za' => $source?->mail_za,
            'mail_naslov' => $source?->mail_naslov,
        ];
    }

    /**
     * @return array{draft: OfferComparisonIzlaznaDraft, file: UploadedFile, name: string}|null
     */
    private function stagedDraftForTender(Tender $tender, int $draftId, bool $allowPublished = false): ?array
    {
        if ($draftId <= 0) {
            return null;
        }
        $draft = OfferComparisonIzlaznaDraft::query()->with('comparison')->find($draftId);
        if (! $draft || (int) ($draft->comparison?->tender_id) !== (int) $tender->id) {
            return null;
        }
        if ($draft->isPublished() && ! $allowPublished) {
            return null;
        }
        $snapshot = is_array($draft->snapshot_json) ? $draft->snapshot_json : [];
        $relative = $snapshot['izlazna_zip_path'] ?? null;
        $name = trim((string) ($snapshot['izlazna_zip_name'] ?? ''));
        if (! is_string($relative) || $relative === '' || ! Storage::disk('local')->exists($relative)) {
            return null;
        }
        $absolute = Storage::disk('local')->path($relative);
        if (! is_file($absolute)) {
            return null;
        }
        if ($name === '') {
            $name = 'izlazna-ponuda.zip';
        }

        return [
            'draft' => $draft,
            'name' => $name,
            'file' => new UploadedFile($absolute, $name, 'application/zip', null, true),
        ];
    }

    private function rememberSentMail(TenderPonuda $ponuda, string $to, string $subject, mixed $sent): void
    {
        if (! Schema::hasColumn('tender_ponudas', 'mail_za')) {
            return;
        }

        $ponuda->mail_za = $to;
        $ponuda->mail_naslov = $subject;
        $ponuda->mail_poslat_at = now();
        $ponuda->mail_user_id = Auth::id();
        $ponuda->gmail_message_id = is_object($sent) && method_exists($sent, 'getId') ? $sent->getId() : null;
        $ponuda->gmail_thread_id = is_object($sent) && method_exists($sent, 'getThreadId') ? $sent->getThreadId() : null;
        $ponuda->save();
        Cache::forget('tender-ponuda-reply-'.$ponuda->id);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, TenderPonuda>  $ponude
     * @return array<int, array{state: string, reply: ?array}>
     */
    private function mailRepliesFor($ponude): array
    {
        if (! Schema::hasColumn('tender_ponudas', 'mail_za')) {
            return [];
        }

        $out = [];
        $replies = app(GmailUpitReplyService::class);
        foreach ($ponude as $ponuda) {
            if (! filled($ponuda->mail_za)) {
                continue;
            }
            $sender = $ponuda->mailUser;
            if (! $sender || ! filled($sender->google_refresh_token)) {
                $out[$ponuda->id] = ['state' => 'unavailable', 'reply' => null];
                continue;
            }

            try {
                $reply = Cache::remember(
                    'tender-ponuda-reply-'.$ponuda->id,
                    90,
                    fn () => $replies->latestIncoming(
                        $sender,
                        $ponuda->gmail_thread_id,
                        $ponuda->mail_naslov,
                        $ponuda->mail_poslat_at
                    )
                );
                $out[$ponuda->id] = [
                    'state' => is_array($reply) ? 'reply' : 'none',
                    'reply' => is_array($reply) ? $reply : null,
                ];
            } catch (\Throwable $e) {
                report($e);
                $out[$ponuda->id] = ['state' => 'unavailable', 'reply' => null];
            }
        }

        return $out;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, TenderPonuda>  $ponude
     * @return array<int, array{draft_id: int, version: int}>
     */
    private function preparedIzlazByPonuda($ponude): array
    {
        if ($ponude->isEmpty() || ! Schema::hasTable('offer_comparison_izlazna_drafts')) {
            return [];
        }

        $ponudaIds = $ponude->pluck('id')->filter()->values();
        $draftIds = Schema::hasColumn('tender_ponudas', 'izlazna_draft_id')
            ? $ponude->pluck('izlazna_draft_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()
            : collect();

        $drafts = OfferComparisonIzlaznaDraft::query()
            ->where(function ($query) use ($ponudaIds, $draftIds) {
                $query->whereIn('tender_ponuda_id', $ponudaIds);
                if ($draftIds->isNotEmpty()) {
                    $query->orWhereIn('id', $draftIds);
                }
            })
            ->get();

        $byId = $drafts->keyBy('id');
        $ready = [];
        foreach ($ponude as $ponuda) {
            $draft = $ponuda->izlazna_draft_id ? $byId->get((int) $ponuda->izlazna_draft_id) : null;
            if (! $draft) {
                $draft = $drafts->first(fn ($row) => (int) $row->tender_ponuda_id === (int) $ponuda->id);
            }
            if (! $draft) {
                continue;
            }
            $snapshot = is_array($draft->snapshot_json) ? $draft->snapshot_json : [];
            $relative = $snapshot['izlazna_zip_path'] ?? null;
            if (! is_string($relative) || $relative === '' || ! Storage::disk('local')->exists($relative)) {
                continue;
            }
            $ready[(int) $ponuda->id] = [
                'draft_id' => (int) $draft->id,
                'version' => (int) $draft->version_no,
            ];
        }

        return $ready;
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
            'valuta' => $request->valuta ?? 'EUR',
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
     * @return array<string, mixed>
     */
    private function sektoriValidationRules(): array
    {
        return [
            'sektori' => ['required', 'array', 'min:1'],
            'sektori.*' => ['required', 'string', Rule::in(Tender::SEKTORI)],
        ];
    }

    /**
     * @return list<string>
     */
    private function resolveSektoriForRequest(Request $request): array
    {
        $sektori = TenderSektori::sanitizeList($request->input('sektori', []));
        if ($sektori === []) {
            $sektori = TenderSektori::defaultForCreator(auth()->user());
        }

        return $sektori;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applySektoriToTenderData(array $data, array $sektori): array
    {
        $data['sektori'] = $sektori;
        $data['sektor'] = $sektori[0] ?? null;

        return $data;
    }

    public function store(Request $request)
    {
        if (!$this->canCreateTender()) {
            abort(403, 'Nemate dozvolu da dodate novi tender.');
        }

        $request->merge(['sektori' => $this->resolveSektoriForRequest($request)]);

        $validated = $request->validate(array_merge([
            'name' => 'required|string|max:255',
            'investitor' => 'required|string|max:255',
            'projektant' => 'required|string|max:255',
            'vrsta_projekta' => 'required|string|max:255',
        ], $this->sektoriValidationRules()));

        $sektori = TenderSektori::sanitizeList($validated['sektori'] ?? []);
        $data = $this->applySektoriToTenderData($request->except(['sektori', '_token']), $sektori);
        $data['created_by'] = auth()->id();
        if (blank($data['status'] ?? null)) {
            $data['status'] = 'Aktivan';
        }

        // Guard against double-submit / browser retry creating many identical tenders.
        $recent = Tender::query()
            ->where('created_by', auth()->id())
            ->where('name', $validated['name'])
            ->where('created_at', '>=', now()->subSeconds(60))
            ->orderByDesc('id')
            ->first();
        if ($recent) {
            return redirect()->route('tenders.index')
                ->with('success', 'Tender je već upisan (sprečeno duplo slanje).');
        }

        $tender = Tender::create($data);
        $actorId = auth()->id();
        // Defer notifications so the user is not blocked on a slow Loopia response.
        dispatch(function () use ($tender, $actorId) {
            try {
                $actor = $actorId ? User::query()->find($actorId) : null;
                app(TenderTeamNotifier::class)->opened($tender->fresh() ?? $tender, $actor);
            } catch (\Throwable $e) {
                \Log::warning('Tender opened notify failed', [
                    'tender_id' => $tender->id,
                    'error' => $e->getMessage(),
                ]);
            }
        })->afterResponse();

        return redirect()->route('tenders.index')
            ->with('success', 'Tender je uspešno upisan.');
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
        $request->merge(['sektori' => $this->resolveSektoriForRequest($request)]);
        $request->validate($this->sektoriValidationRules());
        $sektori = TenderSektori::sanitizeList($request->input('sektori', []));
        $data = $this->applySektoriToTenderData($request->except(['sektori', '_token', '_method']), $sektori);
        $oldStatus = trim((string) ($tender->status ?? ''));

        try {
            $tender->update($data);
        } catch (Exception $e) {
            dd($e->getMessage());
        }

        if ($request->exists('status')) {
            $newStatus = trim((string) ($tender->status ?? ''));
            if ($newStatus !== $oldStatus) {
                app(TenderTeamNotifier::class)->statusChanged($tender, $oldStatus, $newStatus, auth()->user());
            }
        }

        return redirect()->route('tenders.index')
            ->with('success', 'Lista tendera je ažurirana.');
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
            'tep0_marza_percent' => 'nullable|integer|min:0|max:1000',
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
        if (! $this->canDeleteTender($tender)) {
            abort(403, 'Nemate dozvolu da obrišete ovaj tender.');
        }

        $user = auth()->user();
        if (! $user->hasAnyRole(['admin', 'superadmin'])) {
            if ($tender->zavodni_broj) {
                return redirect()
                    ->route('tenders.index')
                    ->with('error', 'Tender je na listi aktivnih projekata i ne može biti obrisan. Obratite se administratoru.');
            }
            if (ListaPonuda::where('tender_id', $tender->id)->exists()) {
                return redirect()
                    ->route('tenders.index')
                    ->with('error', 'Tender ima upite ili ponude u evidenciji i ne može biti obrisan.');
            }
        }

        try {
            DB::transaction(function () use ($tender) {
                Project::where('tender_id', $tender->id)->update(['tender_id' => null]);
                CommunicationPlan::where('tender_id', $tender->id)->delete();
                $tender->delete();
            });
        } catch (Exception $e) {
            return redirect()
                ->route('tenders.index')
                ->with('error', 'Brisanje nije uspelo: '.$e->getMessage());
        }

        return redirect()
            ->route('tenders.index')
            ->with('success', 'Tender je obrisan.');
    }

    /**
     * Test brisanje: tender, Drive folder, lista upita i ponuda, dokumenta i analiza.
     * Aktivni projekat ostaje, samo se skida veza ka tenderu.
     */
    public function purge(Tender $tender)
    {
        $user = auth()->user();
        if (! $user || ! $user->hasRole('superadmin')) {
            abort(403, 'Samo superadmin može da obriše sve vezano za tender.');
        }
        if ($tender->name === 'CONFIG') {
            abort(403, 'CONFIG tender se ne briše.');
        }

        $tenderId = (int) $tender->id;
        $tenderName = (string) $tender->name;
        $driveIds = $this->tenderDriveFileIds($tenderId);
        $localFiles = $this->tenderLocalDraftFiles($tenderId);

        try {
            DB::transaction(function () use ($tender, $tenderId) {
                $this->purgeTenderRecords($tender, $tenderId);
            });
        } catch (Exception $e) {
            return redirect()
                ->route('tenders.index')
                ->with('error', 'Brisanje nije uspelo: '.$e->getMessage());
        }

        $driveNote = $this->purgeTenderFiles($tenderName, $driveIds, $localFiles);

        return redirect()
            ->route('tenders.index')
            ->with('success', 'Obrisano je sve vezano za tender „'.$tenderName.'”. Aktivni projekat, ako postoji, ostaje.'.$driveNote);
    }

    /**
     * @return list<string>
     */
    private function tenderDriveFileIds(int $tenderId): array
    {
        $ids = [];
        if (Schema::hasTable('ponuda_dokuments') && Schema::hasTable('lista_ponudas')) {
            $ponudaIds = ListaPonuda::query()->where('tender_id', $tenderId)->pluck('id');
            if ($ponudaIds->isNotEmpty()) {
                $columns = array_values(array_filter(
                    ['google_file_id', 'saglasnost_google_file_id', 'revizija_google_file_id', 'odbijena_google_file_id'],
                    fn (string $column) => Schema::hasColumn('ponuda_dokuments', $column)
                ));
                $docs = $columns === []
                    ? collect()
                    : PonudaDokument::query()->whereIn('lista_ponuda_id', $ponudaIds)->get($columns);
                foreach ($docs as $doc) {
                    foreach ($columns as $column) {
                        if (isset($doc->{$column}) && is_string($doc->{$column}) && trim($doc->{$column}) !== '') {
                            $ids[] = trim($doc->{$column});
                        }
                    }
                }
            }
        }
        if (Schema::hasTable('analiza_files')) {
            $ids = array_merge($ids, AnalizaFile::query()
                ->where('tender_id', $tenderId)
                ->pluck('google_file_id')
                ->filter(fn ($id) => is_string($id) && trim($id) !== '')
                ->map(fn ($id) => trim($id))
                ->all());
        }

        return array_values(array_unique($ids));
    }

    /**
     * @return list<string>
     */
    private function tenderLocalDraftFiles(int $tenderId): array
    {
        if (! Schema::hasTable('offer_comparisons') || ! Schema::hasTable('offer_comparison_izlazna_drafts')) {
            return [];
        }

        $comparisonIds = OfferComparison::query()->where('tender_id', $tenderId)->pluck('id');
        if ($comparisonIds->isEmpty()) {
            return [];
        }

        $paths = [];
        $drafts = OfferComparisonIzlaznaDraft::query()->whereIn('offer_comparison_id', $comparisonIds)->get();
        foreach ($drafts as $draft) {
            $zip = is_array($draft->snapshot_json) ? ($draft->snapshot_json['izlazna_zip_path'] ?? null) : null;
            foreach ([$draft->predmer_disk_path, $draft->predracun_disk_path, $zip] as $relative) {
                if (is_string($relative) && $relative !== '') {
                    $paths[] = $relative;
                }
            }
        }

        return array_values(array_unique($paths));
    }

    private function purgeTenderRecords(Tender $tender, int $tenderId): void
    {
        if (Schema::hasTable('offer_comparisons')) {
            OfferComparison::query()->where('tender_id', $tenderId)->delete();
        }

        $ponudaIds = Schema::hasTable('lista_ponudas')
            ? ListaPonuda::query()->where('tender_id', $tenderId)->pluck('id')
            : collect();

        if ($ponudaIds->isNotEmpty()) {
            if (Schema::hasTable('plan_ugovaranjas') && Schema::hasColumn('plan_ugovaranjas', 'odobrena_lista_ponuda_id')) {
                DB::table('plan_ugovaranjas')->whereIn('odobrena_lista_ponuda_id', $ponudaIds)->update(['odobrena_lista_ponuda_id' => null]);
            }
            if (Schema::hasTable('dinamika_izvodjenjas') && Schema::hasColumn('dinamika_izvodjenjas', 'odobrena_lista_ponuda_id')) {
                DB::table('dinamika_izvodjenjas')->whereIn('odobrena_lista_ponuda_id', $ponudaIds)->update(['odobrena_lista_ponuda_id' => null]);
            }
            if (Schema::hasTable('plan_ugovaranjas') && Schema::hasColumn('plan_ugovaranjas', 'odobrena_ponuda_id') && Schema::hasTable('ponuda_dokuments')) {
                $docIds = PonudaDokument::query()->whereIn('lista_ponuda_id', $ponudaIds)->pluck('id');
                if ($docIds->isNotEmpty()) {
                    DB::table('plan_ugovaranjas')->whereIn('odobrena_ponuda_id', $docIds)->update(['odobrena_ponuda_id' => null]);
                }
            }
            if (Schema::hasTable('predmer_prepare_drafts') && Schema::hasColumn('predmer_prepare_drafts', 'ponuda_dokument_id') && Schema::hasTable('ponuda_dokuments')) {
                $docIds = PonudaDokument::query()->whereIn('lista_ponuda_id', $ponudaIds)->pluck('id');
                if ($docIds->isNotEmpty()) {
                    DB::table('predmer_prepare_drafts')->whereIn('ponuda_dokument_id', $docIds)->update(['ponuda_dokument_id' => null]);
                }
            }
            if (Schema::hasTable('analiza_file_ponuda')) {
                DB::table('analiza_file_ponuda')->whereIn('lista_ponuda_id', $ponudaIds)->delete();
            }
        }

        if (Schema::hasTable('analiza_files')) {
            $fileIds = AnalizaFile::query()->where('tender_id', $tenderId)->pluck('id');
            if ($fileIds->isNotEmpty() && Schema::hasTable('analiza_file_ponuda')) {
                DB::table('analiza_file_ponuda')->whereIn('analiza_file_id', $fileIds)->delete();
            }
            AnalizaFile::query()->where('tender_id', $tenderId)->delete();
        }

        if ($ponudaIds->isNotEmpty()) {
            ListaPonuda::query()->whereIn('id', $ponudaIds)->delete();
        }

        if (Schema::hasTable('ai_documents') && Schema::hasColumn('ai_documents', 'tender_id')) {
            DB::table('ai_documents')->where('tender_id', $tenderId)->update(['tender_id' => null]);
        }

        Project::where('tender_id', $tenderId)->update(['tender_id' => null]);
        CommunicationPlan::where('tender_id', $tenderId)->delete();
        $tender->delete();
    }

    /**
     * @param  list<string>  $driveIds
     * @param  list<string>  $localFiles
     */
    private function purgeTenderFiles(string $tenderName, array $driveIds, array $localFiles): string
    {
        foreach ($localFiles as $relative) {
            if (Storage::disk('local')->exists($relative)) {
                Storage::disk('local')->delete($relative);
            }
        }

        $storage = app(TenderStorage::class);
        $failed = 0;
        foreach ($driveIds as $fileId) {
            try {
                $storage->deleteFileById($fileId);
            } catch (\Throwable $e) {
                $failed++;
                \Log::warning('Tender purge drive file failed', ['file_id' => $fileId, 'error' => $e->getMessage()]);
            }
        }

        try {
            $storage->deleteFolderIfExists('Tenderi/'.trim($tenderName, '/'));
        } catch (\Throwable $e) {
            $failed++;
            \Log::warning('Tender purge drive folder failed', ['tender' => $tenderName, 'error' => $e->getMessage()]);
        }

        return $failed > 0
            ? ' Neki fajlovi na Drive-u nisu obrisani ('.$failed.').'
            : '';
    }

    public function folder(Tender $tender, $path = '')
    {
        if (!$this->canViewTender($tender)) {
            abort(403, "Nemate pristup ovom tenderu.");
        }

        $storage = new \App\Http\Adapter\TenderStorage();

        // Demo / Loopia: allow opening the page without Google Drive configured.
        if (! $storage->isConfigured()) {
            return view('tenders.folder', [
                'tender' => $tender,
                'currentPath' => 'Tenderi/'.$tender->name,
                'folders' => [],
                'documents' => [],
                'canManageDocs' => false,
                'canCommentDocs' => TenderTeamAccess::canReviewIncomingDocumentation(auth()->user(), $tender),
                'documentComments' => collect(),
                'canDefineIzvodjenje' => false,
                'insideFinalOffer' => false,
                'finalOfferPrefix' => '',
                'listingWarning' => 'Google Disk nije povezan — dokumentacija tendra je za sada preskočena. Tender možeš normalno da koristiš (upiti, ponude, status). Drive povezujemo kasnije.',
            ]);
        }

        // Sanitize: ukloni nelegalne karaktere koji bi razbili Drive listing
        // (npr. zalutali "|" iz breadcrumb linka, kontrolni karakteri itd.)
        $rawPath = trim((string) $path, "/ \t\n\r\0\x0B");
        $segmentsClean = array_values(array_filter(
            array_map(fn ($s) => trim($s, " \t\n\r\0\x0B|"), explode('/', $rawPath)),
            fn ($s) => $s !== '' && !preg_match('/[\x00-\x1F\|]/u', $s)
        ));
        $currentPath = implode('/', $segmentsClean);
        $documentationOnly = TenderTeamAccess::hasDocumentationOnlyAccess(auth()->user(), $tender);
        if (
            $documentationOnly
            && collect($segmentsClean)->contains(
                fn (string $segment): bool => mb_strtolower(trim($segment)) === mb_strtolower('Tenderske Ponude')
            )
        ) {
            abort(403, 'Dostupna je samo ulazna tenderska dokumentacija.');
        }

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

        // Dohvati sadržaj — Flysystem, sa fallback na Drive API (navodnici u imenu foldera)
        $listingWarning = null;
        try {
            $contents = collect($storage->listContentsReliable($currentPath, false));
        } catch (\Throwable $e) {
            \Log::warning('Tender folder listing failed', [
                'tender_id' => $tender->id,
                'path' => $currentPath,
                'error' => $e->getMessage(),
            ]);
            $rootPath = 'Tenderi/' . $tender->name;
            if ($currentPath === $rootPath || $currentPath === $tender->name || str_starts_with($currentPath, 'Tenderi/')) {
                try {
                    $contents = collect($storage->listContentsViaDriveApi($currentPath));
                    $listingWarning = 'Folder je učitan alternativnim načinom (Google Drive API) zbog specijalnih karaktera u nazivu.';
                } catch (\Throwable $e2) {
                    $contents = collect();
                    $listingWarning = 'Ne mogu da učitam sadržaj foldera: ' . $e2->getMessage();
                }
            } else {
                return redirect()
                    ->route('tender.folder', ['tender' => $tender->id, 'path' => $rootPath])
                    ->with('warning', 'Putanja nije validna ili više ne postoji. Vraćeno na koren tenderske dokumentacije.');
            }
        }
        // dd($contents);
        $folders = $contents->filter(fn($item) => $item->type() === 'dir')
            ->reject(fn ($item) => $documentationOnly
                && mb_strtolower(trim(basename($item->path()))) === mb_strtolower('Tenderske Ponude'))
            ->map(fn($dir) => [
                'name' => basename($dir->path()),
                'path' => $dir->path(),
                'link' => '#',
                'last_modified' => (isset($dir->lastModified) && $dir->lastModified)
                    ? \Carbon\Carbon::createFromTimestamp($dir->lastModified)
                    : null,
            ])->values()->toArray() ?? [];

        // Dokumenti / fajlovi
        $finalOfferPrefix = TenderIzvodjenjeDocs::finalOfferPrefix($tender);
        $insideFinalOffer = TenderIzvodjenjeDocs::isInsideFinalOffer($currentPath, $finalOfferPrefix);
        $canDefineIzvodjenje = TenderIzvodjenjeDocs::canDefine(auth()->user());
        $marks = collect();
        if (Schema::hasTable('tender_izvodjenje_dokumenta')) {
            $marks = TenderIzvodjenjeDokument::query()
                ->where('tender_id', $tender->id)
                ->get()
                ->keyBy('path');
        }

        $documents = $contents->filter(fn($item) => $item->type() === 'file')
            ->map(function ($file) use ($marks) {
                $fileId = $file->extraMetadata()['id'] ?? null;
                $path = (string) $file->path();
                $mark = $marks->get($path);

                return [
                    'name' => basename($path),
                    'path' => $path,
                    'file_id' => is_string($fileId) ? $fileId : null,
                    'link' => 'https://drive.google.com/file/d/'.($fileId ?? '#').'/view',
                    'za_izvodjenje' => (bool) ($mark->za_izvodjenje ?? false),
                    'je_predmer' => (bool) ($mark->je_predmer ?? false),
                    'last_modified' => (isset($file->lastModified) && $file->lastModified)
                        ? \Carbon\Carbon::createFromTimestamp($file->lastModified)
                        : null,
                ];
            })->values()->toArray() ?? [];

        if (WorksSiteRoles::limitsOfferView(auth()->user())) {
            $marked = WorksSiteRoles::markedIndex((int) $tender->id);
            $documents = array_values(array_filter(
                $documents,
                fn (array $document) => WorksSiteRoles::isMarked($document['path'] ?? null, $document['file_id'] ?? null, $marked)
            ));
        }

        $canManageDocs = $this->canManageTenderDocsAndOffers(auth()->user(), $tender);
        $canCommentDocs = TenderTeamAccess::canReviewIncomingDocumentation(auth()->user(), $tender);
        $documentComments = collect();
        if ($canCommentDocs && Schema::hasTable('tender_dokument_comments') && ! empty($documents)) {
            $paths = collect($documents)->pluck('path')->filter()->values()->all();
            $documentComments = TenderDokumentComment::query()
                ->with('user:id,name')
                ->where('tender_id', $tender->id)
                ->whereIn('source_path', $paths)
                ->orderBy('created_at')
                ->get()
                ->groupBy('source_path');
        }

        return view('tenders.folder', compact(
            'tender',
            'currentPath',
            'folders',
            'documents',
            'canManageDocs',
            'canCommentDocs',
            'documentComments',
            'listingWarning',
            'canDefineIzvodjenje',
            'insideFinalOffer',
            'finalOfferPrefix'
        ));
    }

    public function storeDokumentComment(Request $request, Tender $tender)
    {
        abort_unless(
            TenderTeamAccess::canReviewIncomingDocumentation($request->user(), $tender),
            403,
            'Nemate pristup komentarisanju tenderske dokumentacije.'
        );
        abort_unless(Schema::hasTable('tender_dokument_comments'), 503, 'Tabela komentara nije kreirana — pokreni migracije.');

        $data = $request->validate([
            'source_path' => ['required', 'string', 'max:500'],
            'body' => ['required', 'string', 'max:5000'],
            'return_path' => ['nullable', 'string', 'max:500'],
        ]);

        $sourcePath = trim($data['source_path'], "/ \t\n\r\0\x0B");
        abort_if($sourcePath === '', 422, 'Putanja dokumenta nije ispravna.');

        $rootPrefix = 'Tenderi/'.$tender->name;
        abort_unless(
            $sourcePath === $rootPrefix || str_starts_with($sourcePath, $rootPrefix.'/'),
            422,
            'Dokument ne pripada ovom tenderu.'
        );

        if (
            TenderTeamAccess::hasDocumentationOnlyAccess($request->user(), $tender)
            && collect(explode('/', $sourcePath))->contains(
                fn (string $segment): bool => mb_strtolower(trim($segment)) === mb_strtolower('Tenderske Ponude')
            )
        ) {
            abort(403, 'Nemate pristup izlaznim ponudama.');
        }

        TenderDokumentComment::create([
            'tender_id' => $tender->id,
            'source_path' => $sourcePath,
            'user_id' => $request->user()->id,
            'body' => trim($data['body']),
        ]);

        $returnPath = trim((string) ($data['return_path'] ?? ''), "/ \t\n\r\0\x0B");
        if ($returnPath === '') {
            $returnPath = dirname($sourcePath);
        }

        return redirect()
            ->route('tender.folder', ['tender' => $tender->id, 'path' => $returnPath !== '.' ? $returnPath : $rootPrefix])
            ->with('success', 'Komentar dokumenta je sačuvan.');
    }

    public function updateDokumentComment(Request $request, Tender $tender, TenderDokumentComment $dokumentComment)
    {
        $this->assertOwnDokumentComment($request, $tender, $dokumentComment);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
            'return_path' => ['nullable', 'string', 'max:500'],
        ]);

        $dokumentComment->update(['body' => trim($data['body'])]);

        return $this->redirectToDokumentComment($tender, $dokumentComment, $data['return_path'] ?? null)
            ->with('success', 'Komentar je izmenjen.');
    }

    public function destroyDokumentComment(Request $request, Tender $tender, TenderDokumentComment $dokumentComment)
    {
        $this->assertOwnDokumentComment($request, $tender, $dokumentComment);
        $returnPath = $request->input('return_path');
        $dokumentComment->delete();

        return $this->redirectToDokumentComment($tender, $dokumentComment, is_string($returnPath) ? $returnPath : null)
            ->with('success', 'Komentar je obrisan.');
    }

    private function assertOwnDokumentComment(Request $request, Tender $tender, TenderDokumentComment $dokumentComment): void
    {
        abort_unless(
            TenderTeamAccess::canReviewIncomingDocumentation($request->user(), $tender),
            403,
            'Nemate pristup komentarisanju tenderske dokumentacije.'
        );
        abort_unless((int) $dokumentComment->tender_id === (int) $tender->id, 404);
        abort_unless((int) $dokumentComment->user_id === (int) $request->user()->id, 403, 'Možete menjati samo svoj komentar.');
    }

    private function redirectToDokumentComment(Tender $tender, TenderDokumentComment $dokumentComment, ?string $returnPath)
    {
        $path = trim((string) $returnPath, "/ \t\n\r\0\x0B");
        if ($path === '') {
            $path = dirname((string) $dokumentComment->source_path);
        }
        $rootPrefix = 'Tenderi/'.$tender->name;

        return redirect()->route('tender.folder', [
            'tender' => $tender->id,
            'path' => $path !== '.' ? $path : $rootPrefix,
        ]);
    }

    public function markIzvodjenjeDokumenta(Request $request)
    {
        abort_unless(TenderIzvodjenjeDocs::canDefine(auth()->user()), 403, 'Dokumenta za izvođenje označava koordinator projekta.');
        abort_unless(Schema::hasTable('tender_izvodjenje_dokumenta'), 404);

        $data = $request->validate([
            'tender_id' => 'required|exists:tenders,id',
            'akcija' => 'required|in:izvodjenje,predmer,ukloni',
            'selected' => 'required|array|min:1',
            'selected.*' => 'integer|min:0',
            'files' => 'required|array',
            'files.*.path' => 'required|string|max:500',
            'files.*.name' => 'required|string|max:255',
            'files.*.file_id' => 'nullable|string|max:255',
            'return_path' => 'nullable|string|max:500',
        ]);

        $tender = Tender::findOrFail($data['tender_id']);
        if (! $this->canViewTender($tender)) {
            abort(403, 'Nemate pristup ovom tenderu.');
        }

        $prefix = TenderIzvodjenjeDocs::finalOfferPrefix($tender);
        $applied = 0;
        $skippedFinal = 0;
        foreach ($data['selected'] as $index) {
            $file = $data['files'][$index] ?? null;
            if (! is_array($file)) {
                continue;
            }
            $path = trim((string) $file['path'], '/');
            if ($path === '') {
                continue;
            }
            if (TenderIzvodjenjeDocs::isInsideFinalOffer($path, $prefix)) {
                $skippedFinal++;
                continue;
            }

            $row = TenderIzvodjenjeDokument::query()->firstOrNew([
                'tender_id' => $tender->id,
                'path' => $path,
            ]);
            $row->name = (string) $file['name'];
            $row->file_id = ($file['file_id'] ?? '') !== '' ? (string) $file['file_id'] : null;
            $row->marked_by = auth()->id();

            if ($data['akcija'] === 'izvodjenje') {
                $row->za_izvodjenje = true;
                $row->je_predmer = (bool) $row->je_predmer;
                $row->save();
            } elseif ($data['akcija'] === 'predmer') {
                $row->je_predmer = true;
                $row->za_izvodjenje = (bool) $row->za_izvodjenje;
                $row->save();
            } else {
                if ($row->exists) {
                    $row->delete();
                }
            }
            $applied++;
        }

        $message = match ($data['akcija']) {
            'predmer' => 'Označeno kao predmer za izvođenje: '.$applied.'.',
            'ukloni' => 'Skinuta oznaka sa fajlova: '.$applied.'.',
            default => 'Označeno za izvođenje: '.$applied.'.',
        };
        if ($skippedFinal > 0) {
            $message .= ' Folder finalne ponude je preskočen ('.$skippedFinal.').';
        }

        $returnPath = trim((string) ($data['return_path'] ?? ''));

        return redirect()
            ->route('tender.folder', ['tender' => $tender->id, 'path' => $returnPath !== '' ? $returnPath : null])
            ->with('success', $message);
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
