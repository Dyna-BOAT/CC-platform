<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessDocumentForAIJob;
use App\Models\AiDocument;
use App\Models\AiDocumentType;
use App\Models\Project;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AiDocumentController extends Controller
{
    public function store(Request $request, QdrantCollectionManager $collections): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string|min:20',
            'document_type' => 'required|string|max:64',
            'custom_type_label' => 'nullable|string|max:120',
            'scope' => 'required|in:global,project',
            'project_id' => 'nullable|integer|exists:projects,id',
            'index_now' => 'nullable|boolean',
        ]);

        $typeSlug = (string) $data['document_type'];
        $typeDef = null;

        if ($typeSlug === '__new__') {
            $label = trim((string) ($data['custom_type_label'] ?? ''));
            if ($label === '') {
                return back()->withInput()->with('error', 'Unesite naziv novog tipa dokumenta.');
            }
            if (! Schema::hasTable('ai_document_types')) {
                return back()->withInput()->with('error', 'Tabela tipova nije migrirana. Pokrenite: php artisan migrate');
            }
            $custom = AiDocumentType::createCustom(
                label: $label,
                requiresProject: ($data['scope'] ?? 'global') === 'project',
                collectionKey: 'documents',
            );
            $typeDef = [
                'slug' => $custom->slug,
                'label' => $custom->label,
                'collection_key' => $custom->collection_key,
                'requires_project' => (bool) $custom->requires_project,
            ];
            $typeSlug = $custom->slug;
        } else {
            $typeDef = AiDocumentType::resolve($typeSlug);
            if ($typeDef === null) {
                return back()->withInput()->with('error', 'Nepoznat tip dokumenta.');
            }
        }

        $scope = (string) $data['scope'];
        $projectId = null;
        if ($scope === 'project') {
            $projectId = (int) ($data['project_id'] ?? 0);
            if ($projectId <= 0) {
                return back()->withInput()->with('error', 'Za ovaj unos izaberite projekat.');
            }
        } elseif (! empty($typeDef['requires_project'])) {
            return back()->withInput()->with('error', 'Tip „'.$typeDef['label'].'” zahteva vezu sa projektom.');
        }

        $collectionKey = (string) ($typeDef['collection_key'] ?? 'documents');
        if (! in_array($collectionKey, QdrantCollectionManager::KEYS, true)) {
            $collectionKey = 'documents';
        }

        // Ensure Qdrant collection exists when indexing immediately
        $collections->ensureAllCollections();

        $externalId = 'manual:'.$typeSlug.':'.Str::slug((string) $data['title']).':'.now()->format('YmdHis');

        $doc = AiDocument::query()->create([
            'project_id' => $projectId,
            'document_type' => $typeSlug,
            'source' => 'manual',
            'external_id' => $externalId,
            'title' => trim((string) $data['title']),
            'content' => trim((string) $data['content']),
            'uploaded_by' => auth()->id(),
            'version' => 1,
            'status' => 'active',
            'collection_key' => $collectionKey,
        ]);

        // Unchecked checkbox is omitted from POST — do NOT default to true.
        $indexNow = $request->boolean('index_now');
        if ($indexNow) {
            try {
                ProcessDocumentForAIJob::dispatchSync($doc->id);
                $msg = 'Dokument #'.$doc->id.' sačuvan i indeksiran u Qdrant ('.$collectionKey.').';
            } catch (\Throwable $e) {
                ProcessDocumentForAIJob::dispatch($doc->id);

                return redirect()
                    ->route('ai.dashboard')
                    ->with('error', 'Dokument #'.$doc->id.' je sačuvan, ali sinkrono indeksiranje nije uspelo ('.$e->getMessage().'). Poslat je u red za kasniju obradu — potreban je queue worker i dostupan Ollama embeddings.');
            }
        } else {
            ProcessDocumentForAIJob::dispatch($doc->id);
            $msg = 'Dokument #'.$doc->id.' sačuvan. Indeksiranje je u redu (queue) — potreban je `docker compose --profile queue up -d queue` i dostupan Ollama na '.config('ai.ollama.base_url').'.';
        }

        return redirect()->route('ai.dashboard')->with('success', $msg);
    }
}
