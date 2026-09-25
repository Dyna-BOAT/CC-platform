<?php

namespace App\Services;

use App\Models\UiMenuTemplate;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class UiMenuTemplateService
{
    /** Podrazumevani meni za sve korisnike (Template 2 — levi sidebar). */
    public const DEFAULT = 'level_2';

    public const LEGACY_DEFAULT = 'template_1';

    public function enabled(): Collection
    {
        if (! Schema::hasTable('ui_menu_templates')) {
            return collect();
        }

        return Cache::remember('ui_menu_templates.enabled', 600, fn () => UiMenuTemplate::query()
            ->where('is_enabled', true)
            ->orderBy('sort_order')
            ->get());
    }

    public function canChooseTemplate(?User $user): bool
    {
        return (bool) ($user?->hasAnyRole(['admin', 'superadmin']));
    }

    public function resolveCode(?User $user): string
    {
        if (! Schema::hasTable('ui_menu_templates')) {
            return self::DEFAULT;
        }

        // Obicni korisnici uvek vide Template 2.
        if (! $this->canChooseTemplate($user)) {
            return self::DEFAULT;
        }

        $selected = trim((string) ($user?->menu_template_code ?? '')) ?: self::DEFAULT;

        return $this->enabled()->contains('code', $selected) ? $selected : self::DEFAULT;
    }

    public function clearCache(): void
    {
        Cache::forget('ui_menu_templates.enabled');
    }
}
