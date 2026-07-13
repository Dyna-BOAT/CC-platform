<?php

namespace App\Services\AI\DTO;

final class AiDocumentPayload
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public readonly ?int $projectId,
        public readonly int $documentId,
        public readonly string $documentType,
        public readonly string $source,
        public readonly ?int $uploadedBy,
        public readonly string $createdAt,
        public readonly int $version,
        public readonly string $status,
        public readonly int $chunkIndex,
        public readonly string $collection,
        public readonly array $extra = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'project_id' => $this->projectId,
            'document_id' => $this->documentId,
            'document_type' => $this->documentType,
            'source' => $this->source,
            'uploaded_by' => $this->uploadedBy,
            'created_at' => $this->createdAt,
            'version' => $this->version,
            'status' => $this->status,
            'chunk_index' => $this->chunkIndex,
            'collection' => $this->collection,
            ...$this->extra,
        ], fn ($v) => $v !== null);
    }
}
