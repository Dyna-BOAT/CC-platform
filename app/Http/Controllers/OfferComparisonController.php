<?php

namespace App\Http\Controllers;

use App\Jobs\RunOfferComparisonJob;
use App\Models\OfferComparison;
use App\Models\OfferComparisonBid;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\Tender;
use App\Services\OfferComparison\OfferComparisonRunner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class OfferComparisonController extends Controller
{
    public function index(Request $request)
    {
        $this->ensureTables();

        $tenderId = $request->integer('tender_id') ?: null;
        $projectId = $request->integer('project_id') ?: null;

        $query = OfferComparison::query()
            ->with(['user:id,name', 'tender:id,name', 'project:id,name', 'bids'])
            ->latest();

        if ($tenderId) {
            $query->where('tender_id', $tenderId);
        }
        if ($projectId) {
            $query->where('project_id', $projectId);
        }

        $comparisons = $query->paginate(20)->withQueryString();
        $tender = $tenderId ? Tender::find($tenderId) : null;
        $project = $projectId ? Project::find($projectId) : ($tender?->project);

        return view('offer-comparison.index', compact('comparisons', 'tender', 'project', 'tenderId', 'projectId'));
    }

    public function create(Request $request)
    {
        $this->ensureTables();

        $tenderId = $request->integer('tender_id') ?: null;
        $projectId = $request->integer('project_id') ?: null;
        $tender = $tenderId ? Tender::find($tenderId) : null;
        $project = $projectId ? Project::find($projectId) : ($tender?->project);
        $partners = PoslovniPartner::query()->visibleInLists()->orderBy('naziv')->limit(500)->get(['id', 'naziv', 'pib']);

        return view('offer-comparison.create', compact('tender', 'project', 'tenderId', 'projectId', 'partners'));
    }

    public function store(Request $request, OfferComparisonRunner $runner)
    {
        $this->ensureTables();

        $data = $request->validate([
            'title' => 'nullable|string|max:255',
            'tender_id' => 'nullable|exists:tenders,id',
            'project_id' => 'nullable|exists:projects,id',
            'predmer_drive_url' => 'nullable|string|max:1000',
            'predmer_file' => 'nullable|file|mimes:xlsx,xls,xlsm,csv|max:51200',
            'bids' => 'required|array|min:1|max:10',
            'bids.*.label' => 'nullable|string|max:255',
            'bids.*.poslovni_partner_id' => 'nullable|exists:poslovni_partners,id',
            'bids.*.drive_url' => 'nullable|string|max:1000',
            'bids.*.file' => 'nullable|file|mimes:xlsx,xls,xlsm,csv|max:51200',
            'run_async' => 'nullable|boolean',
        ]);

        $predmerFileId = OfferComparisonRunner::extractDriveFileId($data['predmer_drive_url'] ?? null);
        $hasPredmerUpload = $request->hasFile('predmer_file');
        if (! $predmerFileId && ! $hasPredmerUpload) {
            return back()->withInput()->with('error', 'Dodaj predmer: Drive link ili Excel upload.');
        }

        $bidRows = [];
        foreach ($data['bids'] as $i => $bid) {
            $fid = OfferComparisonRunner::extractDriveFileId($bid['drive_url'] ?? null);
            $hasFile = $request->hasFile("bids.$i.file");
            if (! $fid && ! $hasFile) {
                return back()->withInput()->with('error', 'Svaka ponuda mora imati Drive link ili Excel fajl (red #'.($i + 1).').');
            }
            $bidRows[] = [
                'index' => $i,
                'label' => $bid['label'] ?? null,
                'poslovni_partner_id' => $bid['poslovni_partner_id'] ?? null,
                'drive_file_id' => $fid,
                'drive_url' => $bid['drive_url'] ?? null,
                'has_file' => $hasFile,
            ];
        }

        $tenderId = $data['tender_id'] ?? null;
        $projectId = $data['project_id'] ?? null;
        if (! $projectId && $tenderId) {
            $projectId = Project::where('tender_id', $tenderId)->value('id');
        }

        $comparison = OfferComparison::create([
            'project_id' => $projectId,
            'tender_id' => $tenderId,
            'user_id' => Auth::id(),
            'title' => $data['title'] ?: ('Poređenje '.now()->format('d.m.Y H:i')),
            'predmer_drive_file_id' => $predmerFileId,
            'predmer_url' => $data['predmer_drive_url'] ?? null,
            'predmer_name' => $hasPredmerUpload ? $request->file('predmer_file')->getClientOriginalName() : null,
            'status' => 'draft',
        ]);

        $localPaths = [];
        try {
            if ($hasPredmerUpload) {
                $localPaths['predmer'] = $runner->storeUploadedTemp($request->file('predmer_file'));
            }

            foreach ($bidRows as $order => $row) {
                $bid = OfferComparisonBid::create([
                    'offer_comparison_id' => $comparison->id,
                    'poslovni_partner_id' => $row['poslovni_partner_id'],
                    'label' => $row['label'],
                    'drive_file_id' => $row['drive_file_id'],
                    'file_url' => $row['drive_url'],
                    'file_name' => $row['has_file']
                        ? $request->file('bids.'.$row['index'].'.file')->getClientOriginalName()
                        : null,
                    'sort_order' => $order,
                ]);
                if ($row['has_file']) {
                    $localPaths['bid_'.$bid->id] = $runner->storeUploadedTemp(
                        $request->file('bids.'.$row['index'].'.file')
                    );
                }
            }

            $async = (bool) ($data['run_async'] ?? false);
            if ($async) {
                RunOfferComparisonJob::dispatch($comparison->id, $localPaths);
                $comparison->update(['status' => 'processing']);

                return redirect()
                    ->route('offer-comparison.show', $comparison)
                    ->with('success', 'Poređenje je u redu čekanja.');
            }

            $runner->run($comparison, $localPaths);
            foreach ($localPaths as $p) {
                if (is_file($p)) {
                    @unlink($p);
                }
            }

            return redirect()
                ->route('offer-comparison.show', $comparison)
                ->with('success', 'Poređenje je spremno.');
        } catch (\Throwable $e) {
            foreach ($localPaths as $p) {
                if (is_file($p)) {
                    @unlink($p);
                }
            }
            $comparison->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);

            return redirect()
                ->route('offer-comparison.show', $comparison)
                ->with('error', 'Greška: '.$e->getMessage());
        }
    }

    public function show(OfferComparison $comparison)
    {
        $this->ensureTables();

        $comparison->load([
            'user:id,name',
            'tender:id,name',
            'project:id,name',
            'bids.partner:id,naziv',
            'lines.values',
        ]);

        return view('offer-comparison.show', compact('comparison'));
    }

    public function rerun(OfferComparison $comparison, OfferComparisonRunner $runner)
    {
        $this->ensureTables();

        try {
            $runner->run($comparison->fresh(['bids']));

            return back()->with('success', 'Poređenje je ponovo izračunato.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Greška: '.$e->getMessage());
        }
    }

    private function ensureTables(): void
    {
        if (! Schema::hasTable('offer_comparisons')) {
            abort(503, 'Tabela offer_comparisons nije kreirana — pokreni migracije (php artisan migrate).');
        }
    }
}
