<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\UserRoleAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UserFaksimilController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless(UserRoleAccess::canUseDocumentFaksimil($user), 403);

        $request->validate([
            'faksimil' => 'required|file|mimes:png,jpg,jpeg,webp|max:2048',
        ], [
            'faksimil.required' => 'Izaberite sliku faksimila.',
            'faksimil.mimes' => 'Faksimil mora biti PNG, JPG ili WEBP.',
            'faksimil.max' => 'Faksimil sme biti najviše 2 MB.',
        ]);

        $file = $request->file('faksimil');
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'png');

        $this->deleteStored($user->faksimil_path);
        $path = $file->storeAs('faksimili/'.$user->id, Str::random(16).'.'.$ext, 'public');
        $user->update(['faksimil_path' => $path]);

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
