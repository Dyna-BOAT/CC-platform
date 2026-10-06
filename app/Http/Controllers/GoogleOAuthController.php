<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Google\Client;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

/**
 * Ovaj kontroler služi za povezivanje Google naloga (za slanje mailova) sa aplikacijom.
 * Omogućava OAuth2 autorizaciju i čuvanje tokena u bazi.
 * Takođe sadrži funkciju za upload fajlova na Google Drive koristeći dobijene tokena.
 */
class GoogleOAuthController extends Controller
{
    protected function createClient()
    {
        $client = new Client();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $redirect = config('services.google.redirect') ?: env('GOOGLE_REDIRECT_URI');
        $client->setRedirectUri($redirect);
        $client->addScope('https://www.googleapis.com/auth/gmail.send');
        $client->addScope('https://www.googleapis.com/auth/gmail.readonly');
        $client->addScope(\App\Services\GooglePhotos\GooglePhotosPicker::SCOPE);
        // also request basic profile info in case we need email/subject verification later
        $client->addScope('openid');
        $client->addScope('email');
        $client->addScope('profile');
        $client->setAccessType('offline');
        $client->setPrompt('consent');

        // set state to session id to help mitigate CSRF/session loss
        try { $client->setState(session()->getId()); } catch (\Throwable $e) {}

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

        $code = $request->get('code');
        $error = $request->get('error');

        if (! $code) {
            \Log::warning('google.callback: missing code', ['query' => $request->query()]);
            if ($error) {
                $desc = $request->get('error_description') ?: $error;
                return redirect()->back()->with('error', 'Google auth error: ' . $desc);
            }
            return redirect()->back()->with('error', 'Autorizacija nije uspela (nema code).');
        }

        try {
            $token = $client->fetchAccessTokenWithAuthCode($code);
        } catch (\InvalidArgumentException $e) {
            \Log::warning('google.callback: invalid code', ['exception' => $e->getMessage(), 'query' => $request->query()]);
            return redirect()->back()->with('error', 'Nevažeći kod za autorizaciju (invalid code).');
        } catch (\Exception $e) {
            \Log::error('google.callback: fetch token failed', ['exception' => $e->getMessage()]);
            return redirect()->back()->with('error', 'Greška pri komunikaciji sa Google-om.');
        }

        \Log::info('google.callback token keys: ' . implode(',', array_keys($token ?? [])));

        if (isset($token['error'])) {
            \Log::warning('google.callback token error', ['error' => $token['error'], 'desc' => $token['error_description'] ?? null]);
            return redirect()->back()->with('error', $token['error_description'] ?? $token['error']);
        }

        $user = Auth::user();
        if (! $user) {
            \Log::warning('google.callback: no authenticated user', ['query' => $request->query()]);
            return redirect()->route('login')->with('error', 'Korisnik nije prijavljen.');
        }

        // Save token fields returned by Google
        $user->google_access_token = $token['access_token'] ?? $user->google_access_token;
        $user->google_refresh_token = $token['refresh_token'] ?? $user->google_refresh_token;
        if (isset($token['expires_in'])) {
            $user->google_token_expires_at = now()->addSeconds($token['expires_in']);
        }
        $user->save();

        return redirect()->back()->with('success', 'Google nalog povezan. Možete slati mejlove, pregledati odgovore na upite i birati slike iz Google Photos.');
    }
    // public function callback(Request $request)
    // {
    //     $client = $this->createClient();
    //     $token = $client->fetchAccessTokenWithAuthCode($request->get('code'));

    //     if (isset($token['error'])) {
    //         return redirect()->back()->with('error', $token['error_description'] ?? $token['error']);
    //     }

    //     $user = Auth::user();
    //     if (!empty($token['google_refresh_token'])) {
    //         $user->google_refresh_token = $token['google_refresh_token'];
    //     }
    //     $user->google_access_token = $token['google_access_token'] ?? null;
    //     $user->google_refresh_token = $token['google_refresh_token'] ?? $user->google_refresh_token;
    //     if (isset($token['google_token_expires_in'])) {
    //         $user->google_token_expires_at = now()->addSeconds($token['google_token_expires_in']);
    //     }
    //     $user->save();

    //     return redirect()->back()->with('success', 'Google nalog povezan. Sada možete slati mejlove.');
    // }

}
