<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\UserRoleAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserFaksimilController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(UserRoleAccess::canUseDocumentFaksimil($user), 403);

        $data = $request->validate([
            'faksimil' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:2048',
            'pecat' => 'nullable|file|mimes:png,jpg,jpeg,webp|max:2048',
            'signature_titula' => 'nullable|string|max:255',
            'signature_width' => 'nullable|integer|min:80|max:420',
            'signature_default_position' => ['nullable', Rule::in([
                'start_end', 'bottom_right', 'bottom_left', 'top_right', 'top_left',
            ])],
            'signature_show_signed' => 'nullable|boolean',
            'signature_show_date' => 'nullable|boolean',
            'signature_show_name' => 'nullable|boolean',
        ], [
            'faksimil.mimes' => 'Potpis mora biti PNG, JPG ili WEBP.',
            'faksimil.max' => 'Potpis sme biti najviše 2 MB.',
            'pecat.mimes' => 'Pečat mora biti PNG, JPG ili WEBP.',
            'pecat.max' => 'Pečat sme biti najviše 2 MB.',
        ]);

        $payload = [
            'signature_titula' => $data['signature_titula'] ?? $user->signature_titula,
            'signature_width' => (int) ($data['signature_width'] ?? 180),
            'signature_default_position' => $data['signature_default_position'] ?? 'start_end',
            'signature_show_signed' => $request->boolean('signature_show_signed'),
            'signature_show_date' => $request->boolean('signature_show_date'),
            'signature_show_name' => $request->boolean('signature_show_name'),
        ];

        if ($request->hasFile('faksimil')) {
            $this->deleteStored($user->faksimil_path);
            $file = $request->file('faksimil');
            $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
            $payload['faksimil_path'] = $file->storeAs('faksimili/'.$user->id, 'potpis_'.Str::random(12).'.'.$ext, 'public');
        }

        if ($request->hasFile('pecat')) {
            $this->deleteStored($user->pecat_path);
            $file = $request->file('pecat');
            $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');
            $payload['pecat_path'] = $file->storeAs('faksimili/'.$user->id, 'pecat_'.Str::random(12).'.'.$ext, 'public');
        }

        $user->update($payload);

        return back()->with('status', 'faksimil-updated');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(UserRoleAccess::canUseDocumentFaksimil($user), 403);

        $this->deleteStored($user->faksimil_path);
        $user->update(['faksimil_path' => null]);

        return back()->with('status', 'faksimil-deleted');
    }

    public function destroyPecat(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(UserRoleAccess::canUseDocumentFaksimil($user), 403);

        $this->deleteStored($user->pecat_path);
        $user->update(['pecat_path' => null]);

        return back()->with('status', 'pecat-deleted');
    }

    private function deleteStored(?string $path): void
    {
        $path = trim((string) $path);
        if ($path === '') {
            return;
        }

        try {
            Storage::disk('public')->delete($path);
        } catch (\Throwable) {
            // ignore
        }
    }
}
