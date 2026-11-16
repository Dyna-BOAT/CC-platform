<?php

namespace App\Http\Controllers;

use App\Jobs\RunTenderDokumentacijaAnalizaJob;
use App\Models\Tender;
use App\Models\TenderDokumentacijaAnaliza;
use App\Models\TenderDokumentacijaAnalizaChecklistItem;
use App\Models\TenderDokumentacijaAnalizaComment;
use App\Services\Tender\TenderDokumentacijaAnalizaService;
use App\Support\TenderTeamAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TenderDokumentacijaAnalizaController extends Controller
{
    public function __construct(
        private readonly TenderDokumentacijaAnalizaService $service,
    ) {}

    public function show(Request $request, Tender $tender): View
    {
        $this->authorizeDocs($request, $tender);
        $hideCommercialData = TenderTeamAccess::hasDocumentationOnlyAccess($request->user(), $tender);

        $documents = [];
        $driveError = null;
        try {
            $documents = $this->service->listDriveDocuments($tender);
            if ($hideCommercialData) {
                $documents = $this->withoutOutgoingOffers($documents);
            }
        } catch (\Throwable $e) {
            $driveError = $e->getMessage();
        }

        $latest = TenderDokumentacijaAnaliza::query()
            ->where('tender_id', $tender->id)
            ->with(['findings', 'checklistItems', 'comments.user'])
            ->latest('id')
            ->first();

        $history = TenderDokumentacijaAnaliza::query()
            ->where('tender_id', $tender->id)
            ->latest('id')
            ->limit(10)
            ->get(['id', 'status', 'created_at', 'finished_at']);

        return view('tenders.analiza-dokumentacije', [
            'tender' => $tender,
            'documents' => $documents,
            'driveError' => $driveError,
            'latest' => $latest,
            'history' => $history,
            'rootPath' => $this->service->tenderRootPath($tender),
            'hideCommercialData' => $hideCommercialData,
            'visibleSelectedSources' => $this->visibleSelectedSources($latest, $hideCommercialData),
            'canRetryLatest' => $latest !== null
                && ! ($hideCommercialData && $this->containsOutgoingOfferSource($latest)),
        ]);
    }

    public function listSheets(Request $request, Tender $tender): JsonResponse
    {
        $this->authorizeDocs($request, $tender);

        $path = trim((string) $request->query('path', ''));
        if ($path === '') {
            return response()->json(['ok' => false, 'error' => 'Nedostaje path.'], 422);
        }

        // Path mora biti unutar tender foldera
        $root = $this->service->tenderRootPath($tender);
        if (! str_starts_with($path, $root)) {
            return response()->json(['ok' => false, 'error' => 'Nedozvoljena putanja.'], 403);
        }
        if (
            TenderTeamAccess::hasDocumentationOnlyAccess($request->user(), $tender)
            && $this->isOutgoingOfferPath($path)
        ) {
            return response()->json(['ok' => false, 'error' => 'Nemate pristup izlaznim ponudama.'], 403);
        }

        try {
            $sheets = $this->service->listExcelSheets($path);

            return response()->json(['ok' => true, 'sheets' => $sheets]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 500);
        }
    }

    public function run(Request $request, Tender $tender): RedirectResponse
    {
        $this->authorizeDocs($request, $tender);

        $data = $request->validate([
            'files' => ['required', 'array', 'min:1'],
            'files.*.path' => ['required', 'string'],
            'files.*.name' => ['nullable', 'string'],
            'files.*.sheets' => ['nullable', 'array'],
            'files.*.sheets.*' => ['string'],
        ]);

        $root = $this->service->tenderRootPath($tender);
        foreach ($data['files'] as $file) {
            if (! str_starts_with($file['path'], $root)) {
                return back()->with('error', 'Nedozvoljena putanja fajla: '.$file['path']);
            }
            abort_if(
                TenderTeamAccess::hasDocumentationOnlyAccess($request->user(), $tender)
                    && $this->isOutgoingOfferPath($file['path']),
                403,
                'Nemate pristup izlaznim ponudama.'
            );
        }

        try {
            $analiza = $this->service->createAnaliza($tender, $request->user(), $data['files']);
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->dispatchAnalizaJob($analiza->id);

        return redirect()
            ->route('tenders.analiza-dokumentacije.show', [$tender, $analiza])
            ->with('success', 'Analiza #'.$analiza->id.' je pokrenuta. Osveži stranicu za napredak (Kontekst → Sporno).');
    }

    public function retry(Request $request, Tender $tender, TenderDokumentacijaAnaliza $analiza): RedirectResponse
    {
        $this->authorizeDocs($request, $tender);
        abort_unless((int) $analiza->tender_id === (int) $tender->id, 404);
        abort_if(
            TenderTeamAccess::hasDocumentationOnlyAccess($request->user(), $tender)
                && $this->containsOutgoingOfferSource($analiza),
            403,
            'Nemate pristup izlaznim ponudama.'
        );

        if ($analiza->status === TenderDokumentacijaAnaliza::STATUS_PROCESSING) {
            return back()->with('error', 'Analiza je već u toku.');
        }

        $analiza->update([
            'status' => TenderDokumentacijaAnaliza::STATUS_QUEUED,
            'error_message' => null,
            'finished_at' => null,
        ]);

        $this->dispatchAnalizaJob($analiza->id);

        return redirect()
            ->route('tenders.analiza-dokumentacije.show', [$tender, $analiza])
            ->with('success', 'Analiza #'.$analiza->id.' ponovo pokrenuta.');
    }

    private function dispatchAnalizaJob(int $analizaId): void
    {
        // Radi i bez queue:work — posle HTTP odgovora u istom procesu
        dispatch(function () use ($analizaId) {
            (new RunTenderDokumentacijaAnalizaJob($analizaId))->handle();
        })->afterResponse();
    }

    public function showAnaliza(Request $request, Tender $tender, TenderDokumentacijaAnaliza $analiza): View|RedirectResponse
    {
        $this->authorizeDocs($request, $tender);
        abort_unless((int) $analiza->tender_id === (int) $tender->id, 404);
        $hideCommercialData = TenderTeamAccess::hasDocumentationOnlyAccess($request->user(), $tender);

        $analiza->load(['findings', 'checklistItems', 'comments.user']);

        $documents = [];
        $driveError = null;
        try {
            $documents = $this->service->listDriveDocuments($tender);
            if ($hideCommercialData) {
                $documents = $this->withoutOutgoingOffers($documents);
            }
        } catch (\Throwable $e) {
            $driveError = $e->getMessage();
        }

        $history = TenderDokumentacijaAnaliza::query()
            ->where('tender_id', $tender->id)
            ->latest('id')
            ->limit(10)
            ->get(['id', 'status', 'created_at', 'finished_at']);

        return view('tenders.analiza-dokumentacije', [
            'tender' => $tender,
            'documents' => $documents,
            'driveError' => $driveError,
            'latest' => $analiza,
            'history' => $history,
            'rootPath' => $this->service->tenderRootPath($tender),
            'hideCommercialData' => $hideCommercialData,
            'visibleSelectedSources' => $this->visibleSelectedSources($analiza, $hideCommercialData),
            'canRetryLatest' => ! ($hideCommercialData && $this->containsOutgoingOfferSource($analiza)),
        ]);
    }

    public function storeComment(
        Request $request,
        Tender $tender,
        TenderDokumentacijaAnaliza $analiza
    ): RedirectResponse {
        $this->authorizeDocs($request, $tender);
        abort_unless((int) $analiza->tender_id === (int) $tender->id, 404);

        $data = $request->validate([
            'source_path' => ['required', 'string', 'max:1000'],
            'body' => ['required', 'string', 'max:5000'],
        ]);
        $allowedPaths = collect($analiza->selected_sources ?? [])
            ->pluck('path')
            ->filter()
            ->map(fn ($path) => trim((string) $path))
            ->all();
        abort_unless(in_array(trim($data['source_path']), $allowedPaths, true), 422, 'Dokument nije deo ove analize.');
        abort_if(
            TenderTeamAccess::hasDocumentationOnlyAccess($request->user(), $tender)
                && $this->isOutgoingOfferPath($data['source_path']),
            403,
            'Nemate pristup izlaznim ponudama.'
        );

        TenderDokumentacijaAnalizaComment::create([
            'analiza_id' => $analiza->id,
            'source_path' => trim($data['source_path']),
            'user_id' => $request->user()->id,
            'body' => trim($data['body']),
        ]);

        return back()->with('success', 'Komentar dokumenta je sačuvan.');
    }

    public function toggleChecklist(Request $request, Tender $tender, TenderDokumentacijaAnalizaChecklistItem $item): RedirectResponse
    {
        $this->authorizeDocs($request, $tender);

        $item->load('analiza');
        abort_unless($item->analiza && (int) $item->analiza->tender_id === (int) $tender->id, 404);

        $checked = ! $item->is_checked;
        $item->update([
            'is_checked' => $checked,
            'checked_by' => $checked ? $request->user()->id : null,
            'checked_at' => $checked ? now() : null,
        ]);

        return back()->with('success', $checked ? 'Stavka označena.' : 'Oznaka skinuta.');
    }

    private function authorizeDocs(Request $request, Tender $tender): void
    {
        $user = $request->user();
        abort_unless(
            TenderTeamAccess::canReviewIncomingDocumentation($user, $tender),
            403,
            'Nemate pristup analizi dokumentacije ovog tendera.'
        );
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     * @return list<array<string, mixed>>
     */
    private function withoutOutgoingOffers(array $documents): array
    {
        return array_values(array_filter(
            $documents,
            fn (array $document): bool => ! $this->isOutgoingOfferPath((string) ($document['path'] ?? ''))
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function visibleSelectedSources(?TenderDokumentacijaAnaliza $analiza, bool $hideCommercialData): array
    {
        $sources = is_array($analiza?->selected_sources) ? $analiza->selected_sources : [];

        if (! $hideCommercialData) {
            return $sources;
        }

        return array_values(array_filter(
            $sources,
            fn ($source): bool => is_array($source)
                && ! $this->isOutgoingOfferPath((string) ($source['path'] ?? ''))
        ));
    }

    private function containsOutgoingOfferSource(TenderDokumentacijaAnaliza $analiza): bool
    {
        return collect($analiza->selected_sources ?? [])->contains(
            fn ($source): bool => is_array($source)
                && $this->isOutgoingOfferPath((string) ($source['path'] ?? ''))
        );
    }

    private function isOutgoingOfferPath(string $path): bool
    {
        return preg_match('~(?:^|/)Tenderske\s+Ponude(?:/|$)~iu', str_replace('\\', '/', $path)) === 1;
    }
}
