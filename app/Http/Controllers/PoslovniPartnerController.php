<?php

namespace App\Http\Controllers;

use App\Models\PoslovniPartner;
use Illuminate\Http\Request;

class PoslovniPartnerController extends Controller
{
    public function panel(PoslovniPartner $partner)
    {
        // eager load šta god ti treba u panelu
        $partner->load([
            // 'kontakti',
            // 'tenderi',
            // 'ugovori',
            // 'ponude',
        ]);

        return view('poslovni-partner.panel', compact('partner'));
    }
}
