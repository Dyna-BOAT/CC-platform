<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\KontaktOsoba;
use App\Models\PartnerRating;
use App\Models\PoslovniPartner;
use App\Models\PoslovniPartnerActivity;
use App\Support\PoslovniPartnerTaxonomy;
use App\Services\Communication\PartnerMailContact;
use App\Services\Partners\NoviPoslovniPartnerNotifier;
use App\Services\Partners\PoslovniPartnerActivityLogger;
use App\Services\Ponude\PartnerEmailUpitStatsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class PoslovniPartnerController extends Controller
{
    private function partnerActivity(): PoslovniPartnerActivityLogger
    {
        return app(PoslovniPartnerActivityLogger::class);
    }

    private const RUKOVODILAC_NABAVKE_ROLES = [
        'Rukovodilac službe nabavke',
        'Rukovodilac sluzbe nabavke',
        'Rukovodilac nabavke',
    ];

    /** Dodavanje/izmena partnera i kontakata (usklađeno sa dashboard dugmadima). */
    private function canManagePartners(): bool
    {
        $u = auth()->user();
        if (!$u) {
            return false;
        }

        if (\App\Support\UserRoleAccess::hasRolePrefix($u, 'koordinator')
            || \App\Support\WorksSiteRoles::matches($u)) {
            return true;
        }

        return $u->hasAnyRole(array_merge([
            'admin',
            'superadmin',
            'Direktor',
            'direktor',
            ...\App\Support\UserRoleAccess::RESEARCH_DIRECTOR_ROLES,
            'Izvršni direktor',
            'Izvrsni direktor',
            'izvrsni',
            'Tehnički direktor',
            'Tehnicki direktor',
            'tehnicki',
            'Zamenik direktora',
            'Operativni',
            'Rukovodilac službe tehnicke pripreme',
            'Rukovodilac sluzbe tehnicke pripreme',
            'Rukovodilac službe tehničke pripreme',
            'Rukovodilac sluzbe tehničke pripreme',
            'Referent tehnicke pripreme',
            'Referent tehničke pripreme',
            'Menadžer službe nabavke',
            'Menadzer sluzbe nabavke',
            'Menadzer sluzbe nabavke',
            'Referent službe nabavke',
            'Referent sluzbe nabavke',
            'Rukovodilac pravne službe',
            'Rukovodilac pravne sluzbe',
            'Pravnik',
            'Rukovodilac projektnog biroa',
            'Rukovodilac sektora projektovanja',
            'Rukovodilac sektora za MEP',
            'Rukovodilac sektora MEP',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Koordinator radova na gradilištu opremanje',
            'Koordinator radova na gradilistu opremanje',
            'Rukovodilac sektora opremanja',
            'Koordinator radova za HVAC',
            'Koordinator radova za ViK',
            'Menadžer gradilišne dokumentacije',
            'Menadzer gradilisne dokumentacije',
            'Koordinator projekta',
            'Project Manager',
            'PM',
            'Plan i analiza',
            'Plan i anlaiza',
            'Istraživanje i razvoj',
            'Istrazivanje i razvoj',
        ], self::RUKOVODILAC_NABAVKE_ROLES));
    }

    private function assertCanManagePartners(): void
    {
        if (!$this->canManagePartners()) {
            abort(403, 'Nemate dozvolu za upravljanje poslovnim partnerima.');
        }
    }

    private function canRatePartners(): bool
    {
        $u = auth()->user();
        if (!$u) return false;
        return $u->hasAnyRole([
            'Rukovodilac službe nabavke',
            'Rukovodilac sluzbe nabavke',
            'Project Manager',
            'Rukovodilac gradilista',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Koordinator projekta',
            'Koordinator radova za HVAC',
            'Koordinator radova za ViK',
            'Koordinator radova na gradilištu opremanje',
            'Rukovodilac sektora opremanja',
            'Rukovodilac službe tehnicke pripreme',
            'Rukovodilac sluzbe tehnicke pripreme',
            'admin',
            'superadmin',
        ]);
    }

    private function canSeePartnerResearchFields(): bool
    {
        $u = auth()->user();
        if (! $u) {
            return false;
        }

        return $u->hasAnyRole([
            'admin',
            'superadmin',
            'Istraživanje i razvoj',
            'Istrazivanje i razvoj',
        ]);
    }

    public function exportTemplate()
    {
        $fileName = 'poslovni_partner_i_kontakti_template.xlsx';
        return Excel::download(new \App\Exports\PoslovniPartnerKontaktTemplateExport(), $fileName);
    }

    public function importForm()
    {
        return view('partners.import');
    }

    public function import(Request $request)
    {
        $this->assertCanManagePartners();

        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv',
        ]);

        $import = new \App\Imports\PoslovniPartnerKontaktImport(
            auth()->id(),
            $this->canSeePartnerResearchFields()
        );

        DB::beginTransaction();
        try {
            Excel::import($import, $request->file('file'));
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->with('error', 'Greška pri importu: ' . $e->getMessage());
        }

        $result = $import->result();

        return redirect()
            ->route('partners.import.form')
            ->with('success', "Import završen. Partneri: {$result['partners_created']} kreirano, ".($result['partners_skipped'] ?? 0)." već postoji i nije dirano. Kontakti: {$result['contacts_created']} kreirano.")
            ->with('import_errors', $result['errors']);
    }

    public function index(Request $request)
    {
        $query = PoslovniPartner::query()->with('updatedBy');

        if ($request->filled('search')) {
            $query->searchTerm($request->search);
        } else {
            $query->visibleInLists();
        }

        // Uloga partnera (`tip`) — filter sakriven u UI; ostaje u bazi.
        // if ($request->filled('tip')) {
        //     $query->where('tip', $request->tip);
        // }

        $tipPartneraFilter = PoslovniPartnerTaxonomy::normalizeList($request->input('tip_partnera'));
        if ($tipPartneraFilter !== []) {
            $query->where(function ($q) use ($tipPartneraFilter) {
                foreach ($tipPartneraFilter as $tipKey) {
                    $q->orWhereJsonContains('tip_partnera', $tipKey);
                }
            });
        }

        $delatnostFilter = PoslovniPartnerTaxonomy::normalizeList($request->input('delatnost'));
        if ($delatnostFilter !== []) {
            $query->where(function ($q) use ($delatnostFilter) {
                foreach ($delatnostFilter as $delatnostKey) {
                    $q->orWhereJsonContains('delatnost', $delatnostKey);
                }
            });
        }

        if ($request->filled('mesto')) {
            $query->where('mesto', 'like', '%'.$request->mesto.'%');
        }

        if ($request->filled('drzava')) {
            $query->where('drzava', 'like', '%'.$request->drzava.'%');
        }

        // Status — uklonjen iz napredne pretrage (ostaje na formi/kartici).
        // if ($request->filled('partner_status')) {
        //     $query->where('partner_status', $request->partner_status);
        // }

        $partners = $query
            ->with([
                'ratings' => function ($q) {
                    $q->select('id', 'partner_id', 'user_id', 'stars', 'comment', 'created_at', 'updated_at');
                },
                'ratings.user:id,name',
            ])
            ->orderBy('naziv', 'asc')
            ->get();

        return view('partners.index', [
            'partners' => $partners,
            'tipPartneraOptions' => PoslovniPartnerTaxonomy::tipPartneraOptions(),
            'delatnostOptions' => PoslovniPartnerTaxonomy::delatnostOptions(),
            'canManagePartners' => $this->canManagePartners(),
        ]);
    }

    public function create()
    {
        $this->assertCanManagePartners();

        $subcategories = \App\Models\PoslovniPartnerSubcategory::orderBy('naziv')->get();
        $grupe = GrupaRadova::orderBy('sifra')->get();
        $vrste = VrstaRadova::orderBy('naziv')->get();
        $pozicije = PozicijaRadova::orderBy('naziv')->get();
        $podpozicije = PodpozicijaRadova::orderBy('naziv')->get();
        return view('partners.create', [
            'subcategories' => $subcategories,
            'grupe' => $grupe,
            'vrste' => $vrste,
            'pozicije' => $pozicije,
            'podpozicije' => $podpozicije,
            'canSeePartnerResearchFields' => $this->canSeePartnerResearchFields(),
        ]);
    }

    public function store(Request $request)
    {
        $this->assertCanManagePartners();

        // Normalizuj PIB.
        $pibInput = trim((string) $request->input('pib', ''));
        $request->merge(['pib' => $pibInput]);

        $request->validate([
            'naziv' => 'required|string|max:255|unique:poslovni_partners,naziv',
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|string|max:255',
            'pib' => ['required', 'string', 'max:255', $this->pibUniqueInDrzava($request)],
            'identifikacioni_broj' => 'nullable|string|max:255',
            'mesto' => 'nullable|string|max:255',
            'drzava' => 'nullable|string|max:255',
            'tip' => 'required|in:investitor,podizvodjac,dobavljac,projektant,ostalo',
            'tip_partnera' => 'nullable|array',
            'tip_partnera.*' => 'string|in:'.implode(',', PoslovniPartnerTaxonomy::validTipPartneraKeys()),
            'delatnost' => 'nullable|array',
            'delatnost.*' => 'string|in:'.implode(',', PoslovniPartnerTaxonomy::validDelatnostKeys()),
            'primarna_delatnost' => 'nullable|string|max:20000',
            'partner_status' => 'nullable|string|in:proveriti_bilanse,aktivan,potencijalni_partner,nije_za_saradnju',
            'partner_status_komentar' => 'nullable|string|max:20000',
            'prihod_2025' => 'nullable|numeric|min:0|max:9999999999999.99',
            'broj_zaposlenih' => 'nullable|integer|min:0|max:10000000',
            'kadrovski_potencijal' => 'nullable|string|max:255',
            'inostranstvo' => 'nullable|string|max:255',
            'fleksibilnost_placanja' => 'nullable|string|max:255',
            'subcategory_id' => 'nullable|exists:poslovni_partner_subcategories,id',
            'broj_dana_placanja' => 'nullable|integer|min:0|max:365',
            'datum_placanja' => 'nullable|date',
            'kategorije_radova' => 'nullable|array',
            'kategorije_radova.*.grupa_id' => 'nullable|exists:grupa_radovas,id',
            'kategorije_radova.*.vrsta_id' => 'nullable|exists:vrsta_radovas,id',
            'kategorije_radova.*.pozicija_id' => 'nullable|exists:pozicija_radovas,id',
            'kategorije_radova.*.podpozicija_id' => 'nullable|exists:podpozicija_radovas,id',
            'kontakti' => 'nullable|array',
            'kontakti.*.ime' => 'nullable|string|max:255',
            'kontakti.*.email' => 'nullable|email|max:255',
            'kontakti.*.telefon' => 'nullable|string|max:50',
            'kontakti.*.pozicija' => 'nullable|string|max:255',
        ], [
            'pib.unique' => 'Poslovni partner sa unetim '.$this->poreznaOznakaIzZahteva($request).'-om u toj državi već postoji.',
            'pib.required' => $this->poreznaOznakaIzZahteva($request).' je obavezno polje.',
            'naziv.unique' => 'Poslovni partner sa unetim nazivom već postoji u sistemu.',
        ]);

        $data = $request->all();
        $data['user_id'] = auth()->id();
        $data['tip_partnera'] = PoslovniPartnerTaxonomy::normalizeList($request->input('tip_partnera'));
        $data['delatnost'] = PoslovniPartnerTaxonomy::normalizeList($request->input('delatnost'));
        if ($data['tip_partnera'] === []) {
            $data['tip_partnera'] = null;
        }
        if ($data['delatnost'] === []) {
            $data['delatnost'] = null;
        }

        if (! $this->canSeePartnerResearchFields()) {
            unset($data['prihod_2025'], $data['broj_zaposlenih']);
        } else {
            $data['prihod_2025'] = $request->filled('prihod_2025') ? $request->input('prihod_2025') : null;
            $data['broj_zaposlenih'] = $request->filled('broj_zaposlenih') ? (int) $request->input('broj_zaposlenih') : null;
        }

        if (!empty($data['website'])) {
            $data['website'] = trim((string) $data['website']);
        }

        if (($data['tip'] ?? null) !== 'podizvodjac') {
            $data['kadrovski_potencijal'] = null;
            $data['inostranstvo'] = null;
            $data['fleksibilnost_placanja'] = null;
        }

        $partner = PoslovniPartner::create($data);
        $this->partnerActivity()->logCreated($partner);

        // Save kategorije radova
        if ($request->has('kategorije_radova')) {
            foreach ($request->kategorije_radova as $kategorija) {
                if (!empty($kategorija['grupa_id']) || !empty($kategorija['vrsta_id']) || 
                    !empty($kategorija['pozicija_id']) || !empty($kategorija['podpozicija_id'])) {
                    \App\Models\PartnerKategorijeRadova::create([
                        'partner_id' => $partner->id,
                        'grupa_radova_id' => $kategorija['grupa_id'] ?? null,
                        'vrsta_radova_id' => $kategorija['vrsta_id'] ?? null,
                        'pozicija_radova_id' => $kategorija['pozicija_id'] ?? null,
                        'podpozicija_radova_id' => $kategorija['podpozicija_id'] ?? null,
                    ]);
                }
            }
        }

        $this->createKontaktiFromRequest($partner, $request);
        app(NoviPoslovniPartnerNotifier::class)->notify($partner);

        if ($partner->tip === PoslovniPartner::TIP_OSTALO) {
            return redirect()
                ->route('partners.edit', $partner)
                ->with('success', 'Poslovni partner uspešno dodat! (tip Ostalo — nije na listi partnera)');
        }

        return redirect()->route('partners.index')->with('success', 'Poslovni partner uspešno dodat!');
    }

    public function edit(PoslovniPartner $partner)
    {
        $this->assertCanManagePartners();

        $partner->load(['kategorijeRadova', 'kontakti']);
        $subcategories = \App\Models\PoslovniPartnerSubcategory::orderBy('naziv')->get();
        $grupe = \App\Models\Kategorije\GrupaRadova::orderBy('sifra')->get();
        $vrste = \App\Models\Kategorije\VrstaRadova::orderBy('naziv')->get();
        $pozicije = \App\Models\Kategorije\PozicijaRadova::orderBy('naziv')->get();
        $podpozicije = \App\Models\Kategorije\PodpozicijaRadova::orderBy('naziv')->get();
        return view('partners.edit', [
            'partner' => $partner,
            'subcategories' => $subcategories,
            'grupe' => $grupe,
            'vrste' => $vrste,
            'pozicije' => $pozicije,
            'podpozicije' => $podpozicije,
            'canSeePartnerResearchFields' => $this->canSeePartnerResearchFields(),
        ]);
    }

    public function update(Request $request, PoslovniPartner $partner)
    {
        $this->assertCanManagePartners();

        // Normalizuj PIB.
        $pibInput = trim((string) $request->input('pib', ''));
        $request->merge(['pib' => $pibInput]);

        $request->validate([
            'naziv' => 'required|string|max:255|unique:poslovni_partners,naziv,' . $partner->id,
            'email' => 'nullable|email|max:255',
            'website' => 'nullable|string|max:255',
            'pib' => ['required', 'string', 'max:255', $this->pibUniqueInDrzava($request, (int) $partner->id)],
            'identifikacioni_broj' => 'nullable|string|max:255',
            'mesto' => 'nullable|string|max:255',
            'drzava' => 'nullable|string|max:255',
            'tip' => 'required|in:investitor,podizvodjac,dobavljac,projektant,ostalo',
            'tip_partnera' => 'nullable|array',
            'tip_partnera.*' => 'string|in:'.implode(',', PoslovniPartnerTaxonomy::validTipPartneraKeys()),
            'delatnost' => 'nullable|array',
            'delatnost.*' => 'string|in:'.implode(',', PoslovniPartnerTaxonomy::validDelatnostKeys()),
            'primarna_delatnost' => 'nullable|string|max:20000',
            'partner_status' => 'nullable|string|in:proveriti_bilanse,aktivan,potencijalni_partner,nije_za_saradnju',
            'partner_status_komentar' => 'nullable|string|max:20000',
            'prihod_2025' => 'nullable|numeric|min:0|max:9999999999999.99',
            'broj_zaposlenih' => 'nullable|integer|min:0|max:10000000',
            'kadrovski_potencijal' => 'nullable|string|max:255',
            'inostranstvo' => 'nullable|string|max:255',
            'fleksibilnost_placanja' => 'nullable|string|max:255',
            'subcategory_id' => 'nullable|exists:poslovni_partner_subcategories,id',
            'broj_dana_placanja' => 'nullable|integer|min:0|max:365',
            'datum_placanja' => 'nullable|date',
            'kategorije_radova' => 'nullable|array',
            'kategorije_radova.*.grupa_id' => 'nullable|exists:grupa_radovas,id',
            'kategorije_radova.*.vrsta_id' => 'nullable|exists:vrsta_radovas,id',
            'kategorije_radova.*.pozicija_id' => 'nullable|exists:pozicija_radovas,id',
            'kategorije_radova.*.podpozicija_id' => 'nullable|exists:podpozicija_radovas,id',
        ], [
            'pib.unique' => 'Poslovni partner sa unetim '.$this->poreznaOznakaIzZahteva($request).'-om u toj državi već postoji.',
            'pib.required' => $this->poreznaOznakaIzZahteva($request).' je obavezno polje.',
            'naziv.unique' => 'Poslovni partner sa unetim nazivom već postoji u sistemu.',
        ]);

        $data = $request->all();
        $data['user_id'] = auth()->id();
        $data['tip_partnera'] = PoslovniPartnerTaxonomy::normalizeList($request->input('tip_partnera'));
        $data['delatnost'] = PoslovniPartnerTaxonomy::normalizeList($request->input('delatnost'));
        if ($data['tip_partnera'] === []) {
            $data['tip_partnera'] = null;
        }
        if ($data['delatnost'] === []) {
            $data['delatnost'] = null;
        }

        if (! $this->canSeePartnerResearchFields()) {
            unset($data['prihod_2025'], $data['broj_zaposlenih']);
        } else {
            $data['prihod_2025'] = $request->filled('prihod_2025') ? $request->input('prihod_2025') : null;
            $data['broj_zaposlenih'] = $request->filled('broj_zaposlenih') ? (int) $request->input('broj_zaposlenih') : null;
        }

        if (!empty($data['website'])) {
            $data['website'] = trim((string) $data['website']);
        }

        if (($data['tip'] ?? null) !== 'podizvodjac') {
            $data['kadrovski_potencijal'] = null;
            $data['inostranstvo'] = null;
            $data['fleksibilnost_placanja'] = null;
        }

        $before = $this->partnerActivity()->partnerSnapshot($partner);
        $partner->update($data);
        $partner->refresh();
        $this->partnerActivity()->logUpdated(
            $partner,
            $before,
            $this->partnerActivity()->partnerSnapshot($partner)
        );

        // Update kategorije radova - delete old and add new
        if ($request->has('kategorije_radova')) {
            $partner->kategorijeRadova()->delete();
            foreach ($request->kategorije_radova as $kategorija) {
                if (!empty($kategorija['grupa_id']) || !empty($kategorija['vrsta_id']) || 
                    !empty($kategorija['pozicija_id']) || !empty($kategorija['podpozicija_id'])) {
                    \App\Models\PartnerKategorijeRadova::create([
                        'partner_id' => $partner->id,
                        'grupa_radova_id' => $kategorija['grupa_id'] ?? null,
                        'vrsta_radova_id' => $kategorija['vrsta_id'] ?? null,
                        'pozicija_radova_id' => $kategorija['pozicija_id'] ?? null,
                        'podpozicija_radova_id' => $kategorija['podpozicija_id'] ?? null,
                    ]);
                }
            }
        }

        if ($partner->tip === PoslovniPartner::TIP_OSTALO) {
            return redirect()
                ->route('partners.edit', $partner)
                ->with('success', 'Poslovni partner uspešno ažuriran! (tip Ostalo — nije na listi partnera)');
        }

        return redirect()->route('partners.index')->with('success', 'Poslovni partner uspešno ažuriran!');
    }

    public function destroy(PoslovniPartner $partner)
    {
        $this->assertCanManagePartners();

        $blocks = [];
        try {
            if ($partner->ugovoriInvestitora()->exists()) {
                $blocks[] = 'ugovori sa investitorom';
            }
        } catch (\Throwable $e) {
            // ignore schema mismatches on optional relations
        }
        try {
            if ($partner->ugovoriKooperant()->exists()) {
                $blocks[] = 'ugovori podizvođača';
            }
        } catch (\Throwable $e) {
        }
        try {
            if ($partner->planUgovaranja()->exists()) {
                $blocks[] = 'plan ugovaranja';
            }
        } catch (\Throwable $e) {
        }
        try {
            if (\Illuminate\Support\Facades\Schema::hasColumn('plan_nabavkas', 'poslovni_partner_id')
                && $partner->planNabavke()->exists()) {
                $blocks[] = 'plan nabavke';
            }
        } catch (\Throwable $e) {
        }

        if ($blocks !== []) {
            return back()->with(
                'error',
                'Partner se ne može obrisati jer je povezan sa: '.implode(', ', $blocks).'.'
            );
        }

        try {
            DB::transaction(function () use ($partner) {
                $partner->ratings()->delete();
                if (\Illuminate\Support\Facades\Schema::hasTable('partner_kategorije_radova')) {
                    $partner->kategorijeRadova()->delete();
                }
                $partner->emailUpitStats()->delete();
                // Contacts cascade via FK; delete explicitly for clarity on hosts without FK enforce.
                $partner->kontakti()->delete();
                if (\Illuminate\Support\Facades\Schema::hasTable('poslovni_partner_activities')) {
                    PoslovniPartnerActivity::query()
                        ->where('poslovni_partner_id', $partner->id)
                        ->delete();
                }
                $partner->delete();
            });
        } catch (\Throwable $e) {
            report($e);

            return back()->with(
                'error',
                'Partner se ne može obrisati (postoje vezani zapisi u drugim modulima).'
            );
        }

        return redirect()
            ->route('partners.index')
            ->with('success', 'Poslovni partner je obrisan.');
    }

    public function panel(PoslovniPartner $partner, PartnerEmailUpitStatsService $emailUpitStats)
    {
        $partner->load([
            'kategorijeRadova.grupaRadova', 
            'kategorijeRadova.vrstaRadova', 
            'kategorijeRadova.pozicijaRadova', 
            'kategorijeRadova.podpozicijaRadova',
            'planUgovaranja',
            'ugovoriKooperant.planUgovaranja.grupaRadova',
            'ugovoriKooperant.planUgovaranja.project',
            'ugovoriKooperant.aneksi',
            'kontakti',
            'ratings.user',
            'updatedBy',
        ]);

        $ponudeStats = $partner->ponudeStatistika();
        $ugovoreniPeriod = $partner->ugovoreniPeriod();
        $ugovoriKooperanta = $partner->ugovoriKooperant()->with(['planUgovaranja.project', 'planUgovaranja.grupaRadova', 'aneksi'])->orderBy('created_at', 'desc')->get();
        $emailUpitStatsRows = $emailUpitStats->statsForPartnerDisplay($partner);
        $partnerActivityEntries = $this->partnerActivity()->entriesForPartner(
            $partner,
            $this->canSeePartnerResearchFields()
        );
        $partnerActivityEntries = array_values(array_filter(
            $partnerActivityEntries,
            static fn (array $e) => empty($e['hidden'])
        ));

        return view('partner.kartica', compact(
            'partner',
            'ponudeStats',
            'ugovoreniPeriod',
            'ugovoriKooperanta',
            'emailUpitStatsRows',
            'partnerActivityEntries'
        ))
            ->with('canManagePartners', $this->canManagePartners())
            ->with('canRatePartners', $this->canRatePartners())
            ->with('canSeePartnerResearchFields', $this->canSeePartnerResearchFields());
    }

    public function upsertRating(Request $request, PoslovniPartner $partner)
    {
        if (!auth()->check()) abort(403);
        if (!$this->canRatePartners()) abort(403);

        $data = $request->validate([
            'stars' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:20000',
        ]);

        PartnerRating::updateOrCreate(
            ['partner_id' => $partner->id, 'user_id' => auth()->id()],
            ['stars' => (int) $data['stars'], 'comment' => $data['comment'] ?? null]
        );

        return redirect()->back()->with('success', 'Ocena partnera je sačuvana.');
    }


    public function dodajKontakt(Request $request, PoslovniPartner $partner)
    {
        $this->assertCanManagePartners();

        $request->validate([
            'ime' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'telefon' => 'nullable|string|max:50',
            'pozicija' => 'nullable|string|max:255',
            'inactive' => 'nullable|boolean',
        ]);

        $data = $request->only(['ime', 'email', 'telefon', 'pozicija', 'inactive']);
        $data['ime'] = trim((string) ($data['ime'] ?? ''));
        $data['prezime'] = null;
        $data['inactive'] = (bool) ($data['inactive'] ?? false);

        $kontakt = $partner->kontakti()->create($data);
        $this->partnerActivity()->logKontaktCreated($partner, $kontakt);

        return redirect()->back()->with('success', 'Kontakt osoba uspešno dodata!');
    }

    public function updateKontakt(Request $request, PoslovniPartner $partner, KontaktOsoba $kontakt)
    {
        $this->assertCanManagePartners();

        if ((int) $kontakt->partner_id !== (int) $partner->id) {
            abort(404);
        }

        $request->validate([
            'ime' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'telefon' => 'nullable|string|max:50',
            'pozicija' => 'nullable|string|max:255',
            'inactive' => 'nullable|boolean',
        ]);

        $data = $request->only(['ime', 'email', 'telefon', 'pozicija', 'inactive']);
        $data['ime'] = trim((string) ($data['ime'] ?? ''));
        $data['prezime'] = null;
        $data['inactive'] = (bool) ($data['inactive'] ?? false);
        $before = $this->partnerActivity()->kontaktSnapshot($kontakt);
        $kontakt->update($data);
        $kontakt->refresh();
        app(PartnerMailContact::class)->refreshFromKontakt($kontakt);
        $this->partnerActivity()->logKontaktUpdated(
            $partner,
            $kontakt,
            $before,
            $this->partnerActivity()->kontaktSnapshot($kontakt)
        );

        return redirect()->back()->with('success', 'Kontakt osoba uspešno ažurirana!');
    }

    private function poreznaOznakaIzZahteva(Request $request): string
    {
        return PoslovniPartner::poreznaOznaka($request->input('drzava'));
    }

    private function pibUniqueInDrzava(Request $request, ?int $ignoreId = null): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($request, $ignoreId): void {
            $existing = PoslovniPartner::findByPorezniBroj((string) $value, $request->input('drzava'));
            if (! $existing || ($ignoreId !== null && (int) $existing->id === $ignoreId)) {
                return;
            }

            $oznaka = $this->poreznaOznakaIzZahteva($request);
            $fail('Poslovni partner sa unetim '.$oznaka.'-om u toj državi već postoji.');
        };
    }

    private function createKontaktiFromRequest(PoslovniPartner $partner, Request $request): void
    {
        foreach ((array) $request->input('kontakti', []) as $kontakt) {
            $ime = trim((string) ($kontakt['ime'] ?? ''));
            if ($ime === '') {
                continue;
            }

            $created = $partner->kontakti()->create([
                'ime' => $ime,
                'prezime' => null,
                'email' => $kontakt['email'] ?? null,
                'telefon' => $kontakt['telefon'] ?? null,
                'pozicija' => $kontakt['pozicija'] ?? null,
                'inactive' => false,
            ]);
            $this->partnerActivity()->logKontaktCreated($partner, $created);
        }
    }

    public function dodajKategoriju(Request $request, PoslovniPartner $partner)
    {
        $request->validate([
            'grupa_radova_id' => 'required|exists:grupa_radovas,id',
            'vrsta_radova_id' => 'nullable|exists:vrsta_radovas,id',
            'pozicija_radova_id' => 'nullable|exists:pozicija_radovas,id',
            'podpozicija_radova_id' => 'nullable|exists:podpozicija_radovas,id',
        ]);

        $partner->kategorijeRadova()->create([
            'grupa_radova_id' => $request->grupa_radova_id,
            'vrsta_radova_id' => $request->vrsta_radova_id,
            'pozicija_radova_id' => $request->pozicija_radova_id,
            'podpozicija_radova_id' => $request->podpozicija_radova_id,
        ]);

        return redirect()->back()->with('success', 'Kategorija radova uspešno dodata!');
    }

    public function ukloniKategoriju(PoslovniPartner $partner, $kategorijaId)
    {
        $kategorija = \App\Models\PartnerKategorijeRadova::where('id', $kategorijaId)
            ->where('partner_id', $partner->id)
            ->firstOrFail();
        
        $kategorija->delete();

        return redirect()->back()->with('success', 'Kategorija radova uspešno uklonjena!');
    }
}
