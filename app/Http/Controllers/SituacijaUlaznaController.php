<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\SituacijaUlazna;
use App\Models\Project;
use App\Models\PlanUgovaranja;
use App\Models\PoslovniPartner;
use App\Models\SituacijaIzlazna;
use App\Models\UgovorPodizvodjac;
use App\Services\Finance\PsitUlaznaFakturaLookupService;
use App\Services\Finance\UlaznaFakturaUgovorOpcijeBuilder;
use App\Services\Finance\UlaznaFakturaUgovorPregledBuilder;
use App\Services\Finance\SituacijaFakturaDocxExporter;
use App\Services\Finance\UlaznaSituacijaObracunService;
use App\Support\UlaznaFakturaUgovorRef;
use App\Models\AnexUgovorPodizvodjac;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SituacijaUlaznaController extends Controller
{
    public function index(Project $project, Request $request)
    {
        $grupe = GrupaRadova::whereIn('id', function ($q) use ($project) {
            $q->select('grupa_radova_id')
                ->from('plan_ugovaranjas')
                ->where('project_id', $project->id)
                ->whereNotNull('grupa_radova_id');
        })->get();

        $vrste = VrstaRadova::whereIn('id', function ($q) use ($project) {
            $q->select('vrsta_radova_id')
                ->from('plan_ugovaranjas')
                ->where('project_id', $project->id)
                ->whereNotNull('vrsta_radova_id');
        })->get();

        $pozicije = PozicijaRadova::whereIn('id', function ($q) use ($project) {
            $q->select('pozicija_radova_id')
                ->from('plan_ugovaranjas')
                ->where('project_id', $project->id)
                ->whereNotNull('pozicija_radova_id');
        })->get();

        $kooperantiPU = PlanUgovaranja::where('project_id', $project->id)
            ->whereNotNull('kooperant')
            ->distinct()
            ->pluck('kooperant');
        $kooperanti = PoslovniPartner::whereIn('naziv', $kooperantiPU)->get();

        $query = SituacijaUlazna::where('project_id', $project->id)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'kooperant', 'ugovorPodizvodjac', 'anexUgovorPodizvodjac']);

        if ($request->filled('grupa')) {
            $query->where('grupa_radova_id', $request->grupa);
        }

        if ($request->filled('vrsta')) {
            $query->where('vrsta_radova_id', $request->vrsta);
        }

        if ($request->filled('pozicija')) {
            $query->where('pozicija_radova_id', $request->pozicija);
        }

        $filterKooperantId = null;
        if ($request->filled('kooperant')) {
            $filterKooperantId = (int) $request->kooperant;
        } elseif ($request->filled('kooperant_id')) {
            $filterKooperantId = (int) $request->kooperant_id;
        }

        if ($filterKooperantId && Schema::hasColumn('situacija_ulazna', 'kooperant_id')) {
            $query->where('kooperant_id', $filterKooperantId);
        } elseif ($filterKooperantId) {
            $kooperant = PoslovniPartner::find($filterKooperantId);
            if ($kooperant) {
                $query->where('kooperant', $kooperant->naziv);
            }
        }

        $filterUgovorRef = $request->filled('ugovor_ref') ? (string) $request->ugovor_ref : null;
        $parsedRef = UlaznaFakturaUgovorRef::parse($filterUgovorRef);
        if ($parsedRef !== null) {
            if ($parsedRef['type'] === 'a') {
                $query->where('anex_ugovor_podizvodjac_id', $parsedRef['id']);
            } else {
                $query->where('ugovor_podizvodjac_id', $parsedRef['id'])
                    ->whereNull('anex_ugovor_podizvodjac_id');
            }
        }

        if ($request->filled('datum')) {
            $query->whereDate('datum', $request->datum);
        }

        $situacije = $query
            ->orderByDesc('datum_izdavanja')
            ->orderByDesc('datum')
            ->orderByDesc('id')
            ->get();

        $pregledIsplata = app(UlaznaFakturaUgovorPregledBuilder::class)
            ->build($project, $filterKooperantId ?: null, $filterUgovorRef);

        $ugovorOpcije = app(UlaznaFakturaUgovorOpcijeBuilder::class)->build($project);

        $filterKooperantNaziv = null;
        if ($filterKooperantId) {
            $filterKooperantNaziv = PoslovniPartner::where('id', $filterKooperantId)->value('naziv');
        }

        $obracunSaldo = null;
        $ugovorPodizvodjac = null;
        if ($parsedRef !== null && $parsedRef['type'] === 'u') {
            $ugovorPodizvodjac = UgovorPodizvodjac::find($parsedRef['id']);
            if ($ugovorPodizvodjac) {
                $sits = SituacijaUlazna::where('project_id', $project->id)
                    ->where('ugovor_podizvodjac_id', $ugovorPodizvodjac->id)
                    ->when(
                        Schema::hasColumn('situacija_ulazna', 'anex_ugovor_podizvodjac_id'),
                        fn ($q) => $q->whereNull('anex_ugovor_podizvodjac_id')
                    )
                    ->get();
                $obracunSaldo = app(UlaznaSituacijaObracunService::class)->buildSaldo($ugovorPodizvodjac, $sits);
            }
        }

        return view('situacija.ulazna.index', compact(
            'project',
            'situacije',
            'grupe',
            'vrste',
            'pozicije',
            'kooperanti',
            'pregledIsplata',
            'ugovorOpcije',
            'filterKooperantId',
            'filterKooperantNaziv',
            'filterUgovorRef',
            'obracunSaldo',
            'ugovorPodizvodjac',
        ));
    }

    public function obracunPreview(Project $project, Request $request, UlaznaSituacijaObracunService $obracun)
    {
        $validated = $request->validate([
            'ugovor_podizvodjac_id' => 'required|integer|min:1',
            'tip' => 'required|string|in:avans,privremena,konacna',
            'procenat_izvedenih_radova' => 'nullable|numeric|min:0|max:100',
            'vrednost' => 'nullable',
            'exclude_id' => 'nullable|integer|min:1',
        ]);

        $ugovor = UgovorPodizvodjac::query()
            ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
            ->where('id', (int) $validated['ugovor_podizvodjac_id'])
            ->first();

        if (! $ugovor) {
            return response()->json(['ok' => false, 'errors' => ['Ugovor podizvođača nije pronađen.']], 422);
        }

        $postojece = SituacijaUlazna::where('project_id', $project->id)
            ->where('ugovor_podizvodjac_id', $ugovor->id)
            ->get();

        $brutoRucno = \App\Support\SituacijaObracunHelper::parseVrednostInput($validated['vrednost'] ?? null);

        $result = $obracun->preview(
            $ugovor,
            $postojece,
            (string) $validated['tip'],
            isset($validated['procenat_izvedenih_radova']) ? (float) $validated['procenat_izvedenih_radova'] : null,
            isset($validated['exclude_id']) ? (int) $validated['exclude_id'] : null,
            $brutoRucno,
        );

        return response()->json($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    public function store(Project $project, Request $request, UlaznaSituacijaObracunService $obracun)
    {
        $validated = $request->validate([
            'tip' => 'nullable|string|max:50',
            'naziv' => 'required|string|max:255',
            'bar' => 'nullable|string|max:255',
            'datum' => 'nullable|date',
            'datum_izdavanja' => 'nullable|date',
            'datum_naplate' => 'nullable|date',
            'valuta' => 'nullable|string|max:10',
            'procenat_izvedenih_radova' => 'nullable|numeric',
            'opis' => 'nullable|string',
            'vrednost' => 'nullable',
            'file' => 'nullable|file|max:10240',
            'grupa_radova_id' => 'nullable|integer',
            'vrsta_radova_id' => 'nullable|integer',
            'pozicija_radova_id' => 'nullable|integer',
            'kooperant_id' => 'nullable|integer',
            'ugovor_podizvodjac_id' => 'nullable|integer',
            'ugovor_ref' => 'nullable|string|max:32',
            'anex_ugovor_podizvodjac_id' => 'nullable|integer',
        ]);

        $data = $validated;
        unset($data['ugovor_ref']);
        $data['project_id'] = $project->id;

        $valuta = strtoupper(trim((string) ($data['valuta'] ?? '')));
        $data['valuta'] = in_array($valuta, ['RSD', 'EUR', 'USD'], true) ? $valuta : 'RSD';

        if (!empty($request->input('ugovor_ref'))) {
            $parsed = UlaznaFakturaUgovorRef::parse((string) $request->input('ugovor_ref'));
            if ($parsed !== null) {
                if ($parsed['type'] === 'a') {
                    $anex = AnexUgovorPodizvodjac::find($parsed['id']);
                    if ($anex) {
                        $data['anex_ugovor_podizvodjac_id'] = $anex->id;
                        $data['ugovor_podizvodjac_id'] = $anex->ugovor_podizvodjac_id;
                    }
                } else {
                    $data['ugovor_podizvodjac_id'] = $parsed['id'];
                    $data['anex_ugovor_podizvodjac_id'] = null;
                }
            }
        }

        // Ensure ugovor_podizvodjac matches selected kooperant (best-effort)
        if (!empty($data['ugovor_podizvodjac_id'])) {
            $q = UgovorPodizvodjac::where('id', (int) $data['ugovor_podizvodjac_id']);
            if (!empty($data['kooperant_id'])) {
                $q->where('poslovni_partner_id', (int) $data['kooperant_id']);
            }
            if (!$q->exists()) {
                $data['ugovor_podizvodjac_id'] = null;
                $data['anex_ugovor_podizvodjac_id'] = null;
            }
        }

        if (!Schema::hasColumn('situacija_ulazna', 'anex_ugovor_podizvodjac_id')) {
            unset($data['anex_ugovor_podizvodjac_id']);
        } elseif (!empty($data['anex_ugovor_podizvodjac_id'])) {
            $anex = AnexUgovorPodizvodjac::find((int) $data['anex_ugovor_podizvodjac_id']);
            if (!$anex || (int) ($data['ugovor_podizvodjac_id'] ?? 0) !== (int) $anex->ugovor_podizvodjac_id) {
                $data['anex_ugovor_podizvodjac_id'] = null;
            }
        }

        $tip = (string) ($data['tip'] ?? '');
        $ugovor = ! empty($data['ugovor_podizvodjac_id'])
            ? UgovorPodizvodjac::query()
                ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
                ->where('id', (int) $data['ugovor_podizvodjac_id'])
                ->first()
            : null;

        if ($ugovor && in_array($tip, ['avans', 'privremena', 'konacna'], true)) {
            $postojece = SituacijaUlazna::where('project_id', $project->id)
                ->where('ugovor_podizvodjac_id', $ugovor->id)
                ->get();

            $brutoRucno = \App\Support\SituacijaObracunHelper::parseVrednostInput($data['vrednost'] ?? null);

            $result = $obracun->preview(
                $ugovor,
                $postojece,
                $tip,
                isset($data['procenat_izvedenih_radova']) ? (float) $data['procenat_izvedenih_radova'] : null,
                null,
                $brutoRucno,
            );

            if (! ($result['ok'] ?? false)) {
                return back()
                    ->withInput()
                    ->withErrors(['obracun' => implode(' ', $result['errors'] ?? ['Obračun nije validan.'])]);
            }

            $obr = $result['obracun'] ?? [];
            $data['vrednost'] = \App\Support\SituacijaObracunHelper::vrednostSituacije($obr, $brutoRucno);
            if (isset($obr['kumulativni_procenat'])) {
                $data['procenat_izvedenih_radova'] = $obr['kumulativni_procenat'];
            }
            $data['obracun_json'] = $obr;
        }

        if ($request->hasFile('file')) {
            $data['file_path'] = $request->file('file')
                ->store('situacije', 'public');
        }

        SituacijaUlazna::create($data);

        return back()->with('success', 'Ulazna faktura uspešno dodata.');
    }

    public function update(Project $project, SituacijaUlazna $situacija, Request $request, UlaznaSituacijaObracunService $obracun)
    {
        $this->ensureUlaznaBelongsToProject($project, $situacija);

        $validated = $request->validate([
            'tip' => 'nullable|string|max:50',
            'naziv' => 'required|string|max:255',
            'bar' => 'nullable|string|max:255',
            'datum' => 'nullable|date',
            'datum_izdavanja' => 'nullable|date',
            'datum_naplate' => 'nullable|date',
            'valuta' => 'nullable|string|max:10',
            'procenat_izvedenih_radova' => 'nullable|numeric',
            'opis' => 'nullable|string',
            'vrednost' => 'nullable',
            'file' => 'nullable|file|max:10240',
        ]);

        $data = $validated;
        $valuta = strtoupper(trim((string) ($data['valuta'] ?? $situacija->valuta ?? '')));
        $data['valuta'] = in_array($valuta, ['RSD', 'EUR', 'USD'], true) ? $valuta : 'RSD';

        $ugovor = $situacija->ugovor_podizvodjac_id
            ? UgovorPodizvodjac::query()
                ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
                ->where('id', $situacija->ugovor_podizvodjac_id)
                ->first()
            : null;

        $tip = (string) ($data['tip'] ?? $situacija->tip ?? '');
        if ($ugovor && in_array($tip, ['avans', 'privremena', 'konacna'], true)) {
            $postojece = SituacijaUlazna::where('project_id', $project->id)
                ->where('ugovor_podizvodjac_id', $ugovor->id)
                ->get();

            $brutoRucno = \App\Support\SituacijaObracunHelper::parseVrednostInput($data['vrednost'] ?? null);

            $result = $obracun->preview(
                $ugovor,
                $postojece,
                $tip,
                isset($data['procenat_izvedenih_radova']) ? (float) $data['procenat_izvedenih_radova'] : null,
                (int) $situacija->id,
                $brutoRucno,
            );

            if (! ($result['ok'] ?? false)) {
                return back()
                    ->withInput()
                    ->withErrors(['obracun' => implode(' ', $result['errors'] ?? ['Obračun nije validan.'])]);
            }

            $obr = $result['obracun'] ?? [];
            $data['vrednost'] = \App\Support\SituacijaObracunHelper::vrednostSituacije($obr, $brutoRucno);
            if (isset($obr['kumulativni_procenat'])) {
                $data['procenat_izvedenih_radova'] = $obr['kumulativni_procenat'];
            }
            $data['obracun_json'] = $obr;
        }

        if ($request->hasFile('file')) {
            if ($situacija->file_path) {
                Storage::disk('public')->delete($situacija->file_path);
            }
            $data['file_path'] = $request->file('file')->store('situacije', 'public');
        }

        $situacija->update($data);

        return back()->with('success', 'Ulazna faktura je ažurirana.');
    }

    public function destroy(Project $project, SituacijaUlazna $situacija)
    {
        $this->ensureUlaznaBelongsToProject($project, $situacija);

        if ($situacija->file_path) {
            Storage::disk('public')->delete($situacija->file_path);
        }

        $situacija->delete();

        return back()->with('success', 'Ulazna faktura je obrisana.');
    }

    public function generateInvoice(
        Project $project,
        Request $request,
        SituacijaFakturaDocxExporter $exporter,
        UlaznaSituacijaObracunService $obracun,
    ) {
        if ($request->filled('situacija_id')) {
            return $this->generateInvoiceFromSituacija($project, $request, $obracun, $exporter);
        }

        $validated = $request->validate([
            'invoice_type' => 'required|string|in:avans,privremena,konacna',
            'ugovor_podizvodjac_id' => 'nullable|integer|min:1',
            'datum_izdavanja' => 'nullable|date',
            'datum_naplate' => 'nullable|date',
            'naziv_situacije' => 'required|string',
            'bar' => 'nullable|string',
            'kooperant_naziv' => 'nullable|string',
            'procenat_izvedenih_radova' => 'nullable|numeric|min:0|max:100',
            'obracun' => 'nullable|array',
        ]);

        $obr = is_array($validated['obracun'] ?? null) ? $validated['obracun'] : [];
        $zaIsplatu = (float) ($obr['za_isplatu'] ?? $obr['za_naplatu'] ?? 0);

        $invoice = [
            'project_id' => $project->id,
            'direction' => 'ulazna',
            'invoice_type' => $validated['invoice_type'],
            'ugovor_podizvodjac_id' => $validated['ugovor_podizvodjac_id'] ?? null,
            'datum_izdavanja' => $validated['datum_izdavanja'] ?? null,
            'datum_naplate' => $validated['datum_naplate'] ?? null,
            'naziv_situacije' => $validated['naziv_situacije'],
            'bar' => $validated['bar'] ?? null,
            'kooperant_naziv' => $validated['kooperant_naziv'] ?? null,
            'procenat_izvedenih_radova' => $validated['procenat_izvedenih_radova'] ?? null,
            'project_name' => $project->name,
            'valuta' => 'RSD',
            'obracun' => $obr,
            'totals' => [
                'bezpdv' => round($zaIsplatu, 2),
                'pdv' => 0.0,
                'sa_pdv' => round($zaIsplatu, 2),
            ],
            'created_at' => now()->toDateTimeString(),
        ];

        return $this->downloadInvoiceDocx($project, $invoice, 'ulazna_faktura', $exporter);
    }

    private function generateInvoiceFromSituacija(
        Project $project,
        Request $request,
        UlaznaSituacijaObracunService $obracun,
        SituacijaFakturaDocxExporter $exporter,
    ) {
        $validated = $request->validate([
            'situacija_id' => 'required|integer|min:1',
        ]);

        $situacija = SituacijaUlazna::where('project_id', $project->id)
            ->where('id', (int) $validated['situacija_id'])
            ->with('kooperant')
            ->first();

        if (! $situacija) {
            return back()->with('error', 'Ulazna faktura nije pronađena.');
        }

        $obr = is_array($situacija->obracun_json) ? $situacija->obracun_json : [];

        if ($obr === [] && in_array((string) ($situacija->tip ?? ''), ['avans', 'privremena', 'konacna'], true)) {
            $ugovor = $situacija->ugovor_podizvodjac_id
                ? UgovorPodizvodjac::query()
                    ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
                    ->where('id', $situacija->ugovor_podizvodjac_id)
                    ->first()
                : null;

            if ($ugovor) {
                $postojece = SituacijaUlazna::where('project_id', $project->id)
                    ->where('ugovor_podizvodjac_id', $ugovor->id)
                    ->get();

                $result = $obracun->preview(
                    $ugovor,
                    $postojece,
                    (string) $situacija->tip,
                    $situacija->procenat_izvedenih_radova !== null ? (float) $situacija->procenat_izvedenih_radova : null,
                    (int) $situacija->id,
                    $situacija->vrednost !== null ? (float) $situacija->vrednost : null,
                );
                if ($result['ok'] ?? false) {
                    $obr = $result['obracun'] ?? [];
                }
            }
        }

        if ($obr === []) {
            return back()->with('error', 'Nema obračuna za ovu fakturu. Sačuvajte je ponovo da se izračuna obračun.');
        }

        $zaIsplatu = \App\Support\SituacijaObracunHelper::zaPlacanje($obr);

        $invoice = [
            'project_id' => $project->id,
            'situacija_id' => $situacija->id,
            'direction' => 'ulazna',
            'invoice_type' => $situacija->tip,
            'datum_izdavanja' => $situacija->datum_izdavanja?->format('Y-m-d') ?? $situacija->datum?->format('Y-m-d'),
            'datum_naplate' => $situacija->datum_naplate?->format('Y-m-d'),
            'naziv_situacije' => $situacija->naziv,
            'bar' => $situacija->bar,
            'kooperant_naziv' => $situacija->kooperant?->naziv,
            'procenat_izvedenih_radova' => $situacija->procenat_izvedenih_radova,
            'project_name' => $project->name,
            'valuta' => $situacija->valuta ?: 'RSD',
            'obracun' => $obr,
            'totals' => [
                'bezpdv' => round($zaIsplatu, 2),
                'pdv' => 0.0,
                'sa_pdv' => round($zaIsplatu, 2),
            ],
            'created_at' => now()->toDateTimeString(),
        ];

        $slug = preg_replace('/[^a-z0-9_-]+/i', '_', (string) ($situacija->bar ?: $situacija->id));

        return $this->downloadInvoiceDocx($project, $invoice, 'ulazna_'.$slug, $exporter);
    }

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
    public function listPsitInvoices(Project $project, Request $request, PsitUlaznaFakturaLookupService $lookup)
    {
        $validated = $request->validate([
            'kooperant_id' => 'required|integer|exists:poslovni_partners,id',
            'godina' => 'nullable|integer|min:2000|max:2100',
        ]);

        $partner = PoslovniPartner::query()->findOrFail((int) $validated['kooperant_id']);
        $godina = isset($validated['godina']) ? (int) $validated['godina'] : (int) date('Y');

        $items = [];
        $seen = [];

        $local = SituacijaUlazna::query()
            ->where('project_id', $project->id)
            ->where('kooperant_id', $partner->id)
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
                $label .= ' | ' . number_format((float) $row->vrednost, 2, ',', '.') . ' ' . ($row->valuta ?: 'RSD');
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
            'message' => $items === [] ? 'Nema postojećih faktura za ovog kooperanta i godinu.' : null,
        ]);
    }

    public function lookupPsit(Project $project, Request $request, PsitUlaznaFakturaLookupService $lookup)
    {
        $validated = $request->validate([
            'bar' => 'required|string|max:255',
            'kooperant_id' => 'required|integer|exists:poslovni_partners,id',
            'godina' => 'nullable|integer|min:2000|max:2100',
        ]);

        $partner = PoslovniPartner::query()->findOrFail((int) $validated['kooperant_id']);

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

    public function getKategorijeByKooperant(Project $project, $kooperantId)
    {
        $kooperant = PoslovniPartner::where('id', $kooperantId)->first();
        if (! $kooperant) {
            return response()->json(['grupe' => [], 'vrste' => [], 'pozicije' => []]);
        }
        $plan = PlanUgovaranja::where('project_id', $project->id)
            ->where('kooperant', $kooperant->naziv)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
            ->get();
        
        $grupe = $plan->map(fn($p) => $p->grupaRadova)->filter()->unique('id')->values();
    
        $vrste = $plan->map(fn($p) => $p->vrstaRadova)->filter()->unique('id')->values();
    
        $pozicije = $plan->map(fn($p) => $p->pozicijaRadova)->filter()->unique('id')->values();
  
        return response()->json([
            'grupe' => $grupe,
            'vrste' => $vrste,
            'pozicije' => $pozicije
        ]);
    }

    /**
     * Return related situacija records (both ulazna and izlazna) by broj_projekta, tip and datum_izdavanja
     */
    public function related(Project $project, Request $request)
    {
        $request->validate([
            'broj_projekta' => 'required|string',
            'tip' => 'nullable|string',
            'datum_izdavanja' => 'nullable|date',
        ]);

        $broj = $request->input('broj_projekta');
        $tip = $request->input('tip');
        $datum = $request->input('datum_izdavanja');

        $ulaz = SituacijaUlazna::where('project_id', $project->id)
            ->related($broj, $tip, $datum)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'kooperant'])
            ->get();

        $izlaz = SituacijaIzlazna::where('project_id', $project->id)
            ->related($broj, $tip, $datum)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'investitor'])
            ->get();

         $merged = $ulaz->merge($izlaz)->sortBy('datum_izdavanja')->values();

        return response()->json($merged);
    }

    private function ensureUlaznaBelongsToProject(Project $project, SituacijaUlazna $situacija): void
    {
        if ((int) $situacija->project_id !== (int) $project->id) {
            abort(404);
        }
    }
}
