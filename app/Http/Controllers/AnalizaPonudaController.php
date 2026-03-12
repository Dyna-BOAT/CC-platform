<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\AnalizaFile;
use App\Models\ListaPonuda;
use App\Models\PoslovniPartner;
use App\Models\Tender;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AnalizaPonudaController extends Controller
{
    public function pregledAnaliza(Request $request, $tenderId, $grupaRadova = null)
    {
        $podPozicija = PozicijaRadova::all();
        $poslovniPartneri = PoslovniPartner::all();
        $query = ListaPonuda::where('tender_id', $tenderId)
            ->with('project', 'poslovniPartner', 'user', 'planUgovaranja', 'documents', 'odobrioUser', 'analizaFiles', 'grupaRadova', 'vrstaRadova', 'pozicijaRadova')
            ->orderBy('created_at', 'desc');

        if ($request->has('grupa') && $request->grupa != '') {
            $query->where('grupa_radova_id', $request->grupa == 'null' ? null : $request->grupa);
        }

        $ponude = $query->paginate(10);
        $tender = Tender::find($tenderId);
        $grupeRadova = GrupaRadova::all();
        $vrstaRadova = VrstaRadova::all();
        $analizaFiles = AnalizaFile::where('tender_id', $tenderId)->get()->groupBy('grupa_radova_id');

        $planItems = \App\Models\PlanUgovaranja::whereHas('project', fn($q) => $q->where('tender_id', $tenderId))
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'dinamike.podpozicijaRadova'])
            ->get();

        return view('ponuda.analiza', compact('ponude', 'tender', 'poslovniPartneri', 'grupeRadova', 'vrstaRadova', 'analizaFiles', 'planItems'));
    }

    public function showUploadForm(Tender $tender, GrupaRadova $grupaRadova)
    {
        return view('ponuda.upload_analiza', compact('tender', 'grupaRadova'));
    }

    public function uploadAnaliza(Request $request, Tender $tender, $grupaId = null)
    {
        $request->validate([
            'analiza_files.*' => 'required|file',
        ]);

        $grupa = $grupaId ? GrupaRadova::find($grupaId) : null;

        $userId = Auth::id();
        $files = $request->file('analiza_files');
        $tenderStorage = new \App\Http\Adapter\TenderStorage();

        $uploadedFiles = $tenderStorage->uploadFilesToPonuda($files, 'Analiza');

        $ponudeIds = ListaPonuda::where('tender_id', $tender->id)
            ->when($grupa, fn($q) => $q->where('grupa_radova_id', $grupa->id), fn($q) => $q->whereNull('grupa_radova_id'))
            ->pluck('id');

        foreach ($uploadedFiles as $file) {
            $analizaFile = AnalizaFile::create([
                'filename' => $file['name'],
                'google_file_id' => $file['file_id'],
                'tender_id' => $tender->id,
                'grupa_radova_id' => $grupa ? $grupa->id : null,
            ]);
        }

        return back()->with('success', 'Analiza uploadovana i ponude povezane.');
    }

    public function odobriPonude(Request $request, Tender $tender, $grupaId = null)
    {
        $odobrenaDocumentId = $request->input('odobrena_document');
        if ($odobrenaDocumentId == 0) {
            $odobrenaDocumentId = null;
        }

        $plan = \App\Models\PlanUgovaranja::whereHas('project', fn($q) => $q->where('tender_id', $tender->id))
            ->where('grupa_radova_id', $grupaId == 0 ? null : $grupaId)
            ->first();

        if ($plan) {
            $plan->update(['odobrena_document_id' => $odobrenaDocumentId]);
        }

        $ponudeInGrupa = ListaPonuda::where('tender_id', $tender->id)
            ->where('grupa_radova_id', $grupaId == 0 ? null : $grupaId)
            ->pluck('id');

        ListaPonuda::whereIn('id', $ponudeInGrupa)->update(['finalna' => 'ne', 'odobrio_user_id' => null]);

        \App\Models\PonudaDokument::whereHas('ponuda', function($q) use ($tender, $grupaId) {
            $q->where('tender_id', $tender->id)
              ->where('grupa_radova_id', $grupaId == 0 ? null : $grupaId);
        })->update(['approved' => false]);

        if ($odobrenaDocumentId) {
            \App\Models\PonudaDokument::where('id', $odobrenaDocumentId)->update(['approved' => true]);
            $document = \App\Models\PonudaDokument::find($odobrenaDocumentId);
            if ($document) {
                ListaPonuda::where('id', $document->lista_ponuda_id)->update(['finalna' => 'yes', 'odobrio_user_id' => auth()->id()]);
            }
        }

        return back()->with('success', 'Ponude odobrene.');
    }

    public function linkAnalizaPonuda(Request $request, $tenderId, $grupaRadova = null)
    {
        $uracunatoIds = $request->input('uracunato_documents', []);
        $uracunatoIds = is_array($uracunatoIds) ? array_map('intval', $uracunatoIds) : [];

        $odobrenaDocumentId = $request->input('odobrena_document');
        if ($odobrenaDocumentId == 0 || $odobrenaDocumentId === '') {
            $odobrenaDocumentId = null;
        } else {
            $odobrenaDocumentId = (int) $odobrenaDocumentId;
        }

        $documentsInGrupa = \App\Models\PonudaDokument::whereHas('ponuda', function ($q) use ($tenderId, $grupaRadova) {
            $q->where('tender_id', $tenderId)
                ->where('grupa_radova_id', $grupaRadova == 0 ? null : $grupaRadova);
        })->pluck('id');

        \App\Models\PonudaDokument::whereIn('id', $documentsInGrupa)->update(['uracunato_u_izlaznu_ponudu' => false]);
        if (!empty($uracunatoIds)) {
            \App\Models\PonudaDokument::whereIn('id', $uracunatoIds)
                ->whereIn('id', $documentsInGrupa)
                ->update(['uracunato_u_izlaznu_ponudu' => true]);
        }

        if ($odobrenaDocumentId) {
            $ponudeInGrupa = ListaPonuda::where('tender_id', $tenderId)
                ->where('grupa_radova_id', $grupaRadova == 0 ? null : $grupaRadova)
                ->pluck('id');

            ListaPonuda::whereIn('id', $ponudeInGrupa)->update(['finalna' => 'ne', 'odobrio_user_id' => null]);
            \App\Models\PonudaDokument::whereHas('ponuda', function ($q) use ($tenderId, $grupaRadova) {
                $q->where('tender_id', $tenderId)
                    ->where('grupa_radova_id', $grupaRadova == 0 ? null : $grupaRadova);
            })->update(['approved' => false]);

            \App\Models\PonudaDokument::where('id', $odobrenaDocumentId)->update(['approved' => true]);
            $document = \App\Models\PonudaDokument::with('ponuda.poslovniPartner', 'ponuda.grupaRadova', 'ponuda.vrstaRadova', 'ponuda.pozicijaRadova')
                ->find($odobrenaDocumentId);

            if ($document) {
                ListaPonuda::where('id', $document->lista_ponuda_id)
                    ->update(['finalna' => 'yes', 'odobrio_user_id' => auth()->id()]);

                if ($document->saglasnost_google_file_id && $document->ponuda) {
                    $this->syncPlanUgovaranjaFromOdobrena($document, $tenderId);
                }
            }

            \App\Models\PlanUgovaranja::whereHas('project', fn($q) => $q->where('tender_id', $tenderId))
                ->where('grupa_radova_id', $grupaRadova == 0 ? null : $grupaRadova)
                ->update(['odobrena_document_id' => $odobrenaDocumentId]);
        }

        return back()->with('success', 'Uračunato i odobrenje sačuvani.');
    }

    public function updateKategorije(Request $request, $ponudaId)
    {
        $ponuda = ListaPonuda::findOrFail($ponudaId);

        $ponuda->grupa_radova_id = $request->input('grupa_radova_id') ?: null;
        $ponuda->save();

        $vrstaIds = array_filter($request->input('vrsta_radova_ids', []), fn($v) => !empty($v));
        $ponuda->vrstaRadova()->sync($vrstaIds);

        $pozicijaIds = array_filter($request->input('pozicija_radova_ids', []), fn($v) => !empty($v));
        $ponuda->pozicijaRadova()->sync($pozicijaIds);

        return back()->with('success', 'Kategorije radova ažurirane za ponudu.');
    }

    private function syncPlanUgovaranjaFromOdobrena(\App\Models\PonudaDokument $document, $tenderId)
    {
        $ponuda = $document->ponuda;
        $grupaId = $ponuda->grupa_radova_id;
        $grupa = $ponuda->grupaRadova;

        $project = \App\Models\Project::where('tender_id', $tenderId)->first();
        if (!$project) return;

        $partnerId = $ponuda->poslovni_partner_id;
        $partnerNaziv = $ponuda->poslovniPartner?->naziv
            ?? $ponuda->naziv_ponudjaca
            ?? $ponuda->poslovni_partner_name;

        $vrstaIds = $ponuda->vrstaRadova->pluck('id')->toArray();
        $pozicijaIds = $ponuda->pozicijaRadova->pluck('id')->toArray();

        $query = \App\Models\PlanUgovaranja::where('project_id', $project->id)
            ->where('grupa_radova_id', $grupaId);

        if (!empty($vrstaIds)) {
            $query->where(function ($q) use ($vrstaIds) {
                $q->whereIn('vrsta_radova_id', $vrstaIds)
                  ->orWhereNull('vrsta_radova_id');
            });
        }
        if (!empty($pozicijaIds)) {
            $query->where(function ($q) use ($pozicijaIds) {
                $q->whereIn('pozicija_radova_id', $pozicijaIds)
                  ->orWhereNull('pozicija_radova_id');
            });
        }

        $matchedPlans = $query->get();

        if ($matchedPlans->isNotEmpty()) {
            foreach ($matchedPlans as $plan) {
                $updateData = [
                    'status' => 'u_toku_ugovaranja',
                    'odobrena_document_id' => $document->id,
                ];
                if ($partnerId) {
                    $updateData['poslovni_partner_id'] = $partnerId;
                    $updateData['kooperant'] = $partnerNaziv;
                }
                $plan->update($updateData);
            }
        } else {
            $sifraUgovaranja = $grupa ? $grupa->sifra : null;
            if (!$sifraUgovaranja) return;

            \App\Models\PlanUgovaranja::create([
                'project_id' => $project->id,
                'user_id' => auth()->id(),
                'grupa_radova_id' => $grupaId,
                'vrsta_radova_id' => $vrstaIds[0] ?? null,
                'pozicija_radova_id' => $pozicijaIds[0] ?? null,
                'sifra_ugovaranja' => $sifraUgovaranja,
                'status' => 'u_toku_ugovaranja',
                'odobrena_document_id' => $document->id,
                'poslovni_partner_id' => $partnerId,
                'kooperant' => $partnerNaziv,
                'opis' => $grupa->naziv ?? '',
                'vrednost_radova' => $ponuda->vrednost_radova,
            ]);
        }
    }

    public function uploadSaglasnost(Request $request, $ponudaDokumentId)
    {
        $request->validate([
            'saglasnost_file' => 'required|file|max:51200',
        ]);

        $document = \App\Models\PonudaDokument::with('ponuda.poslovniPartner')->findOrFail($ponudaDokumentId);
        $tenderId = $document->ponuda->tender_id ?? null;
        if (!$tenderId) {
            return back()->with('error', 'Dokument nije povezan sa tenderom.');
        }

        $tenderStorage = new \App\Http\Adapter\TenderStorage();
        $file = $request->file('saglasnost_file');
        $uploaded = $tenderStorage->uploadFilesToPonuda([$file], 'Saglasnosti');

        if (empty($uploaded)) {
            return back()->with('error', 'Upload saglasnosti nije uspeo.');
        }

        $document->update([
            'saglasnost_google_file_id' => $uploaded[0]['file_id'],
            'saglasnost_filename' => $uploaded[0]['name'],
        ]);

        $document->load('ponuda.grupaRadova', 'ponuda.vrstaRadova', 'ponuda.pozicijaRadova');
        if ($document->approved && $document->ponuda) {
            $this->syncPlanUgovaranjaFromOdobrena($document, $tenderId);
        }

        return back()->with('success', 'Saglasnost uspešno uploadovana.');
    }
}
