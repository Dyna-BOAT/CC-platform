<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;
use App\Models\UiMenuTemplate;
use App\Services\UiMenuTemplateService;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();
        $templates = app(UiMenuTemplateService::class);

        return view('profile.edit', [
            'user' => $user,
            'menuTemplates' => $templates->canChooseTemplate($user) ? $templates->enabled() : collect(),
            'canChooseMenuTemplate' => $templates->canChooseTemplate($user),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
           
    //   $filePath = base_path('app/svi_poslovni_partneri_fin.csv');
    //     $logErrors = storage_path('app/sporni_podaci.csv');
    //     // dd($logErrors);
    //     if (!file_exists($filePath)) {
    //         // $this->error("File not found: $filePath");
    //         // return 1;
    //     }

    //     $handle = fopen($filePath, 'r'); // otvaramo CSV fajl
    //     if ($handle === false) {
    //         // $this->error("Cannot open file: $filePath");
    //         // return 1;
    //     }

    //     $badHandle = fopen($logErrors, 'w'); // otvorimo fajl za problematične redove
    //     if ($badHandle === false) {
    //         // $this->error("Cannot open log file: $logErrors");
    //         // return 1;
    //     }

    //     $rowNumber = 0;

    //     while (($data = fgetcsv($handle, 1000, ',')) !== false) {
    //         $rowNumber++;

    //         if (count($data) > 5) {
    //             dd($data);
    //             fputcsv($badHandle, array_merge([$rowNumber], $data, ['Too many columns']));
    //             continue;
    //         }

    //         $naziv = $data[0] ?? null;
    //         $mesto = $data[1] ?? null;
    //         $drzava = $data[2] ?? null;
    //         $pib = $data[3] ?? null;
    //         $identifikacioni_broj = $data[4] ?? null;
    //             try {
    //                 DB::table('poslovni_partner')->insert([
    //                     'naziv' => $naziv,
    //                     'mesto' => $mesto,
    //                     'drzava' => $drzava,
    //                     'pib' => $pib,
    //                     'identifikacioni_broj' => $identifikacioni_broj,
    //                     'created_at' => now(),
    //                     'updated_at' => now(),
    //                 ]);
    //             } catch (QueryException $e) {
    //                 // hvata MySQL grešku
    //                 dd($e);
    //                 fputcsv($badHandle, array_merge($data, [$e->getMessage()]));
    //                 continue; // nastavi sa sledećim redom
    //             }
    //     }

    //     fclose($handle);
    //     fclose($badHandle);

    //    dd("CSV import finished. Problematic rows saved to: $logErrors");

        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    public function updateMenuTemplate(Request $request, UiMenuTemplateService $templates): RedirectResponse
    {
        abort_unless($templates->canChooseTemplate($request->user()), 403);

        $data = $request->validate([
            'menu_template_code' => ['required', 'string', 'max:40', 'exists:ui_menu_templates,code'],
        ]);
        $template = UiMenuTemplate::query()
            ->where('code', $data['menu_template_code'])
            ->where('is_enabled', true)
            ->first();
        if (! $template) {
            return back()->with('error', 'Izabrani template nije dostupan.');
        }

        $request->user()->update(['menu_template_code' => $template->code]);
        $templates->clearCache();

        return back()->with('success', "Aktiviran je {$template->name}.");
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
