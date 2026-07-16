<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AiDocumentType extends Model
{
    protected $table = 'ai_document_types';

    protected $fillable = [
        'slug',
        'label',
        'collection_key',
        'requires_project',
        'is_builtin',
    ];

    protected function casts(): array
    {
        return [
            'requires_project' => 'boolean',
            'is_builtin' => 'boolean',
        ];
    }

    /**
     * @return list<array{slug: string, label: string, collection_key: string, requires_project: bool, is_builtin: bool, default_scope: string}>
     */
    public static function optionsForSelect(): array
    {
        $options = [];

        foreach (config('ai.document_types', []) as $slug => $def) {
            $options[] = [
                'slug' => (string) $slug,
                'label' => (string) ($def['label'] ?? $slug),
                'collection_key' => (string) ($def['collection_key'] ?? 'documents'),
                'requires_project' => (bool) ($def['requires_project'] ?? false),
                'is_builtin' => true,
                'default_scope' => (string) ($def['default_scope'] ?? (($def['requires_project'] ?? false) ? 'project' : 'global')),
            ];
        }

        $custom = static::query()
            ->orderBy('label')
            ->get();

        foreach ($custom as $row) {
            if (isset(config('ai.document_types')[$row->slug])) {
                continue;
            }
            $options[] = [
                'slug' => $row->slug,
                'label' => $row->label,
                'collection_key' => $row->collection_key ?: 'documents',
                'requires_project' => (bool) $row->requires_project,
                'is_builtin' => false,
                'default_scope' => $row->requires_project ? 'project' : 'global',
            ];
        }

        return $options;
    }

    public static function resolve(string $slug): ?array
    {
        $slug = Str::slug($slug, '_');
        if ($slug === '') {
            return null;
        }

        $builtin = config("ai.document_types.{$slug}");
        if (is_array($builtin)) {
            return [
                'slug' => $slug,
                'label' => (string) ($builtin['label'] ?? $slug),
                'collection_key' => (string) ($builtin['collection_key'] ?? 'documents'),
                'requires_project' => (bool) ($builtin['requires_project'] ?? false),
            ];
        }

        $row = static::query()->where('slug', $slug)->first();
        if (! $row) {
            return null;
        }

        return [
            'slug' => $row->slug,
            'label' => $row->label,
            'collection_key' => $row->collection_key ?: 'documents',
            'requires_project' => (bool) $row->requires_project,
        ];
    }

    public static function createCustom(string $label, bool $requiresProject = false, string $collectionKey = 'documents'): self
    {
        $slug = Str::slug($label, '_');
        if ($slug === '') {
            $slug = 'tip_'.Str::lower(Str::random(6));
        }

        return static::query()->updateOrCreate(
            ['slug' => $slug],
            [
                'label' => trim($label),
                'collection_key' => $collectionKey ?: 'documents',
                'requires_project' => $requiresProject,
                'is_builtin' => false,
            ]
        );
    }
};
