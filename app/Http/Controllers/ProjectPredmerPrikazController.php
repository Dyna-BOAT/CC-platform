<?php

namespace App\Http\Controllers;

use App\Http\Adapter\TenderStorage;
use App\Models\Project;
use App\Models\TenderIzvodjenjeDokument;
use App\Services\Predmer\PredmerWorkbookPriceMask;
use App\Support\PredmerCommercialAccess;
use App\Support\TenderIzvodjenjeDocs;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ProjectPredmerPrikazController extends Controller
{
    public function show(Project $project)
    {
        abort_unless(auth()->check(), 403);
        $project->load('tender');
        abort_unless($project->tender, 404, 'Projekat nema tender.');

        $tender = $project->tender;
        $user = auth()->user();
        $hideOutgoingPrices = PredmerCommercialAccess::seesApprovedOfferWithoutOutgoingPrices($user);
        $canSeePrices = PredmerCommercialAccess::canSeePrices($user) && ! $hideOutgoingPrices;
        $canDefine = TenderIzvodjenjeDocs::canDefine($user);
        $finalPrefix = TenderIzvodjenjeDocs::finalOfferPrefix($tender);
        $approvedZip = TenderIzvodjenjeDocs::approvedZipPackage($tender);
        unset($approvedZip['relative']);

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
            'hideOutgoingPrices',
            'canDefine',
            'finalPrefix',
            'zaIzvodjenje',
            'predmerZaIzvodjenje',
            'finalFiles',
            'finalError',
            'approvedZip',
        ));
    }

    public function downloadApproved(Project $project)
    {
        abort_unless(auth()->check(), 403);
        $user = auth()->user();
        abort_unless(
            PredmerCommercialAccess::seesApprovedOfferWithoutOutgoingPrices($user)
                || PredmerCommercialAccess::canSeePrices($user),
            403,
            'Pregled bez izlaznih cena nije dozvoljen za ovaj nalog.'
        );
        $project->load('tender');
        abort_unless($project->tender, 404, 'Projekat nema tender.');

        $package = TenderIzvodjenjeDocs::approvedZipPackage($project->tender);
        $relative = $package['relative'] ?? null;
        abort_unless(is_string($relative) && $relative !== '', 404, 'Odobrena izlazna ponuda nema sačuvan ZIP.');

        $source = Storage::disk('local')->path($relative);
        abort_unless(is_file($source), 404, 'ZIP odobrene izlazne ponude nije na disku.');

        $tmp = tempnam(sys_get_temp_dir(), 'izl');
        if ($tmp === false) {
            abort(500, 'Pregled bez cena trenutno nije spreman.');
        }
        $dest = $tmp.'.zip';
        @unlink($tmp);
        if (! copy($source, $dest)) {
            abort(500, 'Pregled bez cena trenutno nije spreman.');
        }

        try {
            app(PredmerWorkbookPriceMask::class)->maskPath($dest);
        } catch (\Throwable $e) {
            @unlink($dest);
            abort(500, 'Pregled bez cena trenutno nije spreman.');
        }

        $name = 'bez-cena-'.preg_replace('/[^\w.\-]+/u', '-', (string) ($package['name'] ?: 'odobrena-izlazna-ponuda.zip'));

        return response()->download($dest, $name)->deleteFileAfterSend(true);
    }
}
