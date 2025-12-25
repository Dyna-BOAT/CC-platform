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
        // dd($podPozicija);
        $poslovniPartneri = PoslovniPartner::all();
        // dd($poslovniPartneri);
        $query = ListaPonuda::where('tender_id', $tenderId)
            ->with('project', 'poslovniPartner', 'user', 'planUgovaranja', 'documents', 'odobrioUser', 'analizaFiles')
            // ->with('project', 'poslovniPartner', 'user', 'planUgovaranja', 'evoluacije', 'dinamikaIzvodjenja')
            ->orderBy('created_at', 'desc'); // sortiranje od najnovijih

        if ($request->has('grupa') && $request->grupa != '') {
            $query->where('grupa_radova_id', $request->grupa == 'null' ? null : $request->grupa);
        }

        $ponude = $query->paginate(10);
        $tender = Tender::find($tenderId);
        $grupeRadova = GrupaRadova::all();
        $vrstaRadova = VrstaRadova::all();       
        $analizaFiles = \App\Models\AnalizaFile::where('tender_id', $tenderId)->get()->groupBy('grupa_radova_id');
        $planItems = \App\Models\PlanUgovaranja::whereHas('project', fn($q) => $q->where('tender_id', $tenderId))->get();
        // $ponude = ListaPonuda::all();
        // dd($ponude);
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

            // Removed sync to ponude, will be done via linkAnalizaPonuda
        }

        return back()->with('success', 'Analiza uploadovana i ponude povezane.');
    }

    public function odobriPonude(Request $request, Tender $tender, $grupaId = null)
    {
        $odobrenaDocumentId = $request->input('odobrena_document');
        if ($odobrenaDocumentId == 0) {
            $odobrenaDocumentId = null;
        }

        // Find the plan for the grupa
        $plan = \App\Models\PlanUgovaranja::whereHas('project', fn($q) => $q->where('tender_id', $tender->id))
            ->where('grupa_radova_id', $grupaId == 0 ? null : $grupaId)
            ->first();

        if ($plan) {
            $plan->update(['odobrena_document_id' => $odobrenaDocumentId]);
        }

        // Reset finalna for ponude in the grupa
        $ponudeInGrupa = ListaPonuda::where('tender_id', $tender->id)
            ->where('grupa_radova_id', $grupaId == 0 ? null : $grupaId)
            ->pluck('id');

        ListaPonuda::whereIn('id', $ponudeInGrupa)->update(['finalna' => 'ne', 'odobrio_user_id' => null]);

        // Reset approved for documents in the grupa
        \App\Models\PonudaDokument::whereHas('ponuda', function($q) use ($tender, $grupaId) {
            $q->where('tender_id', $tender->id)
              ->where('grupa_radova_id', $grupaId == 0 ? null : $grupaId);
        })->update(['approved' => false]);

        // Set approved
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
        $documentIds = $request->input('analiza_files', []);
        $odobrenaDocumentId = $request->input('odobrena_document');
        if ($odobrenaDocumentId == 0) {
            $odobrenaDocumentId = null;
        }

        // Link analiza to ponude
        $ponudeIds = \App\Models\PonudaDokument::whereIn('id', $documentIds)->pluck('lista_ponuda_id')->unique();
        $analizaFiles = AnalizaFile::where('tender_id', $tenderId)
            ->when($grupaRadova, fn($q) => $q->where('grupa_radova_id', $grupaRadova), fn($q) => $q->whereNull('grupa_radova_id'))
            ->get();
        foreach ($analizaFiles as $analizaFile) {
            $analizaFile->ponude()->sync($ponudeIds);
        }

        // Handle odobrenje
        if ($odobrenaDocumentId) {
            // Find the plan for the grupa
            $plan = \App\Models\PlanUgovaranja::whereHas('project', fn($q) => $q->where('tender_id', $tenderId))
                ->where('grupa_radova_id', $grupaRadova == 0 ? null : $grupaRadova)
                ->first();

            if ($plan) {
                $plan->update(['odobrena_document_id' => $odobrenaDocumentId]);
            }

            // Reset finalna for ponude in the grupa
            $ponudeInGrupa = ListaPonuda::where('tender_id', $tenderId)
                ->where('grupa_radova_id', $grupaRadova == 0 ? null : $grupaRadova)
                ->pluck('id');

            ListaPonuda::whereIn('id', $ponudeInGrupa)->update(['finalna' => 'ne', 'odobrio_user_id' => null]);

            // Reset approved for documents in the grupa
            \App\Models\PonudaDokument::whereHas('ponuda', function($q) use ($tenderId, $grupaRadova) {
                $q->where('tender_id', $tenderId)
                  ->where('grupa_radova_id', $grupaRadova == 0 ? null : $grupaRadova);
            })->update(['approved' => false]);

            // Set approved
            \App\Models\PonudaDokument::where('id', $odobrenaDocumentId)->update(['approved' => true]);
            $document = \App\Models\PonudaDokument::find($odobrenaDocumentId);
            if ($document) {
                ListaPonuda::where('id', $document->lista_ponuda_id)->update(['finalna' => 'yes', 'odobrio_user_id' => auth()->id()]);
            }
        }

        return back()->with('success', 'Analiza i odobrenje sačuvani.');
    }
}
