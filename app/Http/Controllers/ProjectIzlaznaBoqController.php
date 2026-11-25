<?php

namespace App\Http\Controllers;

use App\Models\PredmerPrepareDraft;
use App\Models\PredmerPrepareDraftSource;
use App\Models\Project;
use App\Services\Predmer\IzlaznaPonudaBoqResolver;
use App\Services\Predmer\PredmerLocalUploadService;
use App\Services\Predmer\PredmerPrepareForAiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProjectIzlaznaBoqController extends Controller
{
    public function status(Project $project, IzlaznaPonudaBoqResolver $resolver)
    {
        $resolved = $resolver->resolve($project);

        return response()->json([
            'tender_id' => $resolved['tender']?->id,
            'tender_name' => $resolved['tender']?->name,
            'ponuda_id' => $resolved['ponuda']?->id,
            'verzija_br' => $resolved['ponuda']?->verzija_br,
            'drive_prefix' => $resolved['drive_prefix'],
            'predmer' => $this->publicFile($resolved['predmer']),
            'predracun' => $this->publicFile($resolved['predracun']),
            'zip' => $resolved['zip'],
            'existing_drafts' => $this->existingDrafts((int) $project->id),
        ]);
    }

    public function import(
        Request $request,
        Project $project,
        IzlaznaPonudaBoqResolver $resolver,
        PredmerLocalUploadService $localUpload,
        PredmerPrepareForAiService $prepareService
    ) {
        $resolved = $resolver->resolve($project);
        if (! $resolved['ponuda']) {
            return redirect()
                ->back()
                ->with('error', 'Nema prihvaćene izlazne tenderske ponude za ovaj projekat.');
        }

        $copied = 0;
        $disk = Storage::disk('local');
        $dir = $localUpload->relativeDir($project);
        $disk->makeDirectory($dir);

        foreach (['predmer', 'predracun'] as $kind) {
            $file = $resolved[$kind] ?? null;
            if (! is_array($file) || ! ($file['exists'] ?? false) || empty($file['absolute'])) {
                continue;
            }

            $original = $file['original_name']
                ?: basename((string) ($file['relative'] ?? 'boq.xlsx'));
            $safe = preg_replace('/[^A-Za-z0-9._\- ()čćžšđČĆŽŠĐ]+/u', '_', $original) ?: ($kind.'.xlsx');
            $storedName = (string) Str::uuid().'__izlazna_'.$kind.'__'.$safe;
            $targetRel = $dir.'/'.$storedName;
            $disk->put($targetRel, file_get_contents($file['absolute']));
            $copied++;
        }

        if ($copied === 0 && is_array($resolved['zip'] ?? null) && ($resolved['zip']['exists'] ?? false) && ! empty($resolved['zip']['relative'])) {
            $zipAbs = $disk->path($resolved['zip']['relative']);
            if (is_file($zipAbs)) {
                $safe = 'izlazna_ponuda_v'.($resolved['ponuda']->verzija_br ?? '').'.zip';
                $storedName = (string) Str::uuid().'__'.$safe;
                $disk->put($dir.'/'.$storedName, file_get_contents($zipAbs));
                $copied++;
            }
        }

        if ($copied === 0) {
            return redirect()
                ->back()
                ->with('error', 'Predmer/predračun fajlovi nisu pronađeni na disk draftu izlazne ponude. Proverite ZIP / Drive folder.');
        }

        try {
            $payload = $prepareService->prepare($project, false);
        } catch (\Throwable $e) {
            return redirect()
                ->back()
                ->with('error', 'Fajlovi su kopirani, ali parsiranje nije uspelo: '.$e->getMessage());
        }

        $meta = (array) ($payload['meta'] ?? []);
        $meta['source'] = 'izlazna_ponuda';
        $meta['tender_ponuda_id'] = $resolved['ponuda']->id;
        $meta['document_type'] = 'predmer';
        $payload['meta'] = $meta;
        $rows = array_values($payload['rows'] ?? []);

        $version = (int) PredmerPrepareDraft::query()
            ->where('project_id', $project->id)
            ->where('document_type', 'predmer')
            ->max('version_no') + 1;

        $attrs = [
            'project_id' => $project->id,
            'user_id' => $request->user()->id,
            'document_type' => 'predmer',
            'version_no' => max(1, $version),
            'status' => 'draft',
            'row_count' => count($rows),
            'source_count' => $copied,
            'payload' => $payload,
            'lista_ponuda_id' => null,
            'ponuda_dokument_id' => null,
        ];
        if (Schema::hasColumn('predmer_prepare_drafts', 'tender_ponuda_id')) {
            $attrs['tender_ponuda_id'] = $resolved['ponuda']->id;
        }

        $draft = PredmerPrepareDraft::create($attrs);
        if (method_exists($draft, 'syncNormalizedRowsFromPayload')) {
            $draft->syncNormalizedRowsFromPayload();
        }

        if (Schema::hasTable('predmer_prepare_draft_sources')) {
            PredmerPrepareDraftSource::create([
                'predmer_prepare_draft_id' => $draft->id,
                'source_key' => 'izlazna_ponuda',
                'source_file' => 'Izlazna ponuda v'.$resolved['ponuda']->verzija_br,
                'source_label' => 'Prihvaćena izlazna TenderPonuda #'.$resolved['ponuda']->id,
                'file_path' => $dir,
                'row_count' => count($rows),
                'sort_order' => 0,
                'meta' => [
                    'tender_ponuda_id' => $resolved['ponuda']->id,
                    'copied_files' => $copied,
                ],
            ]);
        }

        return redirect()
            ->route('dinamika.predmer-prepare.draft', [$project, $draft])
            ->with('success', 'Uvezen predmer/predračun iz izlazne ponude ('.$copied.' fajl(ova), '.count($rows).' redova). Potvrdite draft.');
    }

    /**
     * @param  array{relative:?string,absolute:?string,original_name:?string,exists:bool}|null  $file
     * @return array{relative:?string,original_name:?string,exists:bool}|null
     */
    private function publicFile(?array $file): ?array
    {
        if ($file === null) {
            return null;
        }

        return [
            'relative' => $file['relative'] ?? null,
            'original_name' => $file['original_name'] ?? null,
            'exists' => (bool) ($file['exists'] ?? false),
        ];
    }

    /**
     * @return list<array{id:int,document_type:string,status:string,row_count:int}>
     */
    private function existingDrafts(int $projectId): array
    {
        if (! Schema::hasTable('predmer_prepare_drafts')) {
            return [];
        }

        return PredmerPrepareDraft::query()
            ->where('project_id', $projectId)
            ->whereIn('document_type', ['predmer', 'predracun'])
            ->orderByDesc('id')
            ->limit(10)
            ->get(['id', 'document_type', 'status', 'row_count'])
            ->map(fn (PredmerPrepareDraft $d) => [
                'id' => (int) $d->id,
                'document_type' => (string) $d->document_type,
                'status' => (string) $d->status,
                'row_count' => (int) $d->row_count,
            ])
            ->all();
    }
}
