<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Google\Client;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class GoogleOAuthController extends Controller
{
    protected function createClient()
    {
        $client = new Client();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setRedirectUri(config('services.google.redirect'));
        $client->addScope('https://www.googleapis.com/auth/gmail.send');
        $client->setAccessType('offline');
        $client->setPrompt('consent');

        // dd($client);

        return $client;
    }

    public function redirect()
    {
        $client = $this->createClient();
        $url = $client->createAuthUrl();
        return redirect()->away($url);
    }

    public function callback(Request $request)
    {
        $client = $this->createClient();
        $token = $client->fetchAccessTokenWithAuthCode($request->get('code'));

        if (isset($token['error'])) {
            return redirect()->back()->with('error', $token['error_description'] ?? $token['error']);
        }

        $user = Auth::user();
        if (!empty($token['google_refresh_token'])) {
            $user->google_refresh_token = $token['google_refresh_token'];
        }
        $user->google_access_token = $token['google_access_token'] ?? null;
        $user->google_refresh_token = $token['google_refresh_token'] ?? $user->google_refresh_token;
        if (isset($token['google_token_expires_in'])) {
            $user->google_token_expires_at = now()->addSeconds($token['google_token_expires_in']);
        }
        $user->save();

        return redirect()->back()->with('success', 'Google nalog povezan. Sada možete slati mejlove.');
    }
    // protected function createClient()
    // {
    //     $client = new Client();
    //     $client->setClientId(config('services.google.client_id') ?: env('GOOGLE_CLIENT_ID'));
    //     $client->setClientSecret(config('services.google.client_secret') ?: env('GOOGLE_CLIENT_SECRET'));
    //     $client->setRedirectUri(env('GOOGLE_REDIRECT_URI'));
    //     // scopes: slanje maila + pristup sendAs (da bismo koristili potpis ako treba)
    //     $client->setScopes([
    //         'https://www.googleapis.com/auth/gmail.send',
    //         'https://www.googleapis.com/auth/gmail.settings.basic',
    //         'openid','email','profile'
    //     ]);
    //     $client->setAccessType('offline');
    //     $client->setPrompt('consent');
    //     return $client;
    // }

    // public function redirect()
    // {
    //     $client = $this->createClient();
    //     $authUrl = $client->createAuthUrl();
    //     return redirect($authUrl);
    // }

    // public function handleGoogleCallback(Request $request)
    // {
    //     $client = $this->createClient();
    //     if (! $request->has('code')) {
    //         return redirect()->route('home')->with('error', 'Google callback nema code.');
    //     }
    //     $token = $client->fetchAccessTokenWithAuthCode($request->get('code'));

    //     if (isset($token['error'])) {
    //         return redirect()->route('home')->with('error', 'Google token error: '.$token['error_description'] ?? $token['error']);
    //     }

    //     $user = Auth::user();
    //     $user->google_access_token = $token['access_token'] ?? null;
    //     $user->google_refresh_token = $token['refresh_token'] ?? $user->google_refresh_token;
    //     if (isset($token['expires_in'])) {
    //         $user->google_token_expires_at = now()->addSeconds($token['expires_in']);
    //     }
    //     $user->save();

    //     return redirect()->back()->with('success', 'Google nalog povezan. Sada možeš slati mejlove.');
    // }
}
