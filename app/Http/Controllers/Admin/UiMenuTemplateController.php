<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UiMenuTemplate;
use App\Services\UiMenuTemplateService;
use Illuminate\Http\Request;

class UiMenuTemplateController extends Controller
{
    public function index()
    {
        $templates = UiMenuTemplate::query()->orderBy('sort_order')->get();

        return view('admin.menu-templates.index', compact('templates'));
    }

    public function update(
        Request $request,
        UiMenuTemplate $template,
        UiMenuTemplateService $templates
    ) {
        $data = $request->validate(['is_enabled' => ['required', 'boolean']]);
        if ($template->code === UiMenuTemplateService::DEFAULT && ! (bool) $data['is_enabled']) {
            return back()->with('error', 'Template 2 mora ostati uključen kao podrazumevani prikaz.');
        }

        $template->update(['is_enabled' => (bool) $data['is_enabled']]);
        $templates->clearCache();

        return back()->with('success', 'Dostupnost template-a je sačuvana.');
    }
}
