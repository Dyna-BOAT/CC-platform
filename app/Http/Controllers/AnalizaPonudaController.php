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

    public function uploadAnaliza(Request $request, Tender $tender, GrupaRadova $grupaRadova)
    {
        $request->validate([
            'analiza_files.*' => 'required|file|mimes:pdf,xlsx,docx',
        ]);

        foreach ($request->file('analiza_files') as $file) {
            $filename = $file->getClientOriginalName();
            $path = $file->store('analize', 'public');

            // Primer modela ListaAnalizaFajlova, povezan sa ponudom i grupom radova
            \App\Models\ListaAnalizaFajlova::create([
                'tender_id' => $tender->id,
                'grupa_radova_id' => $grupaRadova->id,
                'filename' => $filename,
                'path' => $path,
                'uploaded_by' => auth()->id(),
            ]);
        }

        return redirect()->route('analiza.ponuda', ['tender' => $tender->id, 'grupaRadova' => $grupaRadova->id])
            ->with('success', 'Fajlovi analize uspešno uploadovani.');
    }
}
