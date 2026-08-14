<?php

namespace App\Http\Controllers\Ai;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessNormativPdfBatchJob;
use App\Models\NormativDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NormativDocumentController extends Controller
{
    public function index(): View
    {
        $documents = NormativDocument::query()
            ->with('uploader:id,name')
            ->orderByDesc('id')
            ->paginate(50);

        return view('ai.normativi.index', [
            'documents' => $documents,
            'maxUploadMb' => (int) config('ai.normativi.max_upload_mb', 120),
            'maxFiles' => (int) config('ai.normativi.max_files_per_upload', 20),
            'batchPages' => (int) config('ai.normativi.ocr_batch_pages', 80),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $maxFiles = max(1, (int) config('ai.normativi.max_files_per_upload', 20));
        $maxKilobytes = max(1024, (int) config('ai.normativi.max_upload_mb', 120) * 1024);
        $data = $request->validate([
            'documents' => ['required', 'array', 'min:1', 'max:'.$maxFiles],
            'documents.*' => ['required', 'file', 'mimes:pdf', 'max:'.$maxKilobytes],
            'edition' => ['nullable', 'string', 'max:120'],
            'publication_year' => ['nullable', 'integer', 'min:1800', 'max:'.(date('Y') + 1)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $created = 0;
        $duplicates = [];

        foreach ($request->file('documents', []) as $file) {
            $hash = hash_file('sha256', $file->getRealPath());
            $existing = NormativDocument::query()->where('file_hash', $hash)->first();
            if ($existing) {
                $duplicates[] = $file->getClientOriginalName();

                continue;
            }

            $originalName = $file->getClientOriginalName();
            $storedPath = Storage::disk('local')->putFileAs(
                'ai/normativi',
                $file,
                $hash.'.pdf'
            );
            if (! $storedPath) {
                return back()->with('error', 'PDF „'.$originalName.'” nije mogao biti sačuvan.');
            }

            $document = NormativDocument::query()->create([
                'title' => trim((string) pathinfo($originalName, PATHINFO_FILENAME)),
                'original_name' => $originalName,
                'file_path' => $storedPath,
                'file_hash' => $hash,
                'mime_type' => $file->getMimeType() ?: 'application/pdf',
                'file_size' => $file->getSize(),
                'edition' => $data['edition'] ?? null,
                'publication_year' => $data['publication_year'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'queued',
                'uploaded_by' => auth()->id(),
            ]);

            ProcessNormativPdfBatchJob::dispatch($document->id);
            $created++;
        }

        if ($created === 0) {
            return back()->with(
                'error',
                'Nijedan novi PDF nije dodat. Svi izabrani fajlovi već postoje u bazi.'
            );
        }

        $message = "Dodato PDF normativa: {$created}. OCR obrada je poslata u red.";
        if ($duplicates !== []) {
            $message .= ' Preskočeni duplikati: '.implode(', ', $duplicates).'.';
        }

        return redirect()->route('ai.normativi.index')->with('success', $message);
    }

    public function retry(NormativDocument $normativ): RedirectResponse
    {
        if (in_array($normativ->status, ['ocr_processing', 'indexing'], true)) {
            return back()->with('error', 'Dokument se trenutno obrađuje.');
        }

        $normativ->update([
            'status' => 'queued',
            'error' => null,
            'processed_at' => null,
        ]);
        ProcessNormativPdfBatchJob::dispatch($normativ->id);

        return back()->with('success', 'Ponovna obrada dokumenta #'.$normativ->id.' je poslata u red.');
    }

    /** Otvori originalni PDF prilog u pregledaču. */
    public function show(NormativDocument $normativ): StreamedResponse
    {
        return $this->streamPdf($normativ, inline: true);
    }

    /** Preuzmi originalni PDF prilog. */
    public function download(NormativDocument $normativ): StreamedResponse
    {
        return $this->streamPdf($normativ, inline: false);
    }

    private function streamPdf(NormativDocument $normativ, bool $inline): StreamedResponse
    {
        if (! Storage::disk('local')->exists($normativ->file_path)) {
            abort(404, 'PDF prilog nije pronađen.');
        }

        $filename = $normativ->original_name ?: ($normativ->title.'.pdf');
        $headers = [
            'Content-Type' => $normativ->mime_type ?: 'application/pdf',
        ];

        if ($inline) {
            return Storage::disk('local')->response(
                $normativ->file_path,
                $filename,
                $headers,
                'inline'
            );
        }

        return Storage::disk('local')->download(
            $normativ->file_path,
            $filename,
            $headers
        );
    }
}
