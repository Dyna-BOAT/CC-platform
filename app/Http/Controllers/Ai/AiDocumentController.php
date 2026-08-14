<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessDocumentForAIJob;
use App\Jobs\ProcessNormativPdfBatchJob;
use App\Models\AiDocument;
use App\Models\AiDocumentType;
use App\Models\NormativDocument;
use App\Services\AI\Qdrant\QdrantCollectionManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AiDocumentController extends Controller
{
    public function store(Request $request, QdrantCollectionManager $collections): RedirectResponse
    {
        $maxKilobytes = max(1024, (int) config('ai.normativi.max_upload_mb', 120) * 1024);

        $data = $request->validate([
            'title' => 'nullable|string|max:255',
            'content' => 'nullable|string|min:20',
            'pdf' => ['nullable', 'file', 'mimes:pdf', 'max:'.$maxKilobytes],
            'document_type' => 'required|string|max:64',
            'custom_type_label' => 'nullable|string|max:120',
            'scope' => 'required|in:global,project',
            'project_id' => 'nullable|integer|exists:projects,id',
            'index_now' => 'nullable|boolean',
            'edition' => 'nullable|string|max:120',
            'publication_year' => 'nullable|integer|min:1800|max:'.(date('Y') + 1),
            'notes' => 'nullable|string|max:2000',
        ]);

        $hasPdf = $request->hasFile('pdf');
        $content = trim((string) ($data['content'] ?? ''));

        if (! $hasPdf && mb_strlen($content) < 20) {
            return back()->withInput()->with(
                'error',
                'Unesite tekst (copy-paste) ili dodajte PDF prilog. Za skenirane dokumente koristite PDF.'
            );
        }

        // Sken / PDF bez copy-paste → OCR pipeline normativa (prilog + Qdrant).
        if ($hasPdf) {
            return $this->storePdfAttachment($request, $data);
        }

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

        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            return back()->withInput()->with('error', 'Unesite naslov dokumenta.');
        }

        $collections->ensureAllCollections();

        $externalId = 'manual:'.$typeSlug.':'.Str::slug($title).':'.now()->format('YmdHis');

        $doc = AiDocument::query()->create([
            'project_id' => $projectId,
            'document_type' => $typeSlug,
            'source' => 'manual',
            'external_id' => $externalId,
            'title' => $title,
            'content' => $content,
            'uploaded_by' => auth()->id(),
            'version' => 1,
            'status' => 'active',
            'collection_key' => $collectionKey,
        ]);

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

    /**
     * @param  array<string, mixed>  $data
     */
    private function storePdfAttachment(Request $request, array $data): RedirectResponse
    {
        $file = $request->file('pdf');
        if (! $file) {
            return back()->withInput()->with('error', 'PDF prilog nije prosleđen.');
        }

        $hash = hash_file('sha256', $file->getRealPath());
        $existing = NormativDocument::query()->where('file_hash', $hash)->first();
        if ($existing) {
            return redirect()
                ->route('ai.normativi.index')
                ->with('error', 'Ovaj PDF već postoji kao prilog #'.$existing->id.' („'.$existing->original_name.'”).');
        }

        $originalName = $file->getClientOriginalName();
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            $title = trim((string) pathinfo($originalName, PATHINFO_FILENAME)) ?: 'Normativ PDF';
        }

        $storedPath = Storage::disk('local')->putFileAs(
            'ai/normativi',
            $file,
            $hash.'.pdf'
        );
        if (! $storedPath) {
            return back()->withInput()->with('error', 'PDF „'.$originalName.'” nije mogao biti sačuvan.');
        }

        $document = NormativDocument::query()->create([
            'title' => $title,
            'original_name' => $originalName,
            'file_path' => $storedPath,
            'file_hash' => $hash,
            'mime_type' => $file->getMimeType() ?: 'application/pdf',
            'file_size' => $file->getSize(),
            'edition' => $data['edition'] ?? null,
            'publication_year' => isset($data['publication_year']) ? (int) $data['publication_year'] : null,
            'notes' => $data['notes'] ?? null,
            'status' => 'queued',
            'uploaded_by' => auth()->id(),
        ]);

        ProcessNormativPdfBatchJob::dispatch($document->id);

        return redirect()
            ->route('ai.normativi.index')
            ->with(
                'success',
                'PDF prilog „'.$originalName.'” je sačuvan (#'.$document->id.'). '
                .'OCR radi u pozadini — tekst nije potreban za copy-paste. '
                .'Možete otvoriti ili preuzeti prilog u listi normativa.'
            );
    }
}
