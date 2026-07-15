<?php

namespace App\Http\Controllers\Ponude;

use App\Http\Controllers\Controller;
use App\Models\Kategorije\GrupaRadova;
use App\Models\ListaPonuda;
use App\Models\PoslovniPartner;
use App\Models\Tender;
use App\Services\Ponude\ListaPonudaSearchService;
use App\Services\Ponude\UlaznePonudeListaSyncService;
use Illuminate\Http\Request;

class PretragaPonudaController extends Controller
{
    public function __construct(
        private readonly ListaPonudaSearchService $searchService,
    ) {}

    public function pretrazi(Request $request, $tenderID)
    {
        $query = ListaPonuda::where('tender_id', $tenderID)
            ->with([
                'project',
                'poslovniPartner',
                'user',
                'planUgovaranja',
                'grupaRadova',
                'grupeRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'materijali',
                'documents.poslovniPartner',
            ]);

        $this->searchService->apply($query, $request);

        $ponude = $query->orderBy('created_at', 'desc')
            ->paginate(10);

        $ponude->appends($request->except('page'));

        $poslovniPartneri = PoslovniPartner::query()->visibleInLists()->get();
        $grupeRadova = GrupaRadova::all();
        $tender = Tender::where('id', $tenderID)->first();

        $posiljaoci = \App\Models\User::whereIn('id', function ($q) use ($tenderID) {
            $q->select('user_id')
                ->from('lista_ponudas')
                ->where('tender_id', $tenderID)
                ->whereNotNull('user_id');
        })
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        $importPreview = null;
        try {
            $importPreview = app(UlaznePonudeListaSyncService::class)->preview($tender);
        } catch (\Throwable $e) {
            \Log::warning('Ulazne ponude preview failed', ['tender_id' => $tenderID, 'error' => $e->getMessage()]);
        }

        $failedEmailCount = ListaPonuda::where('tender_id', $tenderID)
            ->whereIn('email_status', [
                ListaPonuda::EMAIL_STATUS_NIJE_POSLATO,
                ListaPonuda::EMAIL_STATUS_DELIMICNO,
            ])
            ->count();

        return view('ponuda.lista', compact('tender', 'ponude', 'poslovniPartneri', 'grupeRadova', 'posiljaoci', 'importPreview', 'failedEmailCount'));
    }
}
