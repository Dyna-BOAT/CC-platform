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
            'email_signature' => 'nullable|string|max:5000',
        ]);

        $request->user()->update([
            'email_greeting' => $data['email_greeting'] ?? null,
            'email_signature' => $data['email_signature'] ?? null,
        ]);

        return back()->with('status', 'signature-updated');
    }
}
