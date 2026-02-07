<?php

namespace App\Http\Controllers;

use Google_Client;
use Google_Service_Gmail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;

class GoogleAuthController extends Controller
{
    /**
     * Почиње OAuth процес за корисника
     */
    public function redirectUser()
    {
        $client = new Google_Client();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));

        // Мора тачно да се поклапа са Google Cloud Console
        $client->setRedirectUri(route('google.callbackUser'));

        $client->addScope('https://www.googleapis.com/auth/gmail.send');
        $client->setAccessType('offline'); // да добијемо refresh token
        $client->setPrompt('consent');

        // Prosledi trenutno prijavljenog korisnika preko state
        $userId = Auth::id();
        if ($userId) {
            $client->setState($userId);
        }

        return redirect()->away($client->createAuthUrl());
    }

    /**
     * Callback ruta после Google OAuth
     */
    public function callbackUser(Request $request)
    {
        Log::info('GOOGLE CALLBACK HIT', $request->all());
        $client = new Google_Client();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setRedirectUri(route('google.callbackUser'));

        $code = $request->get('code');

        if (!$code) {
            return redirect()->route('profile.edit')
                ->with('error', 'Autorizacija nije uspela.');
        }

        try {
            $token = $client->fetchAccessTokenWithAuthCode($code);
        } catch (Exception $e) {
            Log::error('Google OAuth fetch token failed: ' . $e->getMessage());
            return redirect()->route('profile.edit')
                ->with('error', 'Greška pri dobavljanju tokena.');
        }

        if (isset($token['error'])) {
            return redirect()->route('profile.edit')
                ->with('error', $token['error_description'] ?? 'Google auth failed.');
        }

        // Pokušaj da dobijemo trenutno prijavljenog korisnika
        $user = Auth::user();
        if (!$user) {
            $state = $request->get('state');
            $user = $state ? User::find($state) : null;
        }

        if (!$user) {
            return redirect()->route('login')
                ->with('error', 'Nije moguće povezati Google nalog: korisnik nije prijavljen.');
        }

        // Sačuvaj token u bazi
        $user->google_access_token = $token['access_token'] ?? $user->google_access_token;
        $user->google_refresh_token = $token['refresh_token'] ?? $user->google_refresh_token;
        $user->google_token_expires_at = Carbon::now()->addSeconds($token['expires_in'] ?? 3600);
        $user->save();

        return redirect()->route('profile.edit')
            ->with('success', 'Google nalog uspešno povezan.');
    }

    /**
     * Pomoćna funkcija za Gmail servis
     */
    public static function getGmailService(User $user)
    {
        $client = new Google_Client();
        $client->setClientId(config('services.google.client_id'));
        $client->setClientSecret(config('services.google.client_secret'));
        $client->setAccessType('offline');

        if ($user->google_access_token) {
            $client->setAccessToken([
                'access_token' => $user->google_access_token,
                'refresh_token' => $user->google_refresh_token,
            ]);
        }

        // Ako je token istekao, osveži ga
        if ($client->isAccessTokenExpired() && $user->google_refresh_token) {
            $newToken = $client->fetchAccessTokenWithRefreshToken($user->google_refresh_token);
            $user->google_access_token = $newToken['access_token'] ?? $user->google_access_token;
            $user->google_token_expires_at = Carbon::now()->addSeconds($newToken['expires_in'] ?? 3600);
            $user->save();
            $client->setAccessToken($newToken);
        }

        return new Google_Service_Gmail($client);
    }
}
