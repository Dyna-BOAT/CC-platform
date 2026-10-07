<?php

namespace App\Services\AI\Vision;

use App\Models\Project;
use App\Models\ReportPhotoAttachment;
use App\Services\AI\Embeddings\EmbeddingProviderInterface;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use App\Services\AI\Qdrant\QdrantService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SitePhotoDiaryService
{
    public function __construct(
        private readonly SitePhotoVisionClient $vision,
        private readonly EmbeddingProviderInterface $embeddings,
        private readonly QdrantService $qdrant,
        private readonly QdrantCollectionManager $collections,
    ) {}

    public function process(ReportPhotoAttachment $photo, Project $project): ReportPhotoAttachment
    {
        $photo->update([
            'ai_status' => 'processing',
            'ai_error' => null,
        ]);

        try {
            $absolute = Storage::disk('local')->path($photo->disk_path);
            $previous = $this->resolvePreviousContext($photo);
            $result = $this->vision->describe(
                $absolute,
                (string) $project->name,
                $photo->taken_at?->format('d.m.Y H:i'),
                $previous
            );

            $photo->update([
                'ai_status' => 'done',
                'ai_description' => $result['description'],
                'ai_diary_entry' => $result['diary_entry'],
                'ai_processed_at' => now(),
            ]);

            // Redni broj = mesto u hronologiji po datumu sa slike.
            $sequence = $this->resequenceByTakenAt((int) $photo->project_id);
            $sequence = $sequence[(int) $photo->id] ?? 1;

            $pointId = $this->pointId((int) $photo->id);
            $qdrantOk = $this->indexInQdrant(
                $project,
                $photo->fresh(),
                $sequence,
                $result['description'],
                $result['diary_entry'],
                $result['progress_delta'] ?? '',
                $result['elements'] ?? [],
                $pointId
            );

            $photo->update([
                'ai_sequence' => $sequence,
                'ai_error' => $qdrantOk ? null : 'Opis sačuvan, Qdrant indeks nije uspeo (embeddings?).',
                'qdrant_point_id' => $qdrantOk ? $pointId : $photo->qdrant_point_id,
            ]);
        } catch (Throwable $e) {
            Log::warning('Site photo AI failed', [
                'photo_id' => $photo->id,
                'error' => $e->getMessage(),
            ]);
            $photo->update([
                'ai_status' => 'failed',
                'ai_error' => mb_substr($e->getMessage(), 0, 500),
            ]);
            throw $e;
        }

        return $photo->fresh();
    }

    /**
     * Prethodna slika po datumu sa slike (taken_at) — isto kao redosled dnevnika.
     *
     * @return array{previous_path?: string, previous_description?: string, previous_taken_at?: string}
     */
    private function resolvePreviousContext(ReportPhotoAttachment $photo): array
    {
        $prev = $this->previousByTakenAt($photo);
        if (! $prev) {
            return [];
        }

        $out = [
            'previous_description' => (string) ($prev->ai_description ?: $prev->ai_diary_entry ?: ''),
            'previous_taken_at' => $prev->taken_at?->format('d.m.Y H:i') ?? '',
        ];

        try {
            $path = Storage::disk('local')->path($prev->disk_path);
            if (is_file($path) && is_readable($path)) {
                $out['previous_path'] = $path;
            }
        } catch (Throwable) {
            // samo tekstualni kontekst ako fajl nije dostupan
        }

        return $out;
    }

    /**
     * Najbliža starija slika po taken_at (pa id). Preferira onu koja već ima AI opis.
     */
    private function previousByTakenAt(ReportPhotoAttachment $photo): ?ReportPhotoAttachment
    {
        $applyOlderThan = function ($query) use ($photo) {
            $query->where('project_id', $photo->project_id)
                ->where('id', '!=', $photo->id);

            if ($photo->taken_at) {
                $query->where(function ($q) use ($photo) {
                    $q->where('taken_at', '<', $photo->taken_at)
                        ->orWhere(function ($q2) use ($photo) {
                            $q2->where('taken_at', $photo->taken_at)
                                ->where('id', '<', $photo->id);
                        });
                });
            } else {
                $query->where('id', '<', $photo->id);
            }

            return $query
                ->orderByRaw('CASE WHEN taken_at IS NULL THEN 1 ELSE 0 END')
                ->orderByDesc('taken_at')
                ->orderByDesc('id');
        };

        // Poređenje kao u dnevniku: prethodni unos po datumu snimka (sa AI ako postoji).
        $withDiary = $applyOlderThan(ReportPhotoAttachment::query())
            ->where('ai_status', 'done')
            ->whereNotNull('ai_diary_entry')
            ->first();

        if ($withDiary) {
            return $withDiary;
        }

        return $applyOlderThan(ReportPhotoAttachment::query())->first();
    }

    /**
     * Dodeli ai_sequence 1..n po taken_at (starije → manji broj).
     *
     * @return array<int, int> photo_id => sequence
     */
    private function resequenceByTakenAt(int $projectId): array
    {
        $photos = ReportPhotoAttachment::query()
            ->where('project_id', $projectId)
            ->where('ai_status', 'done')
            ->whereNotNull('ai_diary_entry')
            ->orderByRaw('CASE WHEN taken_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('taken_at')
            ->orderBy('id')
            ->get(['id']);

        $map = [];
        $seq = 1;
        foreach ($photos as $row) {
            $map[(int) $row->id] = $seq;
            ReportPhotoAttachment::query()
                ->where('id', $row->id)
                ->update(['ai_sequence' => $seq]);
            $seq++;
        }

        return $map;
    }

    /**
     * @return list<ReportPhotoAttachment>
     */
    public function processAttachmentsInOrder(Project $project, iterable $photos): array
    {
        $out = [];
        foreach ($photos as $photo) {
            if (! $photo instanceof ReportPhotoAttachment) {
                continue;
            }
            $out[] = $this->process($photo, $project);
        }

        return $out;
    }

    /**
     * @param  list<string>  $elements
     */
    private function indexInQdrant(
        Project $project,
        ReportPhotoAttachment $photo,
        int $sequence,
        string $description,
        string $diaryEntry,
        string $progressDelta,
        array $elements,
        string $pointId
    ): bool {
        try {
            $collection = $this->collections->fullName('site_reports');
            if (! $this->qdrant->collectionExists($collection)) {
                $this->qdrant->createCollection($collection);
            }

            $text = trim(
                'Građevinska knjiga #'.$sequence."\n"
                .'Projekat: '.$project->name."\n"
                .($photo->taken_at ? 'Datum: '.$photo->taken_at->format('d.m.Y')."\n" : '')
                .'Opis: '.$description."\n"
                .'Dnevnik: '.$diaryEntry."\n"
                .($progressDelta !== '' ? 'Napredak: '.$progressDelta."\n" : '')
                .($elements !== [] ? 'Elementi: '.implode('; ', $elements) : '')
            );

            $vector = $this->embeddings->embed($text);
            if ($vector === []) {
                return false;
            }

            $this->qdrant->upsert($collection, [[
                'id' => $pointId,
                'vector' => $vector,
                'payload' => [
                    'project_id' => (int) $project->id,
                    'document_type' => 'construction_diary_photo',
                    'source' => 'site_photo_ai',
                    'photo_id' => (int) $photo->id,
                    'sequence' => $sequence,
                    'taken_at' => $photo->taken_at?->toIso8601String(),
                    'filename' => $photo->filename,
                    'week_start' => $photo->week_start?->toDateString(),
                    'text' => $text,
                    'description' => $description,
                    'diary_entry' => $diaryEntry,
                    'progress_delta' => $progressDelta,
                    'elements' => $elements,
                    'created_at' => now()->toIso8601String(),
                ],
            ]]);

            return true;
        } catch (Throwable $e) {
            Log::warning('Site photo Qdrant index failed', [
                'photo_id' => $photo->id,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function pointId(int $photoId): string
    {
        $hex = substr(hash('sha256', 'site_photo_diary:'.$photoId), 0, 32);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12)
        );
    }
}
