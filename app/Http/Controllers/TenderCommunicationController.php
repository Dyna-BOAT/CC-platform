<?php

namespace App\Http\Controllers;

use App\Models\CommunicationPlan;
use App\Models\KontaktOsoba;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\Tender;
use App\Services\Communication\PartnerMailContact;
use App\Services\Project\PodizvodjacKontaktDirectoryService;
use App\Support\TenderTeamAccess;
use Illuminate\Http\Request;

class TenderCommunicationController extends Controller
{
    public function show(Tender $tender)
    {
        $this->abortUnlessCanOpen($tender);

        $project = Project::query()->where('tender_id', $tender->id)->first();
        $contacts = CommunicationPlan::query()
            ->where('tender_id', $tender->id)
            ->whereNull('user_id')
            ->orderBy('company_name')
            ->orderBy('name')
            ->get();

        return view('tenders.komunikacija', [
            'tender' => $tender,
            'project' => $project,
            'contacts' => $contacts,
        ]);
    }

    public function searchPartners(Request $request, Tender $tender, PodizvodjacKontaktDirectoryService $directory)
    {
        $this->abortUnlessCanOpen($tender);

        return response()->json([
            'firme' => $directory->searchFirms((string) $request->query('q', '')),
        ]);
    }

    public function storePartnerContact(Request $request, Tender $tender, PartnerMailContact $contacts)
    {
        $this->abortUnlessCanOpen($tender);

        $added = $this->storeSelectedContacts(
            $request,
            $contacts,
            Project::query()->where('tender_id', $tender->id)->first(),
            $tender
        );

        return back()->with(
            $added > 0 ? 'success' : 'error',
            $added > 0
                ? 'Dodato na listu za mail: '.$added.' kontakt(a) iz poslovnog partnera.'
                : 'Izaberite kontakt osobu koja ima email adresu.'
        );
    }

    public function searchProjectPartners(Request $request, Project $project, PodizvodjacKontaktDirectoryService $directory)
    {
        $this->abortUnlessCanAddToProject($project);

        return response()->json([
            'firme' => $directory->searchFirms((string) $request->query('q', '')),
        ]);
    }

    public function storeProjectPartnerContact(Request $request, Project $project, PartnerMailContact $contacts)
    {
        $this->abortUnlessCanAddToProject($project);

        $tender = $project->tender_id ? Tender::query()->find($project->tender_id) : null;
        $added = $this->storeSelectedContacts($request, $contacts, $project, $tender);

        return back()->with(
            $added > 0 ? 'success' : 'error',
            $added > 0
                ? 'Dodato na listu za mail: '.$added.' kontakt(a) iz poslovnog partnera.'
                : 'Izaberite kontakt osobu koja ima email adresu.'
        );
    }

    private function storeSelectedContacts(Request $request, PartnerMailContact $contacts, ?Project $project, ?Tender $tender): int
    {
        $data = $request->validate([
            'partner_id' => 'required|integer|exists:poslovni_partners,id',
            'kontakt_ids' => 'required|array|min:1',
            'kontakt_ids.*' => 'integer',
        ]);

        $partner = PoslovniPartner::query()->findOrFail((int) $data['partner_id']);
        $ids = collect($data['kontakt_ids'])->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique();
        $rows = KontaktOsoba::query()
            ->where('partner_id', $partner->id)
            ->whereIn('id', $ids)
            ->get();

        $added = 0;
        foreach ($rows as $kontakt) {
            if ($contacts->add($partner, $kontakt, $project, $tender)) {
                $added++;
            }
        }

        return $added;
    }

    private function abortUnlessCanOpen(Tender $tender): void
    {
        $user = auth()->user();
        abort_unless($user, 403);
        abort_unless(
            TenderTeamAccess::canManageUpitiUi($user, $tender)
                || TenderTeamAccess::canManageDocsAndOffersUi($user, $tender)
                || TenderTeamAccess::userInTenderTeam($user, $tender)
                || TenderTeamAccess::canManageTenderUi($user, $tender),
            403,
            'Nemate pristup komunikaciji za ovaj tender.'
        );
    }

    private function abortUnlessCanAddToProject(Project $project): void
    {
        abort_unless(auth()->user(), 403);
        abort_unless(
            \App\Support\CommunicationMatrixAccess::canAddContact(auth()->user(), $project),
            403,
            'Nemate dozvolu da dodate kontakt za mail.'
        );
    }
}
