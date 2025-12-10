<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailSignatureController extends Controller
{
    /**
     * Update the user's signature.
     */
    public function update(Request $request): RedirectResponse
    {
        // dd($request->user());
        $request->user()->update([
            'email_signature' => $request->email_signature,
        ]);

        return back()->with('status', 'signature-updated');
    }
}
