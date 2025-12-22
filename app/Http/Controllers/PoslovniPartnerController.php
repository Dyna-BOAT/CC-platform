<?php

namespace App\Http\Controllers;

use App\Models\PoslovniPartner;
use Illuminate\Http\Request;

class PoslovniPartnerController extends Controller
{
    public function panel(PoslovniPartner $partner)
    {
        // eager load sve što može biti potrebno
        $partner->load([
            'planUgovaranja',
            'ugovoriKooperant.planUgovaranja.project',
        ]);

        // ponude i statistika
        $ponudeStats = $partner->ponudeStatistika();
        $ugovoreniPeriod = $partner->ugovoreniPeriod();
        $ugovoriKooperanta = $partner->ugovoriKooperant()->with('planUgovaranja.project')->get();

        return view('partner.kartica', compact('partner', 'ponudeStats', 'ugovoreniPeriod', 'ugovoriKooperanta'));
    }
}
