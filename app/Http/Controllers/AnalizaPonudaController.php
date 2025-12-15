<?php

namespace App\Http\Controllers;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\ListaPonuda;
use App\Models\PoslovniPartner;
use App\Models\Tender;
use Illuminate\Http\Request;

class AnalizaPonudaController extends Controller
{
    public function pregledAnaliza(Request $request, $tenderId, $grupaRadova = null)
    {
        $podPozicija = PozicijaRadova::all();
        // dd($podPozicija);
        $poslovniPartneri = PoslovniPartner::all();
        // dd($poslovniPartneri);
        $ponude = ListaPonuda::where('tender_id', $tenderId)
            ->with('project', 'poslovniPartner', 'user', 'planUgovaranja', 'documents')
            // ->with('project', 'poslovniPartner', 'user', 'planUgovaranja', 'evoluacije', 'dinamikaIzvodjenja')
            ->orderBy('created_at', 'desc') // sortiranje od najnovijih
            ->paginate(10);
        $tender = Tender::find($tenderId);
        $grupeRadova = GrupaRadova::all();
        $vrstaRadova = VrstaRadova::all();       
        // $ponude = ListaPonuda::all();
        // dd($ponude);
        return view('ponuda.analiza', compact('ponude', 'tender', 'poslovniPartneri', 'grupeRadova', 'vrstaRadova'));
    }
    public function showUploadForm(Tender $tender, GrupaRadova $grupaRadova)
    {
        return view('ponuda.upload_analiza', compact('tender', 'grupaRadova'));
    }

    public function uploadAnaliza(Request $request, Tender $tender, GrupaRadova $grupa)
    {
        $request->validate([
            'analiza_files.*' => 'required|file',
        ]);

        $ponudeIds = $request->input('ponude_ids', []);

        // foreach ($request->file('analiza_files') as $file) {
        //     $uploadedFile = AnalizaFile::create([
        //         'filename' => $file->getClientOriginalName(),
        //         'tender_id' => $tender->id,
        //         'grupa_radova_id' => $grupa->id,
        //     ]);

        //     $uploadedFile->ponude()->sync($ponudeIds);
        // }

        return back()->with('success', 'Analiza uploadovana i ponude povezane.');
    }

    public function odobriPonude(Request $request, Tender $tender, GrupaRadova $grupa)
    {
        $odobrenePonude = $request->input('odobrene_ponude', []);

        // Reset svih ponuda u grupi
        ListaPonuda::whereIn('id', $grupa->ponude->pluck('id'))->update(['finalna' => null]);

        // Set odobrene
        ListaPonuda::whereIn('id', $odobrenePonude)->update(['finalna' => 'da']);

        return back()->with('success', 'Ponude odobrene.');
    }
}
