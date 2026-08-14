<?php

namespace App\Services\AI\Qdrant;

class QdrantCollectionManager
{
    public const KEYS = [
        'documents',
        'contracts',
        'meetings',
        'legal',
        'risks',
        'tenders',
        'site_reports',
        'drawings',
        'web',
        'predmer_playbook',
        'normativi',
    ];

    public function __construct(
        private readonly QdrantService $qdrant,
    ) {}

    public function prefix(): string
    {
        return (string) config('ai.qdrant.collection_prefix', 'scp_');
    }

    public function fullName(string $key): string
    {
        $defs = config('ai.collections', []);
        $name = $defs[$key]['name'] ?? $key;

        return $this->prefix().$name;
    }

    /**
     * @return list<array{key: string, name: string, purpose: string}>
     */
    public function definitions(): array
    {
        $out = [];
        foreach (self::KEYS as $key) {
            $def = config("ai.collections.{$key}", []);
            $out[] = [
                'key' => $key,
                'name' => $this->fullName($key),
                'purpose' => (string) ($def['purpose'] ?? $key),
            ];
        }

        return $out;
    }

    /**
     * @return list<string> created collection names
     */
    public function ensureAllCollections(): array
    {
        $created = [];
        foreach ($this->definitions() as $def) {
            if (! $this->qdrant->collectionExists($def['name'])) {
                $this->qdrant->createCollection($def['name']);
                $created[] = $def['name'];
            }
        }

        return $created;
    }

    public function totalPoints(): int
    {
        $total = 0;
        foreach ($this->definitions() as $def) {
            if ($this->qdrant->collectionExists($def['name'])) {
                $total += $this->qdrant->countPoints($def['name']);
            }
        }

        return $total;
    }

    /**
     * @return list<array{name: string, purpose: string, points: int, exists: bool}>
     */
    public function statusRows(): array
    {
        $rows = [];
        foreach ($this->definitions() as $def) {
            $exists = $this->qdrant->collectionExists($def['name']);
            $rows[] = [
                'name' => $def['name'],
                'purpose' => $def['purpose'],
                'exists' => $exists,
                'points' => $exists ? $this->qdrant->countPoints($def['name']) : 0,
            ];
        }

        return $rows;
    }
}
