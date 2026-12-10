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
        $data = $request->validate([
            'email_greeting' => 'nullable|string|max:255',
            'signature_phone' => 'nullable|string|max:80',
            'signature_titula' => 'nullable|string|max:255',
            'signature_address' => 'nullable|string|max:500',
        ]);

        $request->user()->update([
            'email_greeting' => $data['email_greeting'] ?? null,
            'signature_phone' => $data['signature_phone'] ?? null,
            'signature_titula' => $data['signature_titula'] ?? null,
            'signature_address' => $data['signature_address'] ?? null,
        ]);

        return back()->with('status', 'signature-updated');
    }
}
