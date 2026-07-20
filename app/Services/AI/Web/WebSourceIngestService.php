<?php

namespace App\Services\AI\Web;

use App\Jobs\ProcessDocumentForAIJob;
use App\Models\AiDocument;
use App\Models\AiWebSource;
use App\Services\AI\Qdrant\QdrantCollectionManager;

class WebSourceIngestService
{
    public function __construct(
        private readonly WebSourceFetcher $fetcher,
        private readonly QdrantCollectionManager $collections,
    ) {}

    /**
     * @return array{skipped: bool, message: string, document_id: ?int}
     */
    public function ingest(AiWebSource $source, bool $indexSync = true, bool $ignoreRateLimit = false, bool $force = false): array
    {
        if (! $source->enabled) {
            return ['skipped' => true, 'message' => 'Izvor je isključen.', 'document_id' => $source->ai_document_id];
        }

        try {
            $result = $this->fetcher->fetch($source->url, $ignoreRateLimit);

            if (! $force && $source->content_hash === $result['content_hash'] && $source->ai_document_id) {
                $source->update([
                    'title' => $result['title'],
                    'last_fetched_at' => now(),
                    'last_error' => null,
                ]);

                return [
                    'skipped' => true,
                    'message' => 'Sadržaj nije promenjen — preskočeno re-indeksiranje.',
                    'document_id' => $source->ai_document_id,
                ];
            }

            $collectionKey = $source->collection_key ?: 'web';
            if (! in_array($collectionKey, QdrantCollectionManager::KEYS, true)) {
                $collectionKey = 'web';
            }

            $this->collections->ensureAllCollections();

            $doc = $this->upsertDocument($source, $result, $collectionKey);

            $source->update([
                'title' => $result['title'],
                'content_hash' => $result['content_hash'],
                'ai_document_id' => $doc->id,
                'last_fetched_at' => now(),
                'last_error' => null,
            ]);

            if ($indexSync) {
                ProcessDocumentForAIJob::dispatchSync($doc->id);
            } else {
                ProcessDocumentForAIJob::dispatch($doc->id);
            }

            return [
                'skipped' => false,
                'message' => 'Stranica preuzeta i poslata na indeksiranje (dokument #'.$doc->id.').',
                'document_id' => $doc->id,
            ];
        } catch (\Throwable $e) {
            $source->update([
                'last_error' => $e->getMessage(),
                'last_fetched_at' => now(),
            ]);

            throw $e;
        }
    }

    /**
     * @param  array{title: string, text: string, content_hash: string}  $result
     */
    private function upsertDocument(AiWebSource $source, array $result, string $collectionKey): AiDocument
    {
        $payload = [
            'project_id' => $source->project_id,
            'document_type' => 'web_page',
            'source' => 'web',
            'external_id' => $source->url,
            'title' => $result['title'],
            'content' => $result['text'],
            'uploaded_by' => $source->created_by,
            'version' => 1,
            'status' => 'active',
            'collection_key' => $collectionKey,
        ];

        if ($source->ai_document_id) {
            $doc = AiDocument::query()->find($source->ai_document_id);
            if ($doc) {
                $doc->update(array_merge($payload, [
                    'version' => (int) $doc->version + 1,
                ]));

                return $doc->fresh();
            }
        }

        return AiDocument::query()->updateOrCreate(
            ['source' => 'web', 'external_id' => $source->url],
            $payload
        );
    }
}
