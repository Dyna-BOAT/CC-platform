<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\PoslovniPartnerSubcategory;

class PartnerMetaController extends Controller
{
    public function index()
    {
        $subcategories = PoslovniPartnerSubcategory::orderBy('naziv')->get();
        return view('admin.partners.meta', compact('subcategories'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'naziv' => 'required|string|max:255',
            'opis' => 'nullable|string|max:1000',
        ]);

        PoslovniPartnerSubcategory::create(['naziv' => $data['naziv'], 'opis' => $data['opis'] ?? null]);

        return redirect()->route('admin.partners.meta.index')->with('status', 'Potkategorija dodata.');
    }

    public function destroy(Request $request)
    {
        $data = $request->validate([
            'id' => 'required|integer',
        ]);

        $deleted = (bool) PoslovniPartnerSubcategory::where('id', $data['id'])->delete();

        return redirect()->route('admin.partners.meta.index')->with('status', $deleted ? 'Potkategorija obrisana.' : 'Potkategorija nije pronađena.');
    }
}
