<?php

namespace App\Http\Controllers;

use App\Models\OsnovneVrsteRadova;
use Illuminate\Http\Request;

class NabavkeController extends Controller
{
    public function index()
    {
        return view('nabavke.index');
    }

    public function show($id)
    {
        return view('nabavke.show', compact('id'));
    }

    public function getOsnovnaVrstaRadova(Request $request)
    {
        // Ovdje možete implementirati logiku za dohvaćanje osnovnih vrsta radova
        $osnovneVrsteRadova = OsnovneVrsteRadova::where('naziv', 'like', '%' . $request->query('q') . '%')->get();
        return response()->json($osnovneVrsteRadova);
    }
}
