<?php

namespace App\Services;

use App\Models\UiMenuTemplate;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class UiMenuTemplateService
{
    public const DEFAULT = 'template_1';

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

    public function resolveCode(?User $user): string
    {
        $selected = trim((string) ($user?->menu_template_code ?? '')) ?: self::DEFAULT;
        if ($selected === self::DEFAULT && ! Schema::hasTable('ui_menu_templates')) {
            return self::DEFAULT;
        }

        return $this->enabled()->contains('code', $selected) ? $selected : self::DEFAULT;
    }

    public function clearCache(): void
    {
        Cache::forget('ui_menu_templates.enabled');
    }
}
