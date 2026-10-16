<?php

namespace App\Http\Controllers;

use App\Http\Adapter\TenderStorage;
use App\Models\Project;
use App\Models\TenderIzvodjenjeDokument;
use App\Support\PredmerCommercialAccess;
use App\Support\TenderIzvodjenjeDocs;
use Illuminate\Support\Facades\Schema;

class ProjectPredmerPrikazController extends Controller
{
    public function show(Project $project)
    {
        abort_unless(auth()->check(), 403);
        $project->load('tender');
        abort_unless($project->tender, 404, 'Projekat nema tender.');

        $tender = $project->tender;
        $user = auth()->user();
        $canSeePrices = PredmerCommercialAccess::canSeePrices($user);
        $canDefine = TenderIzvodjenjeDocs::canDefine($user);
        $finalPrefix = TenderIzvodjenjeDocs::finalOfferPrefix($tender);

        $oznake = collect();
        if (Schema::hasTable('tender_izvodjenje_dokumenta')) {
            $oznake = TenderIzvodjenjeDokument::query()
                ->where('tender_id', $tender->id)
                ->orderBy('name')
                ->get()
                ->reject(fn (TenderIzvodjenjeDokument $doc) => TenderIzvodjenjeDocs::isInsideFinalOffer($doc->path, $finalPrefix))
                ->values();
        }
        $predmerZaIzvodjenje = $oznake->where('je_predmer', true)->values();
        $zaIzvodjenje = $oznake->where('za_izvodjenje', true)->values();

        $finalFiles = [];
        $finalError = null;
        if ($canSeePrices && $finalPrefix) {
            try {
                $storage = new TenderStorage;
                foreach ($storage->listContentsReliable($finalPrefix, false) as $item) {
                    if (! is_object($item) || ! method_exists($item, 'type') || $item->type() !== 'file') {
                        continue;
                    }
                    $id = method_exists($item, 'extraMetadata') ? ($item->extraMetadata()['id'] ?? null) : null;
                    $finalFiles[] = [
                        'name' => basename((string) $item->path()),
                        'link' => is_string($id) && $id !== ''
                            ? 'https://drive.google.com/file/d/'.$id.'/view'
                            : null,
                    ];
                }
            } catch (\Throwable $e) {
                $finalError = 'Folder finalne ponude trenutno nije učitan.';
            }
        }

        return view('projects.prikaz-predmera', compact(
            'project',
            'tender',
            'canSeePrices',
            'canDefine',
            'finalPrefix',
            'zaIzvodjenje',
            'predmerZaIzvodjenje',
            'finalFiles',
            'finalError',
        ));
    }
}
