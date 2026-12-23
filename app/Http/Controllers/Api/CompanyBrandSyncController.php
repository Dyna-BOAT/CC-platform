<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CompanyBrandService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyBrandSyncController extends Controller
{
    public function store(Request $request, CompanyBrandService $brands): JsonResponse
    {
        $expected = (string) config('company_brand.sync_token', '');
        $given = (string) $request->bearerToken();
        if ($expected === '' || ! hash_equals($expected, $given)) {
            abort(404);
        }

        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:120'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $brand = $brands->save($data['display_name'], $request->file('logo'));

        return response()->json([
            'ok' => true,
            'display_name' => $brand->display_name,
            'logo_url' => $brands->logoUrl(),
        ]);
    }
}
