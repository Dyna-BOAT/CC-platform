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
        $ponude = ListaPonuda::where('tender_id', $tenderId)
            ->with('project', 'poslovniPartner', 'user', 'planUgovaranja', 'documents', 'odobrioUser')
            // ->with('project', 'poslovniPartner', 'user', 'planUgovaranja', 'evoluacije', 'dinamikaIzvodjenja')
            ->orderBy('created_at', 'desc') // sortiranje od najnovijih
            ->paginate(10);
        $tender = Tender::find($tenderId);
        $grupeRadova = GrupaRadova::all();
        $vrstaRadova = VrstaRadova::all();       
        $analizaFiles = \App\Models\AnalizaFile::where('tender_id', $tenderId)->get()->groupBy('grupa_radova_id');
        // $ponude = ListaPonuda::all();
        // dd($ponude);
        return view('ponuda.analiza', compact('ponude', 'tender', 'poslovniPartneri', 'grupeRadova', 'vrstaRadova', 'analizaFiles'));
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

            $analizaFile->ponude()->sync($ponudeIds);
        }

        return back()->with('success', 'Analiza uploadovana i ponude povezane.');
    }

    public function odobriPonude(Request $request, Tender $tender, $grupaId = null)
    {
        $odobrenePonude = $request->input('odobrene_ponude') ? [$request->input('odobrene_ponude')] : [];

        if (!empty($odobrenePonude) && !empty($odobrenePonude[0])) {
            $selectedPonuda = ListaPonuda::find($odobrenePonude[0]);
            $partnerId = $selectedPonuda->poslovni_partner_id;

            // Reset svih ponuda u tenderu
            ListaPonuda::where('tender_id', $tender->id)->update(['finalna' => 'ne', 'odobrio_user_id' => null]);

            // Set odobrene za partnera
            ListaPonuda::where('tender_id', $tender->id)->where('poslovni_partner_id', $partnerId)->update(['finalna' => 'yes', 'odobrio_user_id' => auth()->id()]);
        } else {
            // Reset svih ponuda u tenderu
            ListaPonuda::where('tender_id', $tender->id)->update(['finalna' => 'ne', 'odobrio_user_id' => null]);
        }

        return back()->with('success', 'Ponude odobrene.');
    }
}
