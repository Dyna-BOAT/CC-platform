<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CompanyBrandService;
use Illuminate\Http\Request;

class CompanyBrandController extends Controller
{
    public function index(CompanyBrandService $brands)
    {
        return view('admin.company-brand.index', [
            'displayName' => $brands->displayName(),
            'logoUrl' => $brands->logoUrl(),
            'hasCustomLogo' => $brands->hasCustomLogo(),
        ]);
    }

    public function update(Request $request, CompanyBrandService $brands)
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $brands->save($data['display_name'], $request->file('logo'));

        return back()->with('success', 'Izgled firme je sačuvan.');
    }

    public function clearLogo(CompanyBrandService $brands)
    {
        $brands->clearLogo();

        return back()->with('success', 'Vraćen je podrazumevani logo.');
    }
}
