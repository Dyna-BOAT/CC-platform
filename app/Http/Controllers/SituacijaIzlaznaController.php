<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\SituacijaIzlazna;
use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use App\Models\PoslovniPartner;
use App\Services\Finance\IzlaznaSituacijaObracunService;
use App\Services\Finance\PsitIzlaznaFakturaLookupService;
use App\Services\Finance\SituacijaFakturaDocxExporter;
use App\Services\Finance\SituacijaObracunDriveService;
use App\Services\Finance\StructuraSituacijaObracunService;
use App\Support\SituacijaDinarPrikaz;
use App\Models\UgovorInvestitor;
use App\Models\AnexUgovorInvestitor;
use App\Support\SituacijaRekapitulacijaStavkeSync;
use App\Support\ProjectRekapitulacijaStavkeSync;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class SituacijaIzlaznaController extends Controller
{
    public function index(Project $project, Request $request)
    {
        $obracunService = app(IzlaznaSituacijaObracunService::class);

        $ugovoriInvestitor = $project->ugovorInvestitora()
            ->with(['anexi', 'poslovniPartner', 'project'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $ugovor = $this->primaryUgovorInvestitor($ugovoriInvestitor);
        $investitor = $ugovor ? $ugovor->poslovniPartner : null;
        $anexiInvestitor = $ugovoriInvestitor->flatMap(fn ($u) => $u->anexi)->values();

        $ugovoriKpi = [];
        foreach ($ugovoriInvestitor as $u) {
            $detalji = $u->valutaKodDetalji();
            $kpi = $this->kpiZaUgovorInvestitor($u, $project, $obracunService);
            $kpi['valuta'] = $detalji['code'];
            $kpi['valuta_izvor'] = $detalji['izvor'];
            $kpi['dana_od_datuma_prometa'] = $u->dana_od_datuma_prometa;
            $ugovoriKpi[$u->id] = $kpi;
        }

        $kpi = $ugovor ? ($ugovoriKpi[$ugovor->id] ?? $this->kpiZaUgovorInvestitor($ugovor, $project, $obracunService)) : [
            'ugovoreno' => 0.0,
            'valuta' => 'RSD',
            'fakturisano' => 0.0,
            'fakturisano_other' => [],
            'ostalo' => 0.0,
            'avans_procenat' => 0.0,
            'avans_iznos' => 0.0,
        ];

        $ugovoreno = (float) $kpi['ugovoreno'];
        $ugovorenaValuta = (string) $kpi['valuta'];
        $ugovorValutaIzvor = $ugovor ? ($ugovor->valutaKodDetalji()['izvor'] ?? 'ugovor') : 'podrazumevano';
        $fakturisano = (float) $kpi['fakturisano'];
        $fakturisanoOther = $kpi['fakturisano_other'];
        $ostaloZaNaplatu = (float) $kpi['ostalo'];

        $query = SituacijaIzlazna::where('project_id', $project->id);

        // Fetch latest dinamika version items for this project to populate multi-select
        $latestVersion = DinamikaIzvodjenja::where('project_id', $project->id)
            ->orderBy('verzija_br', 'desc')
            ->value('verzija_br');

        $dinamikaItems = collect();
        if ($latestVersion) {
            $dinamikaItems = DinamikaIzvodjenja::with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
                ->where('project_id', $project->id)
                ->where('verzija_br', $latestVersion)
                ->orderBy('sifra')
                ->get([
                    'id',
                    'sifra',
                    'sifra_ugovaranja',
                    'opis_radova',
                    'grupa_radova_id',
                    'vrsta_radova_id',
                    'pozicija_radova_id',
                ]);
        }

        // Get kategorije samo iz ugovora
        $grupe = $ugovor ? $ugovor->grupeRadova()->get() : collect();
        
        // Izvuci unique vrste iz pivot table-a
        $vrste = [];
        $pozicije = [];
        if ($ugovor) {
            $pivot_data = DB::table('ugovor_investitor_grupa_radova')
                ->where('ugovor_investitor_id', $ugovor->id)
                ->distinct()
                ->pluck('vrsta_radova_id');
            
            if ($pivot_data->count() > 0) {
                $vrste = VrstaRadova::whereIn('id', $pivot_data)->get();
            }
            
            // Pozicije iz svih grupa u ugovoru
            $grupa_ids = $grupe->pluck('id')->toArray();
            if (count($grupa_ids) > 0) {
                // Pozicije su vezane za vrste radova, a vrste radova imaju grupu
                $vrsta_ids = VrstaRadova::whereIn('grupa_radova_id', $grupa_ids)->pluck('id')->toArray();
                if (count($vrsta_ids) > 0) {
                    $pozicije = PozicijaRadova::whereIn('vrsta_radova_id', $vrsta_ids)->get();
                }
            }
        }

        // Filter - samo po datumima od-do
        if ($request->filled('datum_od')) {
            $query->whereDate('datum', '>=', $request->datum_od);
        }

        if ($request->filled('datum_do')) {
            $query->whereDate('datum', '<=', $request->datum_do);
        }

        $situacije = $query->with([
            'investitor',
            'grupaRadova',
            'vrstaRadova',
            'pozicijaRadova',
            'rekapitulacijaStavke',
            'dinamikaIzvodjenja.grupaRadova',
            'dinamikaIzvodjenja.vrstaRadova',
            'dinamikaIzvodjenja.pozicijaRadova',
        ])
            ->orderBy('datum', 'desc')
            ->get();

        $dopunskaPonudaStavke = DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->where('dopunska_ponuda', true)
            ->with(['grupaRadova:id,sifra,naziv', 'vrstaRadova:id,sifra,naziv', 'pozicijaRadova:id,sifra,naziv'])
            ->orderByDesc('verzija_br')
            ->orderByDesc('id')
            ->get();

        $obracunSaldo = null;
        $dinarPrikaz = [];
        $avansExcelDefaults = \App\Support\SituacijaObracunHelper::avansExcelExportDefaults(
            null,
            $ugovor?->valutaKod() ?? 'RSD',
        );
        if ($ugovor) {
            $situacijeZaUgovor = SituacijaIzlazna::where('project_id', $project->id)
                ->where('ugovor_investitor_id', $ugovor->id)
                ->with('rekapitulacijaStavke')
                ->get();
            $obracunSaldo = app(IzlaznaSituacijaObracunService::class)->buildSaldo($ugovor, $situacijeZaUgovor);
            $avansSituacija = $situacijeZaUgovor->first(fn (SituacijaIzlazna $s) => (string) $s->tip === 'avans');
            $avansExcelDefaults = \App\Support\SituacijaObracunHelper::avansExcelExportDefaults(
                $avansSituacija,
                $ugovor->valutaKod(),
                $situacijeZaUgovor->filter(fn (SituacijaIzlazna $s) => (string) $s->tip === 'privremena')->last(),
            );
            $structura = app(StructuraSituacijaObracunService::class)->build($project, $ugovor, $situacijeZaUgovor);
            foreach ($structura['privremene'] ?? [] as $priv) {
                $id = (int) ($priv['situacija_id'] ?? 0);
                if ($id > 0) {
                    $dinarPrikaz[$id] = SituacijaDinarPrikaz::rows($priv, $structura);
                }
            }
        }

        $project->load('rekapitulacijaRedovi');
        $ugovorGrupeRadova = $ugovor
            ? $ugovor->grupeRadova()->orderBy('grupa_radovas.sifra')->get()
            : collect();

        $projectRekapitulacijaFormRows = ProjectRekapitulacijaStavkeSync::rowsForForm($project);

        return view('situacija.izlazna.index', compact(
            'project',
            'situacije',
            'grupe',
            'vrste',
            'pozicije',
            'investitor',
            'dinamikaItems',
            'dopunskaPonudaStavke',
            'ugovoriInvestitor',
            'anexiInvestitor',
            'ugovoreno',
            'ugovorenaValuta',
            'fakturisano',
            'fakturisanoOther',
            'ostaloZaNaplatu',
            'ugovor',
            'kpi',
            'obracunSaldo',
            'ugovoriKpi',
            'ugovorValutaIzvor',
            'avansExcelDefaults',
            'ugovorGrupeRadova',
            'projectRekapitulacijaFormRows',
            'dinarPrikaz',
        ));
    }

    public function saveRekapitulacijaRedovi(Project $project, Request $request)
    {
        if ($request->boolean('from_ugovor')) {
            return $this->prefillRekapitulacijaFromUgovor($project, $request);
        }

        $validated = $request->validate([
            'rows' => 'nullable|array',
            'rows.*.naziv' => 'nullable|string|max:500',
        ]);

        $rows = array_values(array_filter(
            $validated['rows'] ?? [],
            fn (array $row): bool => trim((string) ($row['naziv'] ?? '')) !== '',
        ));

        ProjectRekapitulacijaStavkeSync::mergeAppend($project, array_map(
            fn (array $row): array => ['naziv' => trim((string) $row['naziv'])],
            $rows,
        ));

        return back()->with('success', 'Novi redovi rekapitulacije su dodati na projekat.');
    }

    private function prefillRekapitulacijaFromUgovor(Project $project, Request $request)
    {
        $ugovor = $this->resolveUgovorInvestitor($project, $request);
        if (! $ugovor) {
            return back()->with('error', 'Nema ugovora investitora — nije moguće uvesti grupe radova.');
        }

        $grupe = $ugovor->grupeRadova()->orderBy('grupa_radovas.sifra')->get();
        if ($grupe->isEmpty()) {
            return back()->with('error', 'Ugovor nema unete grupe radova.');
        }

        $rows = [];
        foreach ($grupe->values() as $g) {
            $rows[] = [
                'naziv' => (string) ($g->naziv ?? $g->sifra ?? 'Grupa'),
            ];
        }

        ProjectRekapitulacijaStavkeSync::mergeAppend($project, array_map(
            fn (array $row): array => ['naziv' => $row['naziv']],
            $rows,
        ));

        return back()->with('success', 'Novi redovi rekapitulacije su uvezeni iz grupa radova na ugovoru.');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, UgovorInvestitor>  $ugovori
     */
    private function primaryUgovorInvestitor($ugovori): ?UgovorInvestitor
    {
        if ($ugovori->isEmpty()) {
            return null;
        }

        return $ugovori->first();
    }

    /**
     * @return array{ugovoreno: float, valuta: string, fakturisano: float, fakturisano_other: array<string, float>, ostalo: float, avans_procenat: float, avans_iznos: float}
     */
    private function kpiZaUgovorInvestitor(UgovorInvestitor $ugovor, Project $project, IzlaznaSituacijaObracunService $obracun): array
    {
        $valuta = $ugovor->valutaKod();
        $ugovoreno = $obracun->ugovorenaVrednost($ugovor);
        $avansProcenat = $obracun->avansProcenat($ugovor);
        $fakturisano = 0.0;
        $fakturisanoOther = [];

        $rows = SituacijaIzlazna::query()
            ->where('project_id', $project->id)
            ->where(function ($q) use ($ugovor) {
                $q->where('ugovor_investitor_id', $ugovor->id)
                    ->orWhereNull('ugovor_investitor_id');
            })
            ->get(['vrednost', 'valuta', 'ugovor_investitor_id']);

        foreach ($rows as $r) {
            if ($r->ugovor_investitor_id !== null && (int) $r->ugovor_investitor_id !== (int) $ugovor->id) {
                continue;
            }

            $val = (float) ($r->vrednost ?? 0);
            $cur = UgovorInvestitor::normalizeValutaKod($r->valuta) ?? $valuta;
            if ($cur === $valuta) {
                $fakturisano += $val;
            } else {
                $fakturisanoOther[$cur] = ($fakturisanoOther[$cur] ?? 0) + $val;
            }
        }

        return [
            'ugovoreno' => round($ugovoreno, 2),
            'valuta' => $valuta,
            'fakturisano' => round($fakturisano, 2),
            'fakturisano_other' => $fakturisanoOther,
            'ostalo' => round(max(0.0, $ugovoreno - $fakturisano), 2),
            'avans_procenat' => round($avansProcenat, 2),
            'avans_iznos' => round($ugovoreno * $avansProcenat / 100, 2),
        ];
    }

    public function obracunPreview(Project $project, Request $request, IzlaznaSituacijaObracunService $obracun)
    {
        $ugovor = $this->resolveUgovorInvestitor($project, $request);
        if (! $ugovor) {
            return response()->json(['ok' => false, 'errors' => ['Nema ugovora investitora za obračun.']], 422);
        }

        $validated = $request->validate([
            'tip' => 'required|string|in:avans,privremena,konacna',
            'procenat_izvedenih_radova' => 'nullable|numeric|min:0|max:100',
            'vrednost' => 'nullable',
            'vrednost_izvor' => 'nullable|string|in:rekapitulacija,rucno',
            'rekapitulacija_stavke' => 'nullable|array',
            'rekapitulacija_stavke.*.naziv' => 'nullable|string|max:500',
            'rekapitulacija_stavke.*.iznos' => 'nullable',
            'exclude_id' => 'nullable|integer|min:1',
            'ugovor_investitor_id' => 'nullable|integer|min:1',
        ]);

        $postojece = SituacijaIzlazna::where('project_id', $project->id)
            ->where('ugovor_investitor_id', $ugovor->id)
            ->with('rekapitulacijaStavke')
            ->get();

        $parsedRekap = SituacijaRekapitulacijaStavkeSync::parseRequest($request);
        $excludeId = isset($validated['exclude_id']) ? (int) $validated['exclude_id'] : null;
        $prethodna = SituacijaRekapitulacijaStavkeSync::prethodnaKumulativ($postojece, $excludeId);
        $brutoRucno = SituacijaRekapitulacijaStavkeSync::brutoFromSaveInput(
            (string) $validated['tip'],
            $parsedRekap,
            \App\Support\SituacijaObracunHelper::parseVrednostInput($validated['vrednost'] ?? null),
            $prethodna,
        );

        $result = $obracun->preview(
            $ugovor,
            $postojece,
            (string) $validated['tip'],
            isset($validated['procenat_izvedenih_radova']) ? (float) $validated['procenat_izvedenih_radova'] : null,
            $excludeId,
            $brutoRucno,
        );

        if (($result['ok'] ?? false) && isset($result['obracun']) && is_array($result['obracun'])) {
            $split = SituacijaRekapitulacijaStavkeSync::periodAndKumulativ(
                (float) ($parsedRekap['sum'] ?? 0),
                $prethodna,
            );
            $result['obracun']['kumulativ'] = $split['kumulativ'];
            $result['obracun']['prethodna'] = $split['prethodna'];
        }

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    public function exportObracunExcel(
        Project $project,
        Request $request,
        SituacijaObracunDriveService $driveService,
    ) {
        $ugovor = $this->resolveUgovorInvestitor($project, $request);
        if (! $ugovor) {
            return back()->with('error', 'Nema ugovora investitora za obračun.');
        }

        $ugovor->load('grupeRadova', 'poslovniPartner', 'anexi');
        $situacije = $driveService->situacijeZaUgovor($project, $ugovor);
        $options = $this->resolveObracunExportOptions($request, $ugovor, $situacije);

        if ($request->boolean('sync_drive')) {
            $result = $driveService->syncToDrive($project, $ugovor, $situacije, $options);
            if (! ($result['ok'] ?? false)) {
                return back()->with('error', 'Excel obračun nije sačuvan na Drive: ' . ($result['error'] ?? 'nepoznata greška'));
            }

            return back()->with('success', 'Excel obračun ažuriran na Drive-u: ' . ($result['path'] ?? ''));
        }

        return $driveService->download($project, $ugovor, $situacije, $options);
    }

    public function downloadSituacijaObracunExcel(
        Project $project,
        SituacijaIzlazna $situacija,
        Request $request,
        SituacijaObracunDriveService $driveService,
    ) {
        $this->ensureSituacijaBelongsToProject($project, $situacija);

        $ugovor = $situacija->ugovor_investitor_id
            ? UgovorInvestitor::where('id', $situacija->ugovor_investitor_id)->where('project_id', $project->id)->first()
            : $this->resolveUgovorInvestitor($project, $request);

        if (! $ugovor) {
            return back()->with('error', 'Nema ugovora investitora za obračun.');
        }

        $ugovor->load('grupeRadova', 'poslovniPartner', 'anexi');
        $situacije = $driveService->situacijeZaUgovor($project, $ugovor);
        $options = $this->resolveObracunExportOptions($request, $ugovor, $situacije, $situacija);

        return $driveService->downloadSituacija($project, $ugovor, $situacija, $situacije, $options);
    }

    /**
     * @return array{kurs_eur_rsd: float, avans_uplacen_rsd: ?float, avans_kurs: ?float}
     */
    private function validatedObracunExportOptions(Request $request): array
    {
        $validated = $request->validate([
            'kurs_eur_rsd' => 'nullable|numeric|min:0.0001',
            'avans_uplacen_rsd' => 'nullable|numeric|min:0',
            'avans_kurs' => 'nullable|numeric|min:0.0001',
        ]);

        return [
            'kurs_eur_rsd' => isset($validated['kurs_eur_rsd']) ? (float) $validated['kurs_eur_rsd'] : null,
            'avans_uplacen_rsd' => isset($validated['avans_uplacen_rsd']) ? (float) $validated['avans_uplacen_rsd'] : null,
            'avans_kurs' => isset($validated['avans_kurs']) ? (float) $validated['avans_kurs'] : null,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, SituacijaIzlazna>  $situacije
     * @return array{kurs_eur_rsd: float, avans_uplacen_rsd: ?float, avans_kurs: ?float}
     */
    private function resolveObracunExportOptions(
        Request $request,
        UgovorInvestitor $ugovor,
        $situacije,
        ?SituacijaIzlazna $target = null,
    ): array {
        $options = $this->validatedObracunExportOptions($request);
        $defaults = \App\Support\SituacijaObracunHelper::avansExcelExportDefaults(
            $situacije->first(fn (SituacijaIzlazna $s) => (string) $s->tip === 'avans'),
            $ugovor->valutaKod(),
            $target && (string) $target->tip === 'privremena'
                ? $target
                : $situacije->filter(fn (SituacijaIzlazna $s) => (string) $s->tip === 'privremena')->last(),
        );

        if (($options['kurs_eur_rsd'] ?? null) === null) {
            $stored = $target && is_array($target->obracun_json)
                ? (float) ($target->obracun_json['kurs_eur_rsd'] ?? 0)
                : 0.0;
            $options['kurs_eur_rsd'] = $stored > 0 ? $stored : (float) $defaults['kurs_eur_rsd'];
        }
        if (($options['avans_kurs'] ?? null) === null && $defaults['avans_kurs']) {
            $options['avans_kurs'] = (float) $defaults['avans_kurs'];
        }
        if (($options['avans_uplacen_rsd'] ?? null) === null && $defaults['avans_uplacen_rsd'] !== null) {
            $options['avans_uplacen_rsd'] = (float) $defaults['avans_uplacen_rsd'];
        }

        return $options;
    }

    public function store(
        Project $project,
        Request $request,
        IzlaznaSituacijaObracunService $obracun,
        SituacijaObracunDriveService $driveService,
    ) {
        $ugovor = $this->resolveUgovorInvestitor($project, $request);
        $investitorId = $ugovor ? $ugovor->poslovni_partner_id : null;

        $validated = $request->validate($this->situacijaValidationRules(), $this->situacijaValidationMessages());

        $data = $this->prepareSituacijaPayload($project, $validated, $request);
        $data['project_id'] = $project->id;
        $data['investitor_id'] = $investitorId;

        $parsedRekap = SituacijaRekapitulacijaStavkeSync::parseRequest($request);
        ProjectRekapitulacijaStavkeSync::mergeAppend(
            $project,
            ProjectRekapitulacijaStavkeSync::newNaziviFromFormInput((array) $request->input('rekapitulacija_stavke', [])),
        );
        $tip = (string) ($data['tip'] ?? '');
        if ($ugovor && in_array($tip, ['avans', 'privremena', 'konacna'], true)) {
            $applied = $this->applyObracunPriCuvanju($data, $parsedRekap, $ugovor, $obracun, $request, null);
            if (! ($applied['ok'] ?? false)) {
                return back()
                    ->withInput()
                    ->withErrors(['obracun' => implode(' ', $applied['errors'] ?? ['Obračun nije validan.'])]);
            }
            $data = $applied['data'];
        }

        if ($request->hasFile('file')) {
            $data['file_path'] = $request->file('file')
                ->store('situacije', 'public');
        }

        $situacija = SituacijaIzlazna::create($data);

        if (SituacijaRekapitulacijaStavkeSync::supportsRekapitulacija($situacija->tip)) {
            ProjectRekapitulacijaStavkeSync::persistSituacijaIznosi($situacija, $parsedRekap['rows']);
            $this->syncSituacijaObracunExcel($project, $situacija->fresh(), $driveService, $request);
        }

        return back()->with('success', 'Izlazna situacija uspešno dodata.');
    }

    public function update(
        Project $project,
        SituacijaIzlazna $situacija,
        Request $request,
        IzlaznaSituacijaObracunService $obracun,
        SituacijaObracunDriveService $driveService,
    ) {
        $this->ensureSituacijaBelongsToProject($project, $situacija);

        $validated = $request->validate($this->situacijaValidationRules(), $this->situacijaValidationMessages());
        $data = $this->prepareSituacijaPayload($project, $validated, $request);

        $parsedRekap = SituacijaRekapitulacijaStavkeSync::parseRequest($request);
        ProjectRekapitulacijaStavkeSync::mergeAppend(
            $project,
            ProjectRekapitulacijaStavkeSync::newNaziviFromFormInput((array) $request->input('rekapitulacija_stavke', [])),
        );

        $ugovor = $situacija->ugovor_investitor_id
            ? UgovorInvestitor::where('id', $situacija->ugovor_investitor_id)->where('project_id', $project->id)->first()
            : $project->ugovorInvestitora()->first();

        $tip = (string) ($data['tip'] ?? $situacija->tip ?? '');
        if ($ugovor && in_array($tip, ['avans', 'privremena', 'konacna'], true)) {
            $applied = $this->applyObracunPriCuvanju(
                $data,
                $parsedRekap,
                $ugovor,
                $obracun,
                $request,
                (int) $situacija->id,
            );
            if (! ($applied['ok'] ?? false)) {
                return back()
                    ->withInput()
                    ->withErrors(['obracun' => implode(' ', $applied['errors'] ?? ['Obračun nije validan.'])]);
            }
            $data = $applied['data'];
        }

        if ($request->hasFile('file')) {
            if ($situacija->file_path) {
                Storage::disk('public')->delete($situacija->file_path);
            }
            $data['file_path'] = $request->file('file')->store('situacije', 'public');
        }

        $situacija->update($data);

        if (SituacijaRekapitulacijaStavkeSync::supportsRekapitulacija($situacija->tip)) {
            ProjectRekapitulacijaStavkeSync::persistSituacijaIznosi($situacija, $parsedRekap['rows']);
            $this->syncSituacijaObracunExcel($project, $situacija->fresh(), $driveService, $request);
        }

        return back()->with('success', 'Izlazna situacija je ažurirana.');
    }

    public function destroy(
        Project $project,
        SituacijaIzlazna $situacija,
        SituacijaObracunDriveService $driveService,
    ) {
        $this->ensureSituacijaBelongsToProject($project, $situacija);

        if ($situacija->file_path) {
            Storage::disk('public')->delete($situacija->file_path);
        }

        $driveService->deleteSituacijaFromDrive($project, $situacija);
        $situacija->rekapitulacijaStavke()->delete();
        $situacija->delete();

        return back()->with('success', 'Izlazna situacija je obrisana.');
    }

    private function syncSituacijaObracunExcel(
        Project $project,
        SituacijaIzlazna $situacija,
        SituacijaObracunDriveService $driveService,
        Request $request,
    ): void {
        if (! $project->google_refresh_token) {
            return;
        }

        if (! in_array((string) $situacija->tip, ['privremena', 'konacna'], true)) {
            return;
        }

        $ugovor = $situacija->ugovor_investitor_id
            ? UgovorInvestitor::where('id', $situacija->ugovor_investitor_id)->where('project_id', $project->id)->first()
            : null;

        if (! $ugovor) {
            return;
        }

        $ugovor->load('grupeRadova', 'poslovniPartner', 'anexi');
        $situacije = $driveService->situacijeZaUgovor($project, $ugovor);
        $options = $this->resolveObracunExportOptions($request, $ugovor, $situacije, $situacija);

        $driveService->syncSituacijaToDrive($project, $ugovor, $situacija, $situacije, $options);
    }

    /**
     * @param  array<string, mixed>  $obr
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function mergeKursUObraun(array $obr, Request $request, UgovorInvestitor $ugovor, string $tip, array $data): array
    {
        $valuta = strtoupper((string) ($data['valuta'] ?? $ugovor->valutaKod()));
        if (! in_array($valuta, ['EUR', 'USD'], true)) {
            return $obr;
        }

        $kurs = \App\Support\SituacijaObracunHelper::parseKursInput($request->input('kurs_eur_rsd'));
        if ($kurs === null) {
            return $obr;
        }

        if ($tip === 'avans') {
            return \App\Support\SituacijaObracunHelper::withKursKonverzija($obr, $kurs, $valuta);
        }

        if (! in_array($tip, ['privremena', 'konacna'], true)) {
            return $obr;
        }

        $obr['kurs_eur_rsd'] = $kurs;
        $obr['za_naplatu_rsd'] = round((float) ($obr['za_naplatu'] ?? 0) * $kurs, 2);
        $obr['depozit_rsd'] = round((float) ($obr['depozit_iznos'] ?? $obr['retencija'] ?? 0) * $kurs, 2);

        $avans = SituacijaIzlazna::query()
            ->where('project_id', $ugovor->project_id)
            ->where('ugovor_investitor_id', $ugovor->id)
            ->where('tip', 'avans')
            ->first();
        $avansObr = $avans && is_array($avans->obracun_json) ? $avans->obracun_json : [];
        $avansKurs = (float) ($avansObr['kurs_eur_rsd'] ?? 0);
        if ($avansKurs > 0) {
            $obr['avans_kurs'] = $avansKurs;
            $obr['odbitak_avans_rsd'] = round((float) ($obr['odbitak_avans_iznos'] ?? 0) * $avansKurs, 2);
        }

        return $obr;
    }

    /**
     * Pri čuvanju: zbir rekapitulacije = bruto, formule računaju za naplatu.
     *
     * @param  array<string, mixed>  $data
     * @param  array{rows: list<array{naziv: string, iznos: float}>, sum: float, izvor: string}  $parsedRekap
     * @return array{ok: bool, data?: array<string, mixed>, errors?: list<string>}
     */
    private function applyObracunPriCuvanju(
        array $data,
        array $parsedRekap,
        UgovorInvestitor $ugovor,
        IzlaznaSituacijaObracunService $obracun,
        Request $request,
        ?int $excludeId,
    ): array {
        $tip = (string) ($data['tip'] ?? '');
        $postojece = SituacijaIzlazna::where('project_id', $ugovor->project_id)
            ->where('ugovor_investitor_id', $ugovor->id)
            ->with('rekapitulacijaStavke')
            ->get();

        $procenat = isset($data['procenat_izvedenih_radova']) ? (float) $data['procenat_izvedenih_radova'] : null;
        if ($procenat !== null && $procenat <= 0) {
            $procenat = null;
        }

        $vrednostPolje = \App\Support\SituacijaObracunHelper::parseVrednostInput($data['vrednost'] ?? null);
        $prethodna = SituacijaRekapitulacijaStavkeSync::prethodnaKumulativ($postojece, $excludeId);
        $brutoRucno = SituacijaRekapitulacijaStavkeSync::brutoFromSaveInput($tip, $parsedRekap, $vrednostPolje, $prethodna);

        if (SituacijaRekapitulacijaStavkeSync::supportsRekapitulacija($tip)) {
            $data['vrednost_izvor'] = ((float) ($parsedRekap['sum'] ?? 0)) > 0 ? 'rekapitulacija' : ($data['vrednost_izvor'] ?? null);
            unset($data['vrednost']);
        }

        if ($tip === 'privremena' && ($brutoRucno === null || $brutoRucno <= 0) && ($procenat === null || $procenat <= 0)) {
            return [
                'ok' => false,
                'errors' => ['Unesite iznose u rekapitulaciju. Pri čuvanju se računaju bruto i iznos za naplatu.'],
            ];
        }

        $result = $obracun->preview(
            $ugovor,
            $postojece,
            $tip,
            $procenat,
            $excludeId,
            $brutoRucno,
        );

        if (! ($result['ok'] ?? false)) {
            return [
                'ok' => false,
                'errors' => $result['errors'] ?? ['Obračun nije validan.'],
            ];
        }

        $obr = $this->mergeKursUObraun($result['obracun'] ?? [], $request, $ugovor, $tip, $data);
        if (SituacijaRekapitulacijaStavkeSync::supportsRekapitulacija($tip)) {
            $split = SituacijaRekapitulacijaStavkeSync::periodAndKumulativ(
                (float) ($parsedRekap['sum'] ?? 0),
                $prethodna,
            );
            $obr['kumulativ'] = $split['kumulativ'];
            $obr['prethodna'] = $split['prethodna'];
            $fmt = fn (float $n) => \App\Support\SituacijaObracunHelper::formatIznos($n);
            $obr['opis'] = sprintf(
                'Ukupno izvedeni (rekapitulacija) %s − prethodna %s = bruto ove situacije %s. ',
                $fmt($split['kumulativ']),
                $fmt($split['prethodna']),
                $fmt((float) ($obr['bruto'] ?? $split['period'])),
            ) . (string) ($obr['opis'] ?? '');
        }
        $data['vrednost'] = \App\Support\SituacijaObracunHelper::vrednostSituacije($obr, $brutoRucno);
        if (isset($obr['kumulativni_procenat'])) {
            $data['procenat_izvedenih_radova'] = $obr['kumulativni_procenat'];
        }
        $data['obracun_json'] = $obr;

        if (empty($data['ugovor_investitor_id'])) {
            $data['ugovor_investitor_id'] = $ugovor->id;
        }

        return ['ok' => true, 'data' => $data];
    }

    /**
     * @return array<string, string>
     */
    private function situacijaValidationRules(): array
    {
        return [
            'tip' => 'nullable|string|max:50',
            'tip_racuna' => 'nullable|string|in:ugovor,anex,dopunska_ponuda',
            'naziv' => 'required|string|max:255',
            'bar' => 'nullable|string|max:255',
            'datum' => 'nullable|date',
            'datum_izdavanja' => 'nullable|date',
            'datum_prometa' => 'nullable|date',
            'datum_naplate' => 'nullable|date',
            'valuta' => 'nullable|string|max:10',
            'procenat_izvedenih_radova' => 'nullable|numeric',
            'opis' => 'nullable|string',
            'vrednost' => 'nullable',
            'vrednost_izvor' => 'nullable|string|in:rekapitulacija,rucno',
            'rekapitulacija_stavke' => 'nullable|array',
            'rekapitulacija_stavke.*.naziv' => 'nullable|string|max:500',
            'rekapitulacija_stavke.*.iznos' => 'nullable',
            'kurs_eur_rsd' => 'nullable|numeric|min:0.0001',
            'ugovor_investitor_id' => 'nullable|integer',
            'anex_ugovor_investitor_id' => 'nullable|integer',
            'dinamika_izvodjenja_id' => 'nullable|integer',
            'grupa_radova_id' => 'nullable|integer',
            'vrsta_radova_id' => 'nullable|integer',
            'pozicija_radova_id' => 'nullable|integer',
            'file' => 'nullable|file|max:102400',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function situacijaValidationMessages(): array
    {
        return [
            'file.max' => 'Prilog ne sme biti veći od 100 MB.',
            'file.file' => 'Prilog mora biti validna datoteka.',
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function prepareSituacijaPayload(Project $project, array $validated, Request $request): array
    {
        $data = $validated;
        unset($data['file'], $data['rekapitulacija_stavke']);

        if (array_key_exists('broj_projekta', $data)) {
            unset($data['broj_projekta']);
        }
        if (array_key_exists('dinamika_items', $data)) {
            unset($data['dinamika_items']);
        }

        $tipRacuna = $data['tip_racuna'] ?? null;

        if ($tipRacuna === 'ugovor') {
            $data['anex_ugovor_investitor_id'] = null;
            $data['dinamika_izvodjenja_id'] = null;
            if (!empty($data['ugovor_investitor_id'])) {
                $ok = UgovorInvestitor::where('id', (int) $data['ugovor_investitor_id'])
                    ->where('project_id', $project->id)
                    ->exists();
                if (!$ok) {
                    $data['ugovor_investitor_id'] = null;
                }
            } else {
                $data['ugovor_investitor_id'] = null;
            }
        } elseif ($tipRacuna === 'anex') {
            $data['dinamika_izvodjenja_id'] = null;
            if (!empty($data['anex_ugovor_investitor_id'])) {
                $anex = AnexUgovorInvestitor::where('id', (int) $data['anex_ugovor_investitor_id'])
                    ->where('project_id', $project->id)
                    ->first();
                if ($anex) {
                    $data['ugovor_investitor_id'] = $anex->ugovor_investitor_id;
                } else {
                    $data['anex_ugovor_investitor_id'] = null;
                }
            } else {
                $data['anex_ugovor_investitor_id'] = null;
            }
        } elseif ($tipRacuna === 'dopunska_ponuda') {
            $data['ugovor_investitor_id'] = null;
            $data['anex_ugovor_investitor_id'] = null;
            if (!empty($data['dinamika_izvodjenja_id'])) {
                $ok = DinamikaIzvodjenja::where('id', (int) $data['dinamika_izvodjenja_id'])
                    ->where('project_id', $project->id)
                    ->where('dopunska_ponuda', true)
                    ->exists();
                if (!$ok) {
                    $data['dinamika_izvodjenja_id'] = null;
                }
            } else {
                $data['dinamika_izvodjenja_id'] = null;
            }
        } else {
            if (!empty($data['ugovor_investitor_id'])) {
                $ok = UgovorInvestitor::where('id', (int) $data['ugovor_investitor_id'])
                    ->where('project_id', $project->id)
                    ->exists();
                if (!$ok) {
                    $data['ugovor_investitor_id'] = null;
                }
            } else {
                $data['ugovor_investitor_id'] = null;
            }

            if (!empty($data['anex_ugovor_investitor_id'])) {
                $ok = AnexUgovorInvestitor::where('id', (int) $data['anex_ugovor_investitor_id'])
                    ->where('project_id', $project->id)
                    ->exists();
                if (!$ok) {
                    $data['anex_ugovor_investitor_id'] = null;
                }
            } else {
                $data['anex_ugovor_investitor_id'] = null;
            }

            if (!empty($data['dinamika_izvodjenja_id'])) {
                $ok = DinamikaIzvodjenja::where('id', (int) $data['dinamika_izvodjenja_id'])
                    ->where('project_id', $project->id)
                    ->exists();
                if (!$ok) {
                    $data['dinamika_izvodjenja_id'] = null;
                }
            } else {
                $data['dinamika_izvodjenja_id'] = null;
            }
        }

        $data['valuta'] = $this->resolveValutaIzUgovora($project, $data);
        $data = $this->applyDatumPrometaIzUgovora($project, $data);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyDatumPrometaIzUgovora(Project $project, array $data): array
    {
        if (! empty($data['datum_prometa'])) {
            return $data;
        }

        $ugovor = null;
        if (! empty($data['ugovor_investitor_id'])) {
            $ugovor = UgovorInvestitor::query()
                ->whereKey((int) $data['ugovor_investitor_id'])
                ->where('project_id', $project->id)
                ->first();
        }
        if (! $ugovor) {
            $ugovor = $project->ugovorInvestitora()
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->first();
        }

        if (! $ugovor) {
            return $data;
        }

        $prometa = $ugovor->podrazumevaniDatumPrometa(
            $data['datum_izdavanja'] ?? null,
            $data['datum'] ?? null,
        );
        if ($prometa) {
            $data['datum_prometa'] = $prometa;
        }

        return $data;
    }

    private function resolveValutaIzUgovora(Project $project, array $data): string
    {
        if (! empty($data['ugovor_investitor_id'])) {
            $ugovor = UgovorInvestitor::query()
                ->whereKey((int) $data['ugovor_investitor_id'])
                ->where('project_id', $project->id)
                ->first();
            if ($ugovor) {
                return $ugovor->valutaKod();
            }
        }

        $primary = $project->ugovorInvestitora()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
        if ($primary) {
            return $primary->valutaKod();
        }

        $valuta = strtoupper(trim((string) ($data['valuta'] ?? '')));

        return in_array($valuta, ['RSD', 'EUR', 'USD'], true) ? $valuta : 'RSD';
    }

    private function ensureSituacijaBelongsToProject(Project $project, SituacijaIzlazna $situacija): void
    {
        if ((int) $situacija->project_id !== (int) $project->id) {
            abort(404);
        }
    }

    /**
     * Generate invoice JSON from situacija obračun or modal line items.
     */
    public function generateInvoice(
        Project $project,
        Request $request,
        IzlaznaSituacijaObracunService $obracun,
        SituacijaFakturaDocxExporter $exporter,
    ) {
        if ($request->filled('situacija_id')) {
            return $this->generateInvoiceFromSituacija($project, $request, $obracun, $exporter);
        }

        $validated = $request->validate([
            'invoice_type' => 'required|string|in:avans,privremena,konacna,racun',
            'datum_izdavanja' => 'nullable|date',
            'datum_prometa' => 'nullable|date',
            'datum_naplate' => 'nullable|date',
            'naziv_situacije' => 'required|string',
            'bar' => 'nullable|string',
            'project_name' => 'nullable|string',
            'mesto' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.opis' => 'nullable|string',
            'items.*.bezpdv' => 'nullable|numeric',
            'items.*.pdv' => 'nullable|numeric',
            'total_bezpdv' => 'nullable|numeric',
            'total_pdv' => 'nullable|numeric',
            'total_sa_pdv' => 'nullable|numeric',
        ]);

        $items = $this->normalizeInvoiceItems($validated['items']);
        if ($items === []) {
            return back()->with('error', 'Faktura mora imati bar jednu stavku sa iznosom.');
        }

        $totals = $this->invoiceTotalsFromItems($items, $validated);

        $ugovor = $project->ugovorInvestitora()->orderByDesc('created_at')->orderByDesc('id')->first();
        $dateFields = $this->invoiceDateFieldsFromUgovor(
            $ugovor,
            $validated['datum_izdavanja'] ?? null,
            null,
            $validated['datum_prometa'] ?? null,
            $validated['datum_naplate'] ?? null,
        );

        $invoice = [
            'project_id' => $project->id,
            'direction' => 'izlazna',
            'invoice_type' => $validated['invoice_type'],
            'datum_izdavanja' => $validated['datum_izdavanja'] ?? null,
            'datum_naplate' => $dateFields['datum_naplate'],
            'datum_prometa' => $dateFields['datum_prometa'],
            'datum_valuta_placanja' => $dateFields['datum_valuta_placanja'],
            'naziv_situacije' => $validated['naziv_situacije'],
            'bar' => $validated['bar'] ?? null,
            'project_name' => $validated['project_name'] ?? $project->name,
            'mesto' => $validated['mesto'] ?? 'Beograd',
            'items' => $items,
            'totals' => $totals,
            'created_at' => now()->toDateTimeString(),
        ];

        return $this->downloadInvoiceDocx($project, $invoice, 'invoice', $exporter);
    }

    private function generateInvoiceFromSituacija(
        Project $project,
        Request $request,
        IzlaznaSituacijaObracunService $obracun,
        SituacijaFakturaDocxExporter $exporter,
    ) {
        $validated = $request->validate([
            'situacija_id' => 'required|integer|min:1',
            'mesto' => 'nullable|string|max:120',
        ]);

        $situacija = SituacijaIzlazna::where('project_id', $project->id)
            ->where('id', (int) $validated['situacija_id'])
            ->with('rekapitulacijaStavke')
            ->first();

        if (! $situacija) {
            return back()->with('error', 'Izlazna situacija nije pronađena.');
        }

        $obr = is_array($situacija->obracun_json) ? $situacija->obracun_json : [];

        if ($obr === [] && in_array((string) ($situacija->tip ?? ''), ['avans', 'privremena', 'konacna'], true)) {
            $ugovor = $situacija->ugovor_investitor_id
                ? UgovorInvestitor::where('id', $situacija->ugovor_investitor_id)->where('project_id', $project->id)->with('anexi')->first()
                : $project->ugovorInvestitora()->with('anexi')->first();

            if ($ugovor) {
                $postojece = SituacijaIzlazna::where('project_id', $project->id)
                    ->where('ugovor_investitor_id', $ugovor->id)
                    ->get();

                $brutoRucno = SituacijaRekapitulacijaStavkeSync::brutoZaObracun($situacija);

                $result = $obracun->preview(
                    $ugovor,
                    $postojece,
                    (string) $situacija->tip,
                    $situacija->procenat_izvedenih_radova !== null ? (float) $situacija->procenat_izvedenih_radova : null,
                    (int) $situacija->id,
                    $brutoRucno,
                );
                if ($result['ok'] ?? false) {
                    $obr = $result['obracun'] ?? [];
                    $situacija->vrednost = \App\Support\SituacijaObracunHelper::vrednostSituacije($obr, $brutoRucno);
                    if (isset($obr['kumulativni_procenat'])) {
                        $situacija->procenat_izvedenih_radova = $obr['kumulativni_procenat'];
                    }
                    $situacija->obracun_json = $obr;
                    $situacija->save();

                    app(SituacijaObracunDriveService::class)->syncSituacijaToDrive(
                        $project,
                        $ugovor,
                        $situacija->fresh(),
                        app(SituacijaObracunDriveService::class)->situacijeZaUgovor($project, $ugovor),
                        ['kurs_eur_rsd' => (float) config('situacija-obracun.default_kurs_eur_rsd', 117.0)],
                    );
                }
            }
        }

        if ($obr === []) {
            return back()->with('error', 'Nema obračuna za ovu situaciju. Unesite iznose na stavkama rekapitulacije ili vrednost/bruto, pa generišite dokument ponovo.');
        }

        $ugovorZaDinar = $situacija->ugovor_investitor_id
            ? UgovorInvestitor::where('id', $situacija->ugovor_investitor_id)->where('project_id', $project->id)->with(['anexi', 'grupeRadova', 'poslovniPartner'])->first()
            : null;
        if ($ugovorZaDinar && (string) ($situacija->tip ?? '') === 'privremena') {
            $sve = SituacijaIzlazna::where('project_id', $project->id)
                ->where('ugovor_investitor_id', $ugovorZaDinar->id)
                ->with('rekapitulacijaStavke')
                ->get();
            $structura = app(StructuraSituacijaObracunService::class)->build($project, $ugovorZaDinar, $sve);
            $priv = collect($structura['privremene'] ?? [])
                ->first(fn (array $row) => (int) ($row['situacija_id'] ?? 0) === (int) $situacija->id);
            if ($priv) {
                $obr['dinar_stavke'] = SituacijaDinarPrikaz::rows($priv, $structura);
            }
        }

        $items = $this->itemsFromObracun($obr, (string) ($situacija->tip ?? ''));
        $zaNaplatu = \App\Support\SituacijaObracunHelper::zaPlacanje($obr, $situacija->vrednost !== null ? (float) $situacija->vrednost : null);
        $invoiceValuta = $this->resolveValutaIzUgovora($project, [
            'ugovor_investitor_id' => $situacija->ugovor_investitor_id,
            'valuta' => $situacija->valuta,
        ]);
        if (! empty($obr['dinar_stavke']) && is_array($obr['dinar_stavke'])) {
            $lastDinar = end($obr['dinar_stavke']);
            $zaNaplatu = (float) ($lastDinar['bezpdv'] ?? $zaNaplatu);
            $invoiceValuta = 'RSD';
        }
        $totals = [
            'bezpdv' => $zaNaplatu,
            'pdv' => 0.0,
            'sa_pdv' => $zaNaplatu,
        ];

        $ugovor = $situacija->ugovor_investitor_id
            ? UgovorInvestitor::where('id', $situacija->ugovor_investitor_id)->where('project_id', $project->id)->first()
            : $project->ugovorInvestitora()->orderByDesc('created_at')->orderByDesc('id')->first();

        $datumIzd = $situacija->datum_izdavanja?->format('Y-m-d') ?? $situacija->datum?->format('Y-m-d');
        $dateFields = $this->invoiceDateFieldsFromUgovor(
            $ugovor,
            $datumIzd,
            $situacija->datum?->format('Y-m-d'),
            $situacija->datum_prometa?->format('Y-m-d'),
            $situacija->datum_naplate?->format('Y-m-d'),
        );

        $invoice = [
            'project_id' => $project->id,
            'situacija_id' => $situacija->id,
            'direction' => 'izlazna',
            'invoice_type' => $situacija->tip,
            'datum_izdavanja' => $datumIzd,
            'datum_naplate' => $dateFields['datum_naplate'],
            'datum_prometa' => $dateFields['datum_prometa'],
            'datum_valuta_placanja' => $dateFields['datum_valuta_placanja'],
            'naziv_situacije' => $situacija->naziv,
            'bar' => $situacija->bar,
            'project_name' => $project->name,
            'valuta' => $invoiceValuta,
            'mesto' => $validated['mesto'] ?? 'Beograd',
            'obracun' => $obr,
            'items' => $items,
            'totals' => $totals,
            'created_at' => now()->toDateTimeString(),
        ];

        $slug = preg_replace('/[^a-z0-9_-]+/i', '_', (string) ($situacija->bar ?: $situacija->id));

        return $this->downloadInvoiceDocx($project, $invoice, 'izlazna_' . $slug, $exporter);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<int, array<string, mixed>>
     */
    private function normalizeInvoiceItems(array $rawItems): array
    {
        $items = [];
        $i = 1;
        foreach ($rawItems as $row) {
            if (! is_array($row)) {
                continue;
            }
            $bezpdv = (float) ($row['bezpdv'] ?? 0);
            $pdvPct = (float) ($row['pdv'] ?? 0);
            $opis = trim((string) ($row['opis'] ?? ''));
            if ($opis === '' && abs($bezpdv) < 0.0001) {
                continue;
            }
            $pdvAmount = round($bezpdv * $pdvPct / 100, 2);
            $items[] = [
                'rb' => $i,
                'opis' => $opis !== '' ? $opis : ('Stavka ' . $i),
                'bezpdv' => round($bezpdv, 2),
                'pdv_procenat' => round($pdvPct, 2),
                'pdv_iznos' => $pdvAmount,
                'sa_pdv' => round($bezpdv + $pdvAmount, 2),
            ];
            $i++;
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $obr
     * @return array<int, array<string, mixed>>
     */
    private function itemsFromObracun(array $obr, string $tip): array
    {
        return $this->normalizeInvoiceItems(
            \App\Support\SituacijaObracunHelper::invoiceLineItems($obr, $tip, false)
        );
    }

    /**
     * @return array{datum_prometa: ?string, datum_valuta_placanja: ?string, datum_naplate: ?string}
     */
    private function invoiceDateFieldsFromUgovor(
        ?UgovorInvestitor $ugovor,
        ?string $datumIzdavanja,
        ?string $datumSituacije,
        ?string $datumPrometaInput,
        ?string $datumNaplate,
    ): array {
        $datumPrometa = $datumPrometaInput
            ?: $ugovor?->podrazumevaniDatumPrometa($datumIzdavanja, $datumSituacije);

        return [
            'datum_prometa' => $datumPrometa,
            'datum_valuta_placanja' => $ugovor?->datumValuteOdPrometa($datumPrometa),
            'datum_naplate' => $datumNaplate,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $fallback
     * @return array{bezpdv: float, pdv: float, sa_pdv: float}
     */
    private function invoiceTotalsFromItems(array $items, array $fallback = []): array
    {
        $bez = 0.0;
        $pdv = 0.0;
        $sa = 0.0;
        foreach ($items as $row) {
            $bez += (float) ($row['bezpdv'] ?? 0);
            $pdv += (float) ($row['pdv_iznos'] ?? 0);
            $sa += (float) ($row['sa_pdv'] ?? 0);
        }

        if ($items === []) {
            return [
                'bezpdv' => round((float) ($fallback['total_bezpdv'] ?? 0), 2),
                'pdv' => round((float) ($fallback['total_pdv'] ?? 0), 2),
                'sa_pdv' => round((float) ($fallback['total_sa_pdv'] ?? 0), 2),
            ];
        }

        return [
            'bezpdv' => round($bez, 2),
            'pdv' => round($pdv, 2),
            'sa_pdv' => round($sa, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function downloadInvoiceDocx(
        Project $project,
        array $invoice,
        string $namePrefix,
        SituacijaFakturaDocxExporter $exporter,
    ) {
        try {
            $path = $exporter->exportToTempFile($invoice);
        } catch (\Throwable $e) {
            return back()->with('error', 'Greška pri generisanju Word dokumenta: '.$e->getMessage());
        }

        $filename = $namePrefix.'_'.$project->id.'_'.now()->format('Ymd_His').'.docx';

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }

    public function listPsitInvoices(Project $project, Request $request, PsitIzlaznaFakturaLookupService $lookup)
    {
        $partner = $this->resolveInvestitorPartner($project);
        if (! $partner) {
            return response()->json([
                'ok' => false,
                'message' => 'Projekat nema investitora na ugovoru.',
                'items' => [],
            ], 422);
        }

        $validated = $request->validate([
            'godina' => 'nullable|integer|min:2000|max:2100',
        ]);
        $godina = isset($validated['godina']) ? (int) $validated['godina'] : (int) date('Y');

        $items = [];
        $seen = [];

        $local = SituacijaIzlazna::query()
            ->where('project_id', $project->id)
            ->where('investitor_id', $partner->id)
            ->whereNotNull('bar')
            ->where('bar', '!=', '')
            ->orderByDesc('datum_izdavanja')
            ->orderByDesc('id')
            ->limit(30)
            ->get(['bar', 'naziv', 'datum_izdavanja', 'vrednost', 'valuta']);

        foreach ($local as $row) {
            $bar = trim((string) $row->bar);
            if ($bar === '' || isset($seen[$bar])) {
                continue;
            }
            $seen[$bar] = true;
            $label = $bar;
            if ($row->datum_izdavanja) {
                $label .= ' | ' . $row->datum_izdavanja->format('d.m.Y');
            }
            if ($row->vrednost !== null) {
                $label .= ' | ' . \App\Support\SituacijaObracunHelper::formatIznosValuta(
                    (float) $row->vrednost,
                    (string) ($row->valuta ?: 'RSD')
                );
            }
            $label .= ' | portal';
            $items[] = ['bar' => $bar, 'label' => $label, 'source' => 'portal'];
        }

        $psit = $lookup->listExisting((string) $partner->naziv, $godina, (string) ($partner->pib ?? ''));
        if ($psit['ok'] ?? false) {
            foreach ($psit['items'] ?? [] as $item) {
                $bar = trim((string) ($item['bar'] ?? ''));
                if ($bar === '' || isset($seen[$bar])) {
                    continue;
                }
                $seen[$bar] = true;
                $items[] = $item;
            }
        }

        if ($items === [] && ! ($psit['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'message' => $psit['message'] ?? 'Nema faktura za prikaz.',
                'items' => [],
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'items' => $items,
            'godina' => $godina,
            'message' => $items === [] ? 'Nema postojećih izlaznih faktura za investitora i godinu.' : null,
        ]);
    }

    public function lookupPsit(Project $project, Request $request, PsitIzlaznaFakturaLookupService $lookup)
    {
        $partner = $this->resolveInvestitorPartner($project);
        if (! $partner) {
            return response()->json([
                'ok' => false,
                'message' => 'Projekat nema investitora na ugovoru.',
            ], 422);
        }

        $validated = $request->validate([
            'bar' => 'required|string|max:255',
            'godina' => 'nullable|integer|min:2000|max:2100',
        ]);

        $result = $lookup->lookup(
            $project,
            (string) $validated['bar'],
            (string) $partner->naziv,
            isset($validated['godina']) ? (int) $validated['godina'] : null,
            (string) ($partner->pib ?? ''),
            (int) $partner->id
        );

        if (! ($result['ok'] ?? false)) {
            return response()->json([
                'ok' => false,
                'message' => $result['message'] ?? 'Pretraga nije uspela.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'data' => $result['data'] ?? [],
            'psit' => $result['psit'] ?? [],
        ]);
    }

    private function resolveInvestitorPartner(Project $project): ?PoslovniPartner
    {
        $ugovor = $project->ugovorInvestitora()
            ->with('anexi')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        return $ugovor?->poslovniPartner;
    }

    private function resolveUgovorInvestitor(Project $project, Request $request): ?UgovorInvestitor
    {
        $id = (int) $request->input('ugovor_investitor_id', 0);
        if ($id > 0) {
            return UgovorInvestitor::where('id', $id)->where('project_id', $project->id)->first();
        }

        return $project->ugovorInvestitora()
            ->with('anexi')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }
}
