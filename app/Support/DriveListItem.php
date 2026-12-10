<?php

namespace App\Support;

/**
 * Jednostavan item za Drive listing (fallback kada Flysystem display-path ne radi).
 */
class DriveListItem
{
    public function __construct(
        public readonly string $type,
        public readonly string $path,
        public readonly ?string $id = null,
        public readonly ?int $lastModified = null,
        public readonly ?string $mimeType = null,
    ) {}

    public function type(): string
    {
        return $this->type;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function extraMetadata(): array
    {
        return [
            'id' => $this->id,
            'mimeType' => $this->mimeType,
        ];
    }
}
