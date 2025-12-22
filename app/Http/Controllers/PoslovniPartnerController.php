<?php

namespace App\Http\Controllers;

use App\Models\PoslovniPartner;
use Illuminate\Http\Request;

class PoslovniPartnerController extends Controller
{
    public function panel(PoslovniPartner $partner)
    {

        // $partner->load([
        //     'ugovoriInvestitora.project',
        //     'planUgovaranja.project',
        //     'planUgovaranja.planNabavke',
        // ]);

        $partner->load([
            'ugovoriKooperant.planUgovaranja',
            'ponudeKooperant'
        ]);

        return view('partner.kartica', compact('partner'));
    }
}
