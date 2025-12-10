<?php
namespace App\Http\Controllers;
use App\Imports\KontosImport;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class KontoController extends Controller
{
  public function importForm()
    {
        return view('kontos.import');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,csv',
        ]);

        Excel::import(new KontosImport, $request->file('file'));

        return redirect()->back()->with('success', 'Podaci uspešno importovani!');
    }
}