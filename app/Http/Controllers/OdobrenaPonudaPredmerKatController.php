<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use App\Models\Project;
use App\Services\Finance\OdobrenaPonudaExtractException;
use App\Services\Predmer\OdobrenaPonudaPredmerKatService;
use Illuminate\Http\Request;

class OdobrenaPonudaPredmerKatController extends Controller
{
    public function show(
        Request $request,
        Project $project,
        ListaPonuda $listaPonuda,
        OdobrenaPonudaPredmerKatService $service
    ) {
        $data = $this->pageData($request, $project, $listaPonuda, $service);

        if ($request->boolean('fragment') || $request->ajax()) {
            $data['embed'] = true;
            $data['returnUrl'] = $this->safeReturnUrl($request) ?? url()->previous();

            return view('plan.ugovaranja.partials.predmer-kategorije-body', $data);
        }

        return view('plan.ugovaranja.odobrena-ponuda-predmer-kategorije', $data);
    }

    public function reload(
        Request $request,
        Project $project,
        ListaPonuda $listaPonuda,
        OdobrenaPonudaPredmerKatService $service
    ) {
        $this->assertListaOnProject($project, $listaPonuda);
        $doc = $service->resolveDokument($listaPonuda, $this->preferredDokument($request));
        abort_unless((bool) $doc, 422, 'Nema dokumenta odobrene ponude.');

        try {
            $loaded = $service->loadFromExcel($project, $listaPonuda, $doc, auth()->id());
        } catch (OdobrenaPonudaExtractException $e) {
            return $this->redirectAfter($request, $project, $listaPonuda, 'error', $e->getMessage());
        }

        return $this->redirectAfter(
            $request,
            $project,
            $listaPonuda,
            'success',
            'Učitano '.$loaded['extracted'].' pozicija iz Excela. Automatski povezano '.$loaded['linked'].'. Proveri i sačuvaj.'
        );
    }

    public function save(
        Request $request,
        Project $project,
        ListaPonuda $listaPonuda,
        OdobrenaPonudaPredmerKatService $service
    ) {
        $this->assertListaOnProject($project, $listaPonuda);
        $doc = $service->resolveDokument($listaPonuda, $this->preferredDokument($request));
        $draft = $service->latestDraft($listaPonuda, $doc);
        abort_unless((bool) $draft, 404);
        $draft->load('draftRows');

        $updates = $request->input('rows', []);
        $service->saveRowCategories($draft, is_array($updates) ? $updates : []);

        if ($request->boolean('confirm')) {
            $service->confirm($draft, auth()->id());

            return $this->redirectAfter(
                $request,
                $project,
                $listaPonuda,
                'success',
                'Povezivanje pozicija predmera sa kategorijama je sačuvano.'
            );
        }

        return $this->redirectAfter(
            $request,
            $project,
            $listaPonuda,
            'success',
            'Kategorije stavki su sačuvane.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function pageData(
        Request $request,
        Project $project,
        ListaPonuda $listaPonuda,
        OdobrenaPonudaPredmerKatService $service
    ): array {
        $this->assertListaOnProject($project, $listaPonuda);

        $listaPonuda->load(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'poslovniPartner']);
        $doc = $service->resolveDokument($listaPonuda, $this->preferredDokument($request));
        $draft = $service->latestDraft($listaPonuda, $doc);
        $extractError = null;

        if ($draft) {
            $draft->load('draftRows');
            if ($draft->draftRows->isEmpty() && $draft->rows() !== []) {
                $draft->syncNormalizedRowsFromPayload();
                $draft->load('draftRows');
            }
        }

        $meta = $draft?->meta() ?? [];
        $usable = $draft?->draftRows
            ? $draft->draftRows->filter(function ($r) {
                return trim((string) ($r->sifra ?: $r->pozicija_predmera ?: '')) !== ''
                    || trim((string) ($r->opis_aktivnosti ?? '')) !== '';
            })->count()
            : 0;
        $oldStyle = $draft && empty($meta['method']);
        $needsExcel = $doc && (! $draft || $draft->draftRows->isEmpty() || $usable === 0 || $oldStyle);

        if ($needsExcel) {
            try {
                $loaded = $service->loadFromExcel($project, $listaPonuda, $doc, auth()->id());
                $draft = $loaded['draft'];
                $draft->load('draftRows');
            } catch (OdobrenaPonudaExtractException $e) {
                $extractError = $e;
            }
        }

        $rows = $draft?->draftRows ?? collect();
        $grupaIds = collect([$listaPonuda->grupa_radova_id])
            ->merge($rows->pluck('grupa_radova_id'))
            ->filter()
            ->unique()
            ->values();
        $vrste = $grupaIds->isNotEmpty()
            ? VrstaRadova::query()->whereIn('grupa_radova_id', $grupaIds)->orderBy('sifra')->orderBy('naziv')->get()
            : collect();
        $pozicije = $vrste->isNotEmpty()
            ? PozicijaRadova::query()->whereIn('vrsta_radova_id', $vrste->pluck('id'))->orderBy('sifra')->orderBy('naziv')->get()
            : collect();
        $podpozicije = $pozicije->isNotEmpty()
            ? PodpozicijaRadova::query()->whereIn('pozicija_radova_id', $pozicije->pluck('id'))->orderBy('sifra')->orderBy('naziv')->get()
            : collect();

        return [
            'project' => $project,
            'lista' => $listaPonuda,
            'doc' => $doc,
            'draft' => $draft,
            'rows' => $rows,
            'grupeRadova' => GrupaRadova::query()->orderBy('sifra')->orderBy('naziv')->get(),
            'vrste' => $vrste,
            'pozicije' => $pozicije,
            'podpozicije' => $podpozicije,
            'extractError' => $extractError,
        ];
    }

    private function preferredDokument(Request $request): ?PonudaDokument
    {
        $dokumentId = (int) $request->input('dokument', 0);
        if ($dokumentId <= 0) {
            return null;
        }

        return PonudaDokument::query()->find($dokumentId);
    }

    private function redirectAfter(
        Request $request,
        Project $project,
        ListaPonuda $listaPonuda,
        string $flashKey,
        string $message
    ) {
        $return = $this->safeReturnUrl($request);
        if ($return) {
            return redirect()->to($return)->with($flashKey, $message);
        }

        $params = [$project, $listaPonuda];
        $dokumentId = (int) $request->input('dokument', 0);
        $url = route('plan.odobrena-ponuda.predmer-kategorije', $params);
        if ($dokumentId > 0) {
            $url .= (str_contains($url, '?') ? '&' : '?').'dokument='.$dokumentId;
        }

        return redirect()->to($url)->with($flashKey, $message);
    }

    private function safeReturnUrl(Request $request): ?string
    {
        $return = trim((string) $request->input('return_url', ''));
        if ($return === '' || ! str_starts_with($return, '/') || str_starts_with($return, '//')) {
            return null;
        }

        return $return;
    }

    private function assertListaOnProject(Project $project, ListaPonuda $lista): void
    {
        $onProject = (int) $lista->project_id === (int) $project->id;
        $onTender = $project->tender_id
            && (int) $lista->tender_id === (int) $project->tender_id;
        abort_unless($onProject || $onTender, 404);
    }
}
