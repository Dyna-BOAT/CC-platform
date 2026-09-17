<?php

namespace App\Services;

use App\Models\PlatformLanguage;
use App\Models\PlatformTranslationImport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class PlatformTranslationService
{
    private const ACTIVE_CACHE_KEY = 'platform_translations.active';

    public function available(): bool
    {
        return Schema::hasTable('platform_languages')
            && Schema::hasTable('platform_translation_keys')
            && Schema::hasTable('platform_translation_values');
    }

    /**
     * @return array<string, string>
     */
    public function sourceCatalog(): array
    {
        $path = base_path('lang/sr.json');
        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            throw new \RuntimeException('Srpski katalog lang/sr.json nije validan JSON.');
        }

        return collect($decoded)
            ->filter(fn ($value, $key) => is_string($key) && is_string($value))
            ->mapWithKeys(fn ($value, $key) => [trim($key) => trim($value)])
            ->filter(fn ($value, $key) => $key !== '' && $value !== '')
            ->sortKeys()
            ->all();
    }

    public function syncSourceCatalog(): void
    {
        if (! $this->available()) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($this->sourceCatalog() as $key => $text) {
            $rows[] = [
                'key' => $key,
                'sr_text' => $text,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($rows !== []) {
            DB::table('platform_translation_keys')->upsert($rows, ['key'], ['sr_text', 'updated_at']);
        }

        PlatformLanguage::firstOrCreate(
            ['code' => 'sr'],
            [
                'name' => 'Srpski',
                'is_enabled' => true,
                'is_active' => ! PlatformLanguage::where('is_active', true)->exists(),
                'current_version' => 1,
            ]
        );
    }

    public function activeLanguage(): ?PlatformLanguage
    {
        if (! $this->available()) {
            return null;
        }

        $id = Cache::remember(self::ACTIVE_CACHE_KEY, 3600, fn () => PlatformLanguage::query()
            ->where('is_active', true)
            ->where('is_enabled', true)
            ->value('id'));

        return $id ? PlatformLanguage::find($id) : PlatformLanguage::where('code', 'sr')->first();
    }

    /**
     * @return array<string, string>
     */
    public function linesFor(PlatformLanguage $language): array
    {
        if ($language->code === 'sr' || $language->current_version < 1) {
            return $this->sourceCatalog();
        }

        return Cache::remember(
            'platform_translations.lines.'.$language->id.'.'.$language->current_version,
            3600,
            function () use ($language) {
                return DB::table('platform_translation_values as value')
                    ->join('platform_translation_keys as translation_key', 'translation_key.id', '=', 'value.platform_translation_key_id')
                    ->where('value.platform_language_id', $language->id)
                    ->where('value.version', $language->current_version)
                    ->pluck('value.value', 'translation_key.key')
                    ->filter(fn ($value, $key) => is_string($key) && str_contains($key, '.'))
                    ->map(fn ($value) => (string) $value)
                    ->all();
            }
        );
    }

    /**
     * @param  array<string, string>  $translations
     */
    public function publish(
        string $code,
        string $name,
        array $translations,
        ?string $filename,
        ?int $userId
    ): PlatformLanguage {
        $this->syncSourceCatalog();
        $code = Str::lower(trim($code));

        $language = DB::transaction(function () use ($code, $name, $translations, $filename, $userId) {
            $language = PlatformLanguage::query()->lockForUpdate()->firstOrCreate(
                ['code' => $code],
                ['name' => trim($name), 'created_by' => $userId]
            );
            $version = max(1, (int) $language->current_version + 1);

            $keys = DB::table('platform_translation_keys')
                ->whereIn('key', array_keys($translations))
                ->pluck('id', 'key');
            $now = now();
            $values = [];
            foreach ($translations as $key => $value) {
                if (! isset($keys[$key]) || trim($value) === '') {
                    continue;
                }
                $values[] = [
                    'platform_language_id' => $language->id,
                    'platform_translation_key_id' => $keys[$key],
                    'version' => $version,
                    'value' => trim($value),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($values, 500) as $chunk) {
                DB::table('platform_translation_values')->insert($chunk);
            }

            PlatformTranslationImport::create([
                'platform_language_id' => $language->id,
                'version' => $version,
                'filename' => $filename,
                'row_count' => count($values),
                'imported_by' => $userId,
            ]);
            $language->update([
                'name' => trim($name),
                'is_enabled' => true,
                'current_version' => $version,
            ]);

            return $language->fresh();
        });

        $this->clearCache();

        return $language;
    }

    public function activate(PlatformLanguage $language): void
    {
        DB::transaction(function () use ($language) {
            PlatformLanguage::query()->update(['is_active' => false]);
            $language->update(['is_enabled' => true, 'is_active' => true]);
        });
        $this->clearCache();
    }

    public function rollback(PlatformLanguage $language, PlatformTranslationImport $import): void
    {
        if ((int) $import->platform_language_id !== (int) $language->id) {
            throw new \InvalidArgumentException('Izabrana verzija ne pripada ovom jeziku.');
        }
        $language->update(['current_version' => $import->version, 'is_enabled' => true]);
        $this->clearCache();
    }

    /**
     * @return array{total:int, translated:int, missing:int}
     */
    public function stats(PlatformLanguage $language): array
    {
        $total = count($this->sourceCatalog());
        $translated = $language->code === 'sr'
            ? $total
            : count($this->linesFor($language));

        return [
            'total' => $total,
            'translated' => $translated,
            'missing' => max(0, $total - $translated),
        ];
    }

    public function clearCache(): void
    {
        Cache::forget(self::ACTIVE_CACHE_KEY);
        foreach (PlatformLanguage::all() as $language) {
            Cache::forget('platform_translations.lines.'.$language->id.'.'.$language->current_version);
        }
    }
}
