<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\PredmerPrepareDraft;
use App\Models\Project;
use App\Jobs\EnrichPredmerDraftJob;
use App\Services\Predmer\PredmerDinamikaMatcher;
use App\Services\Predmer\PredmerDinamikaProposalService;
use App\Services\Predmer\PredmerDriveUploadService;
use App\Services\Predmer\PredmerLocalUploadService;
use App\Services\Predmer\PredmerPrepareForAiService;
use App\Services\Predmer\PredmerProjectArchiveService;
use App\Support\UserRoleAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PredmerAiPrepareController extends Controller
{
    public function show(
        Project $project,
        PredmerDriveUploadService $driveUpload,
        PredmerPrepareForAiService $service,
        PredmerLocalUploadService $localUpload,
        PredmerProjectArchiveService $projectArchive
    ) {
        $this->authorizePredmerPrepare();
        $project->load('tender');
        $driveStatus = $project->tender
            ? $driveUpload->driveStatus($project->tender)
            : $projectArchive->status($project);
        $sheetCatalog = $service->discoverSheets($project);
        $grupeRadova = GrupaRadova::query()->orderBy('sifra')->orderBy('naziv')->get(['id', 'sifra', 'naziv']);
        $documentType = 'predmer';
        $latestDraft = PredmerPrepareDraft::latestSummaryForProject((int) $project->id, $documentType);
        $isLocalPredmerSource = ! (bool) $project->tender;
        $canManagePredmerArchive = UserRoleAccess::canPreparePredmer(auth()->user());

        return view('dinamika.predmer-prepare', compact(
            'project',
            'driveStatus',
            'sheetCatalog',
            'grupeRadova',
            'latestDraft',
            'documentType',
            'isLocalPredmerSource',
            'canManagePredmerArchive'
        ));
    }

    public function upload(Request $request, Project $project, PredmerDriveUploadService $driveUpload)
    {
        $this->authorizePredmerPrepare();
        $request->validate([
            'files' => 'required|array|min:1',
            'files.*' => 'required|file|max:512000|mimes:xlsx,xls,csv,zip,pdf',
        ]);

        try {
            $result = $driveUpload->upload($project, $request->file('files', []));
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        $names = implode(', ', $result['names']);
        $source = (string) ($result['source'] ?? '');

        if ($source === 'local' || str_contains($source, 'project_drive') || str_contains($source, 'local')) {
            $msg = sprintf(
                'Uploadovano %d fajl(ova): %s.',
                $result['uploaded'],
                $names
            );
            if (! empty($result['drive_uploaded'])) {
                $msg .= sprintf(
                    ' Arhivirano na project Drive (%s).',
                    $result['drive_folder'] ?? PredmerProjectArchiveService::FOLDER
                );
            } elseif (! empty($result['drive_error'])) {
                $msg .= ' Lokalno sačuvano. '.$result['drive_error'];
            } else {
                $msg .= ' Sačuvano lokalno za pripremu — izaberite sheet-ove.';
            }

            return redirect()
                ->route('dinamika.predmer-prepare', $project)
                ->with('success', $msg);
        }

        return redirect()
            ->route('dinamika.predmer-prepare', $project)
            ->with('success', sprintf(
                'Uploadovano %d fajl(ova) u %s (Ponuda_%d): %s',
                $result['uploaded'],
                $result['folder_path'],
                $result['verzija_br'],
                $names
            ));
    }

    public function storeGrupa(Request $request, Project $project)
    {
        $this->authorizePredmerPrepare();

        $data = $request->validate([
            'naziv' => 'required|string|max:255',
            'sifra' => 'required|string|max:64',
            'opis' => 'nullable|string|max:1000',
        ]);
        $data['sifra'] = rtrim($data['sifra'], '.');

        $wantsJson = $request->expectsJson() || $request->ajax() || $request->boolean('_ajax');

        if (GrupaRadova::where('sifra', $data['sifra'])->exists()) {
            if ($wantsJson) {
                return response()->json([
                    'success' => false,
                    'error' => 'Šifra grupe radova već postoji: '.$data['sifra'],
                ], 422);
            }

            return redirect()
                ->route('dinamika.predmer-prepare', $project)
                ->withInput()
                ->with('error', 'Šifra grupe radova već postoji: '.$data['sifra']);
        }

        $grupa = GrupaRadova::create($data);

        if ($wantsJson) {
            return response()->json([
                'success' => true,
                'grupa' => [
                    'id' => $grupa->id,
                    'sifra' => $grupa->sifra,
                    'naziv' => $grupa->naziv,
                    'label' => trim($grupa->sifra.' — '.$grupa->naziv),
                    'type' => 'grupa',
                    'grupa_radova_id' => $grupa->id,
                ],
            ]);
        }

        return redirect()
            ->route('dinamika.predmer-prepare', $project)
            ->with('success', 'Grupa radova „'.$data['naziv'].'” je dodata. Izaberite je u listi sheet-ova.');
    }

    public function storeKategorija(Request $request, Project $project)
    {
        $this->authorizePredmerPrepare();

        $data = $request->validate([
            'nivo' => 'required|in:grupa,vrsta,pozicija,podpozicija',
            'naziv' => 'required|string|max:255',
            'sifra' => 'nullable|string|max:64',
            'grupa_radova_id' => 'nullable|integer|exists:grupa_radovas,id',
            'vrsta_radova_id' => 'nullable|integer|exists:vrsta_radovas,id',
            'pozicija_radova_id' => 'nullable|integer|exists:pozicija_radovas,id',
            'jedinica_mere' => 'nullable|string|max:50',
        ]);

        $nivo = $data['nivo'];
        $naziv = trim($data['naziv']);
        $sifra = trim((string) ($data['sifra'] ?? ''));
        if ($sifra !== '') {
            $sifra = rtrim($sifra, '.');
        }

        $grupaId = isset($data['grupa_radova_id']) ? (int) $data['grupa_radova_id'] : 0;
        $vrstaId = isset($data['vrsta_radova_id']) ? (int) $data['vrsta_radova_id'] : 0;
        $pozId = isset($data['pozicija_radova_id']) ? (int) $data['pozicija_radova_id'] : 0;
        $podId = 0;

        try {
            if ($nivo === 'grupa') {
                if ($sifra === '') {
                    throw new \InvalidArgumentException('Za novu grupu je potrebna šifra.');
                }
                if (GrupaRadova::where('sifra', $sifra)->exists()) {
                    throw new \InvalidArgumentException('Šifra grupe već postoji: '.$sifra);
                }
                $g = GrupaRadova::create(['sifra' => $sifra, 'naziv' => $naziv]);
                $grupaId = (int) $g->id;
            } elseif ($nivo === 'vrsta') {
                if ($grupaId <= 0) {
                    throw new \InvalidArgumentException('Izaberite grupu radova pre dodavanja vrste.');
                }
                if ($sifra === '') {
                    $sifra = $this->nextChildSifra(VrstaRadova::class, 'grupa_radova_id', $grupaId);
                }
                $v = VrstaRadova::create([
                    'grupa_radova_id' => $grupaId,
                    'naziv' => $naziv,
                    'sifra' => $sifra,
                ]);
                $vrstaId = (int) $v->id;
            } elseif ($nivo === 'pozicija') {
                if ($vrstaId <= 0) {
                    if ($grupaId <= 0) {
                        throw new \InvalidArgumentException('Izaberite grupu (i po mogućstvu vrstu) pre dodavanja pozicije.');
                    }
                    $v = VrstaRadova::create([
                        'grupa_radova_id' => $grupaId,
                        'naziv' => mb_substr($naziv, 0, 80),
                        'sifra' => $sifra !== '' ? $sifra : $this->nextChildSifra(VrstaRadova::class, 'grupa_radova_id', $grupaId),
                    ]);
                    $vrstaId = (int) $v->id;
                }
                $p = PozicijaRadova::create([
                    'vrsta_radova_id' => $vrstaId,
                    'naziv' => $naziv,
                    'sifra' => $sifra !== '' ? mb_substr($sifra, 0, 10) : $this->nextChildSifra(PozicijaRadova::class, 'vrsta_radova_id', $vrstaId, 10),
                    'jedinica_mere' => $data['jedinica_mere'] ?? null,
                ]);
                $pozId = (int) $p->id;
                $vrsta = VrstaRadova::query()->find($vrstaId, ['grupa_radova_id']);
                if ($vrsta) {
                    $grupaId = (int) $vrsta->grupa_radova_id;
                }
            } else {
                if ($pozId <= 0) {
                    throw new \InvalidArgumentException('Izaberite poziciju pre dodavanja podpozicije.');
                }
                $pp = PodpozicijaRadova::create([
                    'pozicija_radova_id' => $pozId,
                    'naziv' => $naziv,
                    'sifra' => $sifra !== '' ? mb_substr($sifra, 0, 10) : $this->nextChildSifra(PodpozicijaRadova::class, 'pozicija_radova_id', $pozId, 10),
                ]);
                $podId = (int) $pp->id;
                $poz = PozicijaRadova::query()->with('vrsta:id,grupa_radova_id')->find($pozId);
                $vrstaId = (int) ($poz?->vrsta_radova_id ?? 0);
                $grupaId = (int) ($poz?->vrsta?->grupa_radova_id ?? 0);
            }
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'item' => [
                'type' => $nivo,
                'naziv' => $naziv,
                'sifra' => $sifra !== '' ? $sifra : null,
                'grupa_radova_id' => $grupaId > 0 ? $grupaId : null,
                'vrsta_radova_id' => $vrstaId > 0 ? $vrstaId : null,
                'pozicija_radova_id' => $pozId > 0 ? $pozId : null,
                'podpozicija_radova_id' => $podId > 0 ? $podId : null,
            ],
        ]);
    }

    public function matchDinamika(Request $request, Project $project, PredmerDinamikaMatcher $matcher)
    {
        $this->authorizePredmerPrepare();

        $request->merge([
            'grupa_radova_id' => $request->filled('grupa_radova_id') ? $request->integer('grupa_radova_id') : null,
            'vrsta_radova_id' => $request->filled('vrsta_radova_id') ? $request->integer('vrsta_radova_id') : null,
            'pozicija_radova_id' => $request->filled('pozicija_radova_id') ? $request->integer('pozicija_radova_id') : null,
            'podpozicija_radova_id' => $request->filled('podpozicija_radova_id') ? $request->integer('podpozicija_radova_id') : null,
        ]);

        $data = $request->validate([
            'opis_aktivnosti' => 'nullable|string|max:65000',
            'sifra' => 'nullable|string|max:100',
            'pozicija_predmera' => 'nullable|string|max:100',
            'jedinica_mere' => 'nullable|string|max:50',
            'grupa_radova_id' => 'nullable|integer',
            'vrsta_radova_id' => 'nullable|integer',
            'pozicija_radova_id' => 'nullable|integer',
            'podpozicija_radova_id' => 'nullable|integer',
        ]);

        foreach (['grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id', 'podpozicija_radova_id'] as $key) {
            if ((int) ($data[$key] ?? 0) <= 0) {
                $data[$key] = null;
            }
        }

        $payload = $matcher->matchPayload($data, $matcher->loadLatest($project));

        return response()->json(['success' => true] + $payload);
    }

    private function nextChildSifra(string $model, string $parentCol, int $parentId, int $maxLen = 64): string
    {
        $count = $model::query()->where($parentCol, $parentId)->count() + 1;
        $s = (string) $count;

        return mb_substr($s, 0, $maxLen);
    }

    public function run(Request $request, Project $project, PredmerPrepareForAiService $service, PredmerDriveUploadService $driveUpload)
    {
        $this->authorizePredmerPrepare();
        $project->load('tender');

        $validated = $request->validate([
            'sheets' => 'nullable|array',
            'sheets.*' => 'string|max:500',
            'sheet_grupa_b64' => 'nullable|array',
            'sheet_grupa_b64.*' => 'nullable|integer|exists:grupa_radovas,id',
            'document_type' => 'nullable|in:predmer,predracun',
            'continue_draft' => 'nullable|boolean',
        ]);
        $selectedSheets = array_values(array_filter($validated['sheets'] ?? []));
        $sheetGrupaMap = $this->decodeSheetGrupaMap($validated['sheet_grupa_b64'] ?? []);
        $documentType = (string) ($validated['document_type'] ?? 'predmer');
        $continueDraft = (bool) ($validated['continue_draft'] ?? true);
        $wantsAi = $request->boolean('run_ai', true)
            && config('predmer.ai.enabled', true)
            && config('predmer.ai.agent', 'ollama') !== 'none';

        try {
            if ($project->tender) {
                $driveUpload->driveStatus($project->tender);
            }

            $payload = $service->prepare(
                $project,
                false,
                $selectedSheets !== [] ? $selectedSheets : null,
                $sheetGrupaMap
            );
        } catch (\Throwable $e) {
            Log::error('Predmer prepare failed', [
                'project_id' => $project->id,
                'message' => $e->getMessage(),
                'exception' => $e::class,
            ]);

            return redirect()
                ->route('dinamika.predmer-prepare', $project)
                ->with('error', 'Greška pri učitavanju predmera: '.$e->getMessage());
        }

        $stavkaCount = count(array_filter(
            $payload['rows'] ?? [],
            fn ($r) => ($r['row_type'] ?? 'stavka') === 'stavka'
        ));
        $syncMax = (int) config('predmer.ai.sync_max_stavke', 12);
        $runAiSync = $wantsAi && $stavkaCount <= $syncMax;

        if ($wantsAi && ! $runAiSync) {
            $payload['meta']['ai_enrichment_status'] = 'queued';
            $payload['meta']['ai_enrichment_queued_at'] = now()->toIso8601String();
        }
        $payload['meta']['document_type'] = $documentType;

        $draft = $this->storePreparedPayload(
            $project,
            $documentType,
            $payload,
            $continueDraft
        );

        if ($wantsAi) {
            if ($runAiSync) {
                @set_time_limit(600);
                try {
                    $enriched = app(\App\Services\Predmer\Contracts\PredmerAiEnrichmentAgent::class)->enrich($draft->payload);
                    $enriched['meta']['ai_enrichment_status'] = 'done';
                    $enriched['meta']['ai_enrichment_finished_at'] = now()->toIso8601String();
                    $draft->payload = $enriched;
                    $draft->row_count = count($enriched['rows'] ?? []);
                    $draft->save();
                    $draft->syncNormalizedRowsFromPayload();
                } catch (\Throwable $e) {
                    Log::error('Predmer sync AI enrichment failed', [
                        'draft_id' => $draft->id,
                        'message' => $e->getMessage(),
                    ]);
                    $meta = $draft->payload['meta'] ?? [];
                    $meta['ai_enrichment_status'] = 'failed';
                    $meta['ai_enrichment_error'] = mb_substr($e->getMessage(), 0, 500);
                    $draft->payload = array_merge($draft->payload, ['meta' => $meta]);
                    $draft->save();
                    $draft->syncNormalizedRowsFromPayload();
                }
            } else {
                $dispatch = EnrichPredmerDraftJob::dispatch($draft->id);
                if (config('predmer.ai.use_queue', false)) {
                    $dispatch->onQueue('default');
                } else {
                    $dispatch->afterResponse();
                }
            }
        }

        $successMsg = sprintf(
            '%s %d redova u %s v%d.',
            $continueDraft && $draft->wasRecentlyCreated === false ? 'Dopunjeno na' : 'Učitano',
            $draft->row_count,
            $documentType === 'predracun' ? 'predračun' : 'predmer',
            (int) $draft->version_no
        );
        if ($wantsAi && ! $runAiSync) {
            $successMsg .= ' AI obogaćivanje (Ollama) radi u pozadini — stranica će se osvežiti kad završi.';
        } elseif ($wantsAi && $runAiSync) {
            $successMsg .= ' AI obogaćivanje završeno.';
        } else {
            $successMsg .= ' Pregledaj match i tip (Rad/Materijal/RiM), pa predloži dinamiku.';
        }

        if ($request->wantsJson()) {
            return response()->json([
                'draft_id' => $draft->id,
                'row_count' => $draft->row_count,
                'redirect' => route('dinamika.predmer-prepare.draft', [$project, $draft]),
                'ai_enrichment_status' => $draft->payload['meta']['ai_enrichment_status'] ?? null,
            ]);
        }

        return redirect()
            ->route('dinamika.predmer-prepare.draft', [$project, $draft])
            ->with('success', $successMsg);
    }

    public function aiEnrichmentStatus(Project $project, PredmerPrepareDraft $draft)
    {
        $this->authorizePredmerPrepare();
        abort_unless((int) $draft->project_id === (int) $project->id, 404);

        $meta = $draft->fresh()->payload['meta'] ?? [];

        return response()->json([
            'status' => $meta['ai_enrichment_status'] ?? (
                (! empty($meta['ai_agent']) && $meta['ai_agent'] !== 'none') ? 'done' : 'none'
            ),
            'error' => $meta['ai_enrichment_error'] ?? null,
            'stats' => $meta['ai_stats'] ?? null,
            'agent' => $meta['ai_agent'] ?? null,
            'model' => $meta['ai_model'] ?? null,
        ]);
    }

    public function retryAiEnrichment(Project $project, PredmerPrepareDraft $draft)
    {
        $this->authorizePredmerPrepare();
        abort_unless((int) $draft->project_id === (int) $project->id, 404);

        if (! config('predmer.ai.enabled', true) || config('predmer.ai.agent') === 'none') {
            return back()->with('error', 'AI obogaćivanje je isključeno u konfiguraciji.');
        }

        $payload = $draft->payload ?? [];
        $meta = $payload['meta'] ?? [];
        $meta['ai_enrichment_status'] = 'queued';
        $meta['ai_enrichment_error'] = null;
        $meta['ai_enrichment_queued_at'] = now()->toIso8601String();
        $payload['meta'] = $meta;
        $draft->payload = $payload;
        $draft->save();

        $dispatch = EnrichPredmerDraftJob::dispatch($draft->id);
        if (config('predmer.ai.use_queue', false)) {
            $dispatch->onQueue('default');
        } else {
            $dispatch->afterResponse();
        }

        return back()->with('success', 'AI obogaćivanje ponovo pokrenuto u pozadini.');
    }

    public function showDraft(Project $project, PredmerPrepareDraft $draft, PredmerDinamikaProposalService $proposal)
    {
        $this->authorizePredmerPrepare();
        abort_unless((int) $draft->project_id === (int) $project->id, 404);

        $matchedRows = $proposal->matchedRows($draft);
        $draft->loadMissing('sources');
        $meta = $draft->payload['meta'] ?? [];
        $grupeRadova = GrupaRadova::query()->orderBy('sifra')->orderBy('naziv')->get(['id', 'sifra', 'naziv']);
        $vrsteRadova = VrstaRadova::query()->orderBy('sifra')->orderBy('naziv')->get(['id', 'grupa_radova_id', 'sifra', 'naziv']);
        $pozicijeRadova = PozicijaRadova::query()->orderBy('sifra')->orderBy('naziv')->limit(3000)->get(['id', 'vrsta_radova_id', 'sifra', 'naziv']);
        $podpozicijeRadova = PodpozicijaRadova::query()->orderBy('sifra')->orderBy('naziv')->limit(3000)->get(['id', 'pozicija_radova_id', 'sifra', 'naziv']);

        return view('dinamika.predmer-prepare-draft', compact(
            'project',
            'draft',
            'matchedRows',
            'meta',
            'grupeRadova',
            'vrsteRadova',
            'pozicijeRadova',
            'podpozicijeRadova',
        ));
    }

    public function proposeDinamika(
        Request $request,
        Project $project,
        PredmerPrepareDraft $draft,
        PredmerDinamikaProposalService $proposal
    ) {
        $this->authorizePredmerPrepare();
        abort_unless((int) $draft->project_id === (int) $project->id, 404);

        $validated = $request->validate([
            'selected' => 'required|array|min:1',
            'selected.*' => 'integer',
            'rows' => 'nullable|array',
            'rows.*.tip_angazovanja' => 'nullable|in:rad,materijal,radimaterijal',
            'rows.*.match_action' => 'nullable|in:create,link,skip',
            'rows.*.match_dinamika_id' => 'nullable|integer',
            'rows.*.jedinica_mere' => 'nullable|string|max:50',
            'rows.*.kolicina' => 'nullable|string|max:64',
            'rows.*.napomene' => 'nullable|string|max:65000',
            'rows.*.opis_aktivnosti' => 'nullable|string|max:65000',
            'rows.*.grupa_radova_id' => 'nullable|integer|exists:grupa_radovas,id',
            'rows.*.vrsta_radova_id' => 'nullable|integer|exists:vrsta_radovas,id',
            'rows.*.pozicija_radova_id' => 'nullable|integer|exists:pozicija_radovas,id',
            'rows.*.podpozicija_radova_id' => 'nullable|integer|exists:podpozicija_radovas,id',
        ]);

        $overrides = [];
        foreach (($validated['rows'] ?? []) as $idx => $ov) {
            $kolicina = $ov['kolicina'] ?? null;
            if (is_string($kolicina)) {
                $kolicina = str_replace([' ', "\xc2\xa0"], '', $kolicina);
                $kolicina = str_replace(',', '.', $kolicina);
                $kolicina = is_numeric($kolicina) ? (float) $kolicina : null;
            }
            $overrides[(int) $idx] = array_filter([
                'tip_angazovanja' => $ov['tip_angazovanja'] ?? null,
                'match_action' => $ov['match_action'] ?? null,
                'match_dinamika_id' => $ov['match_dinamika_id'] ?? null,
                'jedinica_mere' => isset($ov['jedinica_mere']) ? trim((string) $ov['jedinica_mere']) : null,
                'kolicina' => $kolicina,
                'kolicina_final' => $kolicina,
                'napomene' => isset($ov['napomene']) ? trim((string) $ov['napomene']) : null,
                'opis_aktivnosti' => isset($ov['opis_aktivnosti']) ? trim((string) $ov['opis_aktivnosti']) : null,
                'grupa_radova_id' => isset($ov['grupa_radova_id']) && $ov['grupa_radova_id'] !== ''
                    ? (int) $ov['grupa_radova_id']
                    : null,
                'vrsta_radova_id' => isset($ov['vrsta_radova_id']) && $ov['vrsta_radova_id'] !== ''
                    ? (int) $ov['vrsta_radova_id']
                    : null,
                'pozicija_radova_id' => isset($ov['pozicija_radova_id']) && $ov['pozicija_radova_id'] !== ''
                    ? (int) $ov['pozicija_radova_id']
                    : null,
                'podpozicija_radova_id' => isset($ov['podpozicija_radova_id']) && $ov['podpozicija_radova_id'] !== ''
                    ? (int) $ov['podpozicija_radova_id']
                    : null,
            ], fn ($v) => $v !== null && $v !== '');
        }

        // Persist tip/action choices back onto draft rows for audit.
        $allRows = $draft->rows();
        foreach ($overrides as $idx => $ov) {
            if (! isset($allRows[$idx])) {
                continue;
            }
            $allRows[$idx] = array_merge($allRows[$idx], $ov);
        }
        $draft->setRows($allRows);
        $draft->save();
        $draft->syncNormalizedRowsFromPayload();

        try {
            $result = $proposal->propose($draft, $validated['selected'], $overrides);
        } catch (\Throwable $e) {
            Log::error('Predmer dinamika propose failed', [
                'draft_id' => $draft->id,
                'message' => $e->getMessage(),
            ]);

            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('dinamika.manage', ['project' => $project->id, 'verzija' => $result['verzija_br']])
            ->with('success', sprintf(
                'Predlog dinamike v%d: kreirano %d, povezano %d, preskočeno %d.',
                $result['verzija_br'],
                $result['created'],
                $result['linked'],
                $result['skipped']
            ));
    }

    private function authorizePredmerPrepare(): void
    {
        abort_unless(UserRoleAccess::canPreparePredmer(auth()->user()), 403);
    }

    /**
     * @param  array<string, mixed>  $b64Map
     * @return array<string, int>
     */
    private function decodeSheetGrupaMap(array $b64Map): array
    {
        $out = [];
        foreach ($b64Map as $b64 => $grupaId) {
            if ($grupaId === null || $grupaId === '') {
                continue;
            }
            $raw = strtr((string) $b64, '-_', '+/');
            $pad = strlen($raw) % 4;
            if ($pad > 0) {
                $raw .= str_repeat('=', 4 - $pad);
            }
            $key = base64_decode($raw, true);
            if ($key === false || $key === '' || ! str_contains($key, '::')) {
                continue;
            }
            $out[$key] = (int) $grupaId;
        }

        return $out;
    }

    private function storePreparedPayload(Project $project, string $documentType, array $payload, bool $continueDraft): PredmerPrepareDraft
    {
        $activeDraft = PredmerPrepareDraft::query()
            ->where('project_id', $project->id)
            ->where('document_type', $documentType)
            ->where('status', 'draft')
            ->latest('id')
            ->first();

        if ($continueDraft && $activeDraft) {
            $merged = $this->mergePreparedPayloads($activeDraft->payload ?? [], $payload);
            $activeDraft->payload = $merged;
            $activeDraft->user_id = auth()->id();
            $activeDraft->row_count = count($merged['rows'] ?? []);
            $activeDraft->save();
            $activeDraft->syncNormalizedRowsFromPayload();

            return $activeDraft->fresh();
        }

        $latestVersion = (int) (PredmerPrepareDraft::query()
            ->where('project_id', $project->id)
            ->where('document_type', $documentType)
            ->max('version_no') ?? 0);

        $draft = PredmerPrepareDraft::create([
            'project_id' => $project->id,
            'user_id' => auth()->id(),
            'document_type' => $documentType,
            'version_no' => $latestVersion + 1,
            'status' => 'draft',
            'row_count' => count($payload['rows'] ?? []),
            'payload' => $payload,
        ]);
        $draft->syncNormalizedRowsFromPayload();

        return $draft;
    }

    private function mergePreparedPayloads(array $existing, array $incoming): array
    {
        $existingRows = array_values($existing['rows'] ?? []);
        $incomingRows = array_values($incoming['rows'] ?? []);
        $mergedRows = array_merge($existingRows, $incomingRows);
        foreach ($mergedRows as $idx => &$row) {
            $row['_idx'] = $idx;
            $row['sort_index'] = $idx + 1;
        }
        unset($row);

        $existingMeta = (array) ($existing['meta'] ?? []);
        $incomingMeta = (array) ($incoming['meta'] ?? []);
        $mergedEntries = [];
        foreach (array_merge($existingMeta['loaded_sheet_entries'] ?? [], $incomingMeta['loaded_sheet_entries'] ?? []) as $entry) {
            $entryKey = (string) ($entry['key'] ?? '');
            if ($entryKey === '' || isset($mergedEntries[$entryKey])) {
                continue;
            }
            $mergedEntries[$entryKey] = $entry;
        }
        $loadedSheets = (array) ($existingMeta['loaded_sheets'] ?? []);
        foreach ((array) ($incomingMeta['loaded_sheets'] ?? []) as $sheet => $count) {
            $loadedSheets[$sheet] = ($loadedSheets[$sheet] ?? 0) + (int) $count;
        }

        $meta = array_merge($existingMeta, $incomingMeta, [
            'loaded_sheets' => $loadedSheets,
            'loaded_sheet_entries' => array_values($mergedEntries),
            'selected_sheets' => array_values(array_unique(array_merge(
                (array) ($existingMeta['selected_sheets'] ?? []),
                (array) ($incomingMeta['selected_sheets'] ?? [])
            ))),
            'row_count_sorted' => count($mergedRows),
            'updated_at_prepare' => now()->toIso8601String(),
        ]);

        return [
            'meta' => $meta,
            'rows' => $mergedRows,
            'warnings' => array_values(array_merge(
                (array) ($existing['warnings'] ?? []),
                (array) ($incoming['warnings'] ?? [])
            )),
        ];
    }
}
