<?php

namespace App\Services\DocumentAi;

use Illuminate\Support\Facades\Cache;

/**
 * Draft/confirmed tabela pozicija iz PDF-a (Gantt ugovor ili OC bid).
 */
class PdfBoqDraftStore
{
    public function key(string $scope, int $ownerId): string
    {
        return 'pdf_boq:'.$scope.':'.$ownerId;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(string $scope, int $ownerId): ?array
    {
        $data = Cache::get($this->key($scope, $ownerId));

        return is_array($data) ? $data : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function put(string $scope, int $ownerId, array $payload, int $ttlSeconds = 604800): void
    {
        Cache::put($this->key($scope, $ownerId), $payload, $ttlSeconds);
    }

    public function forget(string $scope, int $ownerId): void
    {
        Cache::forget($this->key($scope, $ownerId));
    }
}
