<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\ListaPonuda;
use App\Models\Project;
use App\Services\Finance\OdobrenaPonudaExtractException;
use App\Services\Predmer\OdobrenaPonudaPredmerKatService;
use Illuminate\Http\Request;

class OdobrenaPonudaPredmerKatController extends Controller
{
    public function show(
        Project $project,
        ListaPonuda $listaPonuda,
        OdobrenaPonudaPredmerKatService $service
    ) {
        $this->assertListaOnProject($project, $listaPonuda);

        $listaPonuda->load(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'poslovniPartner']);
        $doc = $service->resolveDokument($listaPonuda);
        $draft = $service->latestDraft($listaPonuda);
        $extractError = null;

        if ($draft) {
            $draft->load('draftRows');
            if ($draft->draftRows->isEmpty() && $draft->rows() !== []) {
                $draft->syncNormalizedRowsFromPayload();
                $draft->load('draftRows');
            }
        }

        if ((! $draft || $draft->draftRows->isEmpty()) && $doc) {
            try {
                $loaded = $service->loadFromExcel($project, $listaPonuda, $doc, auth()->id());
                $draft = $loaded['draft'];
                $draft->load('draftRows');
            } catch (OdobrenaPonudaExtractException $e) {
                $extractError = $e;
            }
        }

        $grupaId = (int) ($listaPonuda->grupa_radova_id ?? 0);
        $vrste = $grupaId > 0
            ? VrstaRadova::query()->where('grupa_radova_id', $grupaId)->orderBy('sifra')->orderBy('naziv')->get()
            : collect();
        $pozicije = $vrste->isNotEmpty()
            ? PozicijaRadova::query()->whereIn('vrsta_radova_id', $vrste->pluck('id'))->orderBy('sifra')->orderBy('naziv')->get()
            : collect();
        $podpozicije = $pozicije->isNotEmpty()
            ? PodpozicijaRadova::query()->whereIn('pozicija_radova_id', $pozicije->pluck('id'))->orderBy('sifra')->orderBy('naziv')->get()
            : collect();

        $rows = $draft?->draftRows ?? collect();

        return view('plan.ugovaranja.odobrena-ponuda-predmer-kategorije', [
            'project' => $project,
            'lista' => $listaPonuda,
            'doc' => $doc,
            'draft' => $draft,
            'rows' => $rows,
            'vrste' => $vrste,
            'pozicije' => $pozicije,
            'podpozicije' => $podpozicije,
            'extractError' => $extractError,
        ]);
    }

    public function reload(
        Project $project,
        ListaPonuda $listaPonuda,
        OdobrenaPonudaPredmerKatService $service
    ) {
        $this->assertListaOnProject($project, $listaPonuda);
        $doc = $service->resolveDokument($listaPonuda);
        abort_unless((bool) $doc, 422, 'Nema dokumenta odobrene ponude.');

        try {
            $loaded = $service->loadFromExcel($project, $listaPonuda, $doc, auth()->id());
        } catch (OdobrenaPonudaExtractException $e) {
            return redirect()
                ->route('plan.odobrena-ponuda.predmer-kategorije', [$project, $listaPonuda])
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('plan.odobrena-ponuda.predmer-kategorije', [$project, $listaPonuda])
            ->with('success', 'Učitano '.$loaded['extracted'].' pozicija iz Excela. Automatski povezano '.$loaded['linked'].'. Proveri i sačuvaj.');
    }

    public function save(
        Request $request,
        Project $project,
        ListaPonuda $listaPonuda,
        OdobrenaPonudaPredmerKatService $service
    ) {
        $this->assertListaOnProject($project, $listaPonuda);
        $draft = $service->latestDraft($listaPonuda);
        abort_unless((bool) $draft, 404);
        $draft->load('draftRows');

        $updates = $request->input('rows', []);
        $service->saveRowCategories($draft, is_array($updates) ? $updates : []);

        if ($request->boolean('confirm')) {
            $service->confirm($draft, auth()->id());

            return redirect()
                ->route('plan.odobrena-ponuda.predmer-kategorije', [$project, $listaPonuda])
                ->with('success', 'Povezivanje pozicija predmera sa kategorijama je sačuvano.');
        }

        return redirect()
            ->route('plan.odobrena-ponuda.predmer-kategorije', [$project, $listaPonuda])
            ->with('success', 'Kategorije stavki su sačuvane.');
    }

    private function assertListaOnProject(Project $project, ListaPonuda $lista): void
    {
        $onProject = (int) $lista->project_id === (int) $project->id;
        $onTender = $project->tender_id
            && (int) $lista->tender_id === (int) $project->tender_id;
        abort_unless($onProject || $onTender, 404);
    }
}
