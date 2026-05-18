<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailSignatureTemplate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EmailSignatureTemplateController extends Controller
{
    /**
     * Pristup mogu admin/superadmin/Direktor i Dizajner (sa i bez dijakritike).
     */
    private function authorizeAccess(): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(403);
        }
        $allowed = [
            'superadmin', 'admin',
            'Direktor', 'direktor',
            'Dizajner', 'dizajner',
            'Dizajner kontakt strane', 'Dizajner Kontakt strane',
        ];
        if (!$user->hasAnyRole($allowed)) {
            abort(403);
        }
    }

    public function index()
    {
        $this->authorizeAccess();
        $templates = EmailSignatureTemplate::with(['creator', 'editor'])
            ->orderByDesc('is_active')
            ->orderByDesc('updated_at')
            ->get();
        return view('admin.email-signature-templates.index', compact('templates'));
    }

    public function create()
    {
        $this->authorizeAccess();
        $template = new EmailSignatureTemplate();
        return view('admin.email-signature-templates.form', compact('template'));
    }

    public function store(Request $request)
    {
        $this->authorizeAccess();
        $data = $this->validateData($request);

        $template = new EmailSignatureTemplate();
        $template->fill($this->onlyFillable($data));
        $template->created_by = Auth::id();
        $template->updated_by = Auth::id();
        $this->applyImageUploads($request, $template);
        $template->save();

        if (!empty($data['is_active'])) {
            $this->setActive($template);
        }

        return redirect()->route('admin.email-signatures.index')
            ->with('success', 'Sablon potpisa je sacuvan.');
    }

    public function edit(EmailSignatureTemplate $template)
    {
        $this->authorizeAccess();
        return view('admin.email-signature-templates.form', compact('template'));
    }

    public function update(Request $request, EmailSignatureTemplate $template)
    {
        $this->authorizeAccess();
        $data = $this->validateData($request);

        $template->fill($this->onlyFillable($data));
        $template->updated_by = Auth::id();
        $this->applyImageUploads($request, $template);
        $template->save();

        if (!empty($data['is_active'])) {
            $this->setActive($template);
        }

        return redirect()->route('admin.email-signatures.index')
            ->with('success', 'Sablon potpisa je azuriran.');
    }

    public function activate(EmailSignatureTemplate $template)
    {
        $this->authorizeAccess();
        $this->setActive($template);
        return back()->with('success', 'Sablon je postavljen kao aktivan.');
    }

    public function deactivateAll()
    {
        $this->authorizeAccess();
        EmailSignatureTemplate::where('is_active', true)->update(['is_active' => false]);
        return back()->with('success', 'Trenutno nema aktivnog sablona potpisa.');
    }

    public function destroy(EmailSignatureTemplate $template)
    {
        $this->authorizeAccess();
        $this->deleteImageIfExists($template->header_image);
        $this->deleteImageIfExists($template->footer_image);
        $template->delete();
        return back()->with('success', 'Sablon je obrisan.');
    }

    private function validateData(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'body_title' => 'nullable|string|max:500',
            'body_html' => 'nullable|string|max:20000',
            'company_name' => 'nullable|string|max:255',
            'company_address' => 'nullable|string|max:500',
            'company_website' => 'nullable|string|max:255',
            'learn_more_text' => 'nullable|string|max:255',
            'learn_more_url' => 'nullable|string|max:1024',
            'is_active' => 'nullable|boolean',
            'header_image' => 'nullable|image|max:4096',
            'footer_image' => 'nullable|image|max:4096',
            'remove_header_image' => 'nullable|boolean',
            'remove_footer_image' => 'nullable|boolean',
        ]);
    }

    private function onlyFillable(array $data): array
    {
        return collect($data)->only([
            'name', 'body_title', 'body_html',
            'company_name', 'company_address', 'company_website',
            'learn_more_text', 'learn_more_url',
        ])->toArray();
    }

    private function applyImageUploads(Request $request, EmailSignatureTemplate $template): void
    {
        if ($request->boolean('remove_header_image') && $template->header_image) {
            $this->deleteImageIfExists($template->header_image);
            $template->header_image = null;
        }
        if ($request->boolean('remove_footer_image') && $template->footer_image) {
            $this->deleteImageIfExists($template->footer_image);
            $template->footer_image = null;
        }

        if ($request->hasFile('header_image')) {
            $this->deleteImageIfExists($template->header_image);
            $template->header_image = $this->storeImage($request->file('header_image'));
        }
        if ($request->hasFile('footer_image')) {
            $this->deleteImageIfExists($template->footer_image);
            $template->footer_image = $this->storeImage($request->file('footer_image'));
        }
    }

    private function storeImage(\Illuminate\Http\UploadedFile $file): string
    {
        $ext = $file->getClientOriginalExtension() ?: $file->extension();
        $filename = 'email-signatures/' . Str::random(20) . ($ext ? ('.' . $ext) : '');
        Storage::disk('public')->put($filename, file_get_contents($file->getRealPath()));
        return $filename;
    }

    private function deleteImageIfExists(?string $path): void
    {
        if (!$path) {
            return;
        }
        try {
            Storage::disk('public')->delete($path);
        } catch (\Throwable $e) {
            // ignore
        }
    }

    private function setActive(EmailSignatureTemplate $template): void
    {
        EmailSignatureTemplate::where('id', '!=', $template->id)
            ->where('is_active', true)
            ->update(['is_active' => false]);
        $template->is_active = true;
        $template->save();
    }
}
