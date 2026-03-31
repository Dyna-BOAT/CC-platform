<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AccessRulesController extends Controller
{
    /**
     * Minimal index action so route:list reflection succeeds.
     */
    public function index(Request $request)
    {
        // Return a simple response — view may be added later.
        return response('Access rules index placeholder', 200);
    }
}
