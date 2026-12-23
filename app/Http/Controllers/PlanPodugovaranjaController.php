<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\PlanUgovaranja;
use App\Models\UgovorPodizvodjac;
use App\Models\AnexUgovorPodizvodjac;
use App\Models\PlanUgovaranjaFile;
use App\Models\DinamikaIzvodjenja;
use App\Models\PonudaDokument;
use App\Models\ListaPonuda;
use App\Models\Project;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use App\Models\DinamikaPlanLink;
use App\Exports\PlanPodugovaranjaExport;
use App\Exports\AzuriranjeUgovaranjaExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Carbon;

class PlanPodugovaranjaController extends Controller
{
    private const DRIVE_UGOVORI_PODIZVODJACI = '1.0 Administracija/1.04 Ugovori/Podizvođači';

    private const DRIVE_ANEKSI_PODIZVODJACI = '1.0 Administracija/1.04 Ugovori/Podizvođači/Aneksi';

    /**
     * "64.344,00" / "64344.00" → float za MySQL decimal.
     */
    private static function parseLocalizedDecimal($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (! is_string($value) && is_numeric($value)) {
            return (float) $value;
        }
        $v = trim((string) $value);
        $v = str_replace(["\xc2\xa0", ' ', '.'], '', $v);
        $v = str_replace(',', '.', $v);
        $v = preg_replace('/[^0-9.\-]/', '', $v);

        return $v === '' ? null : (float) $v;
    }

    /**
     * @param  list<string>  $keys
     */
    private function mergeLocalizedDecimals(Request $request, array $keys): void
    {
        $merged = [];
        foreach ($keys as $key) {
            if (! $request->exists($key)) {
                continue;
            }
            $raw = $request->input($key);
            if ($raw === null || $raw === '') {
                $merged[$key] = null;
                continue;
            }
            $merged[$key] = self::parseLocalizedDecimal($raw);
        }
        if ($merged !== []) {
            $request->merge($merged);
        }
    }

    private function syncContractStatusesForPlan(int $projectId, int $planId): void
    {
        if ($planId <= 0) {
            return;
        }

        $plan = PlanUgovaranja::where('project_id', $projectId)->where('id', $planId)->first();
        if (! $plan) {
            return;
        }

        $hasContract = UgovorPodizvodjac::where('plan_ugovaranja_id', $planId)->exists();
        $currentPlanStatus = mb_strtolower(trim((string) ($plan->status ?? '')));
        $autoPlanStatuses = ['', 'nije ugovoreno', 'nije_ugovoreno', 'u toku ugovaranja', 'u_postupku', 'na_planu', 'planirano'];

        if ($hasContract && in_array($currentPlanStatus, $autoPlanStatuses, true)) {
            $plan->status = 'ugovoreno';
            $plan->save();
        } elseif (! $hasContract && $currentPlanStatus === 'ugovoreno') {
            $plan->status = 'u toku ugovaranja';
            $plan->save();
        }

    }

    /**
     * Stavke plana koje imaju odobrenu ponudu (Drive, lokalni upload ili odobrena_document_id).
     */
    private function planStavkeSaOdobrenomQuery(int $projectId)
    {
        return PlanUgovaranja::where('project_id', $projectId)
            ->where(function ($q) {
                $q->whereNotNull('odobrena_document_id')
                    ->orWhereNotNull('odobrena_lista_ponuda_id')
                    ->orWhereHas('files', function ($q2) {
                        $q2->where('type', 'odobrena_ponuda');
                    });
            });
    }

    private function planOdobrenaFileLabel(PlanUgovaranjaFile $file): string
    {
        if (!empty($file->google_file_id)) {
            return 'Drive — ' . ($file->filename ?: $file->google_file_id);
        }

        return $file->filename ? basename((string) $file->filename) : ('Fajl #' . $file->id);
    }

    /**
     * Upload ugovora/aneksa na Drive projekta (isto stablo kao ugovor investitora, folder Podizvođači).
     *
     * @return array{id: string, webViewLink: ?string, name: ?string}
     */
    private function uploadPodizvodjacDokumentToDrive(Project $project, $uploadedFile, string $drivePath, ?string $fileName = null): array
    {
        if (empty($project->google_refresh_token)) {
            throw new \RuntimeException('Google Drive nije autorizovan za ovaj projekat. Poveži Google nalog pa pokušaj ponovo.');
        }

        $result = (new GoogleAuthController())->upload(
            $project,
            new Request(),
            $uploadedFile,
            $fileName ?: $uploadedFile->getClientOriginalName(),
            null,
            $drivePath
        );

        $id = null;
        if (is_array($result)) {
            $id = $result['id'] ?? null;
        } elseif (is_object($result)) {
            $id = $result->id ?? null;
        } else {
            $id = $result;
        }

        if (! $id) {
            throw new \RuntimeException('Upload na Google Drive nije vratio file id.');
        }

        return [
            'id' => (string) $id,
            'webViewLink' => is_array($result) ? ($result['webViewLink'] ?? null) : null,
            'name' => is_array($result) ? ($result['name'] ?? null) : ($fileName ?: $uploadedFile->getClientOriginalName()),
        ];
    }

    /**
     * Da li ponuda (lista) pokriva kategorije na stavci plana (grupa / vrsta / pozicija).
     */
    private function listaPonudaMatchesPlan(ListaPonuda $ponuda, PlanUgovaranja $plan): bool
    {
        $planGrupa = (int) ($plan->grupa_radova_id ?? 0);
        if ($planGrupa > 0) {
            $ponudaGrupa = (int) ($ponuda->grupa_radova_id ?? 0);
            $grupeIds = $ponuda->relationLoaded('grupeRadova')
                ? $ponuda->grupeRadova->pluck('id')->map(fn ($v) => (int) $v)
                : $ponuda->grupeRadova()->pluck('grupa_radova_id')->map(fn ($v) => (int) $v);
            $grupaOk = ($ponudaGrupa > 0 && $ponudaGrupa === $planGrupa) || $grupeIds->contains($planGrupa);
            if (!$grupaOk) {
                return false;
            }
        }

        $planVrsta = (int) ($plan->vrsta_radova_id ?? 0);
        if ($planVrsta > 0) {
            $vrstaIds = $ponuda->relationLoaded('vrstaRadova')
                ? $ponuda->vrstaRadova->pluck('id')->map(fn ($v) => (int) $v)
                : $ponuda->vrstaRadova()->pluck('vrsta_radova_id')->map(fn ($v) => (int) $v);
            if ($vrstaIds->isNotEmpty() && !$vrstaIds->contains($planVrsta)) {
                return false;
            }
        }

        $planPoz = (int) ($plan->pozicija_radova_id ?? 0);
        if ($planPoz > 0) {
            $pozIds = $ponuda->relationLoaded('pozicijaRadova')
                ? $ponuda->pozicijaRadova->pluck('id')->map(fn ($v) => (int) $v)
                : $ponuda->pozicijaRadova()->pluck('pozicija_radova_id')->map(fn ($v) => (int) $v);
            if ($pozIds->isNotEmpty() && !$pozIds->contains($planPoz)) {
                return false;
            }
        }

        return true;
    }

    private function ponudaDokumentMatchesPlan(
        PonudaDokument $doc,
        PlanUgovaranja $plan,
        int $projectId,
        ?int $tenderId,
        bool $requireSaglasnost = true
    ): bool {
        if (!(bool) $doc->approved) {
            return false;
        }

        if ($requireSaglasnost && empty($doc->saglasnost_google_file_id)) {
            return false;
        }

        $ponuda = $doc->ponuda;
        if (!$ponuda) {
            return false;
        }

        $inProject = ((int) ($ponuda->project_id ?? 0) === $projectId)
            || ($tenderId && (int) ($ponuda->tender_id ?? 0) === (int) $tenderId);

        if (!$inProject) {
            return false;
        }

        return $this->listaPonudaMatchesPlan($ponuda, $plan);
    }

    /**
     * Partner i naziv za prikaz na ažuriranju podugovaranja (isto kao na kartici plana ugovaranja).
     *
     * @return array{id: ?int, name: string}
     */
    private function partnerFromPlan(PlanUgovaranja $plan): array
    {
        $lista = $plan->relationLoaded('odobrenaListaPonuda')
            ? $plan->odobrenaListaPonuda
            : ($plan->odobrena_lista_ponuda_id
                ? ListaPonuda::with('poslovniPartner')->find($plan->odobrena_lista_ponuda_id)
                : null);

        $doc = $plan->relationLoaded('odobrenaPonuda')
            ? $plan->odobrenaPonuda
            : ($plan->odobrena_document_id
                ? PonudaDokument::with('ponuda.poslovniPartner')->find($plan->odobrena_document_id)
                : null);

        $name = (string) ($plan->kooperant ?? '');
        $id = $plan->poslovni_partner_id ? (int) $plan->poslovni_partner_id : null;

        if ($name === '' && $lista) {
            $name = (string) ($lista->poslovniPartner?->naziv ?? $lista->naziv_ponudjaca ?? '');
            $id = $id ?: ($lista->poslovni_partner_id ? (int) $lista->poslovni_partner_id : null);
        }

        if ($name === '' && $doc?->ponuda) {
            $name = (string) ($doc->ponuda->poslovniPartner?->naziv ?? $doc->ponuda->naziv_ponudjaca ?? '');
            $id = $id ?: ($doc->ponuda->poslovni_partner_id ? (int) $doc->ponuda->poslovni_partner_id : null);
        }

        if ($name === '' && $plan->relationLoaded('poslovniPartner') && $plan->poslovniPartner) {
            $name = (string) ($plan->poslovniPartner->naziv ?? '');
            $id = $id ?: (int) $plan->poslovni_partner_id;
        }

        return ['id' => $id, 'name' => $name];
    }

    private function ponudaDokumentExplicitOnPlan(PonudaDokument $doc, PlanUgovaranja $plan): bool
    {
        if (!empty($plan->odobrena_document_id) && (int) $plan->odobrena_document_id === (int) $doc->id) {
            return true;
        }

        if (!empty($plan->odobrena_lista_ponuda_id) && (int) $plan->odobrena_lista_ponuda_id === (int) ($doc->lista_ponuda_id ?? 0)) {
            return true;
        }

        return false;
    }

    /**
     * Odobreni dokument sa analize ponuda (na planu) — saglasnost nije obavezna za uparivanje fajla.
     */
    private function findApprovedDocumentForPlan(PlanUgovaranja $plan, int $projectId, ?int $tenderId): ?PonudaDokument
    {
        if (!empty($plan->odobrena_document_id)) {
            $doc = PonudaDokument::with(['ponuda.grupeRadova', 'ponuda.vrstaRadova', 'ponuda.pozicijaRadova'])
                ->where('id', $plan->odobrena_document_id)
                ->where('approved', true)
                ->first();

            if ($doc && $this->ponudaDokumentMatchesPlan($doc, $plan, $projectId, $tenderId, false)) {
                return $doc;
            }
        }

        if (empty($plan->odobrena_lista_ponuda_id)) {
            return null;
        }

        $candidates = PonudaDokument::with(['ponuda.grupeRadova', 'ponuda.vrstaRadova', 'ponuda.pozicijaRadova'])
            ->where('lista_ponuda_id', $plan->odobrena_lista_ponuda_id)
            ->where('approved', true)
            ->orderByDesc('id')
            ->get();

        foreach ($candidates as $doc) {
            if ($this->ponudaDokumentMatchesPlan($doc, $plan, $projectId, $tenderId, false)) {
                return $doc;
            }
        }

        return $candidates->first();
    }

    private function firstOrCreateOdobrenaFileForPlan(
        PlanUgovaranja $plan,
        ?string $googleFileId,
        ?string $filename,
        ?PonudaDokument $sourceDoc = null
    ): ?PlanUgovaranjaFile {
        $googleFileId = $googleFileId ? trim($googleFileId) : null;
        $filename = $filename ? trim((string) $filename) : null;

        if ($googleFileId === null && $filename === null) {
            return null;
        }

        $query = PlanUgovaranjaFile::where('plan_ugovaranja_id', $plan->id)
            ->where('type', 'odobrena_ponuda');

        if ($googleFileId) {
            $existing = (clone $query)->where('google_file_id', $googleFileId)->orderByDesc('id')->first();
            if ($existing) {
                return $existing;
            }
        }

        $ponuda = $sourceDoc?->ponuda;
        $fileValue = (float) ($ponuda?->vrednost_radova ?? $plan->vrednost_radova ?? 0);
        $fileCurrency = $ponuda?->valuta_placanja ?? $plan->valuta ?? null;
        if (is_string($fileCurrency) && $fileCurrency !== '') {
            $fileCurrency = strtoupper(trim($fileCurrency));
        } else {
            $fileCurrency = null;
        }

        return PlanUgovaranjaFile::create([
            'plan_ugovaranja_id' => $plan->id,
            'type' => 'odobrena_ponuda',
            'filename' => $filename,
            'google_file_id' => $googleFileId,
            'value' => $fileValue,
            'currency' => $fileCurrency,
        ]);
    }

    /**
     * Kreira plan_ugovaranja_files (odobrena_ponuda) iz odobrene liste/dokumenta na stavci plana ako fali.
     */
    private function syncOdobrenaFilesForPlan(PlanUgovaranja $plan, int $projectId): void
    {
        $project = Project::find($projectId);
        $tenderId = $project?->tender_id;

        $doc = $this->findApprovedDocumentForPlan($plan, $projectId, $tenderId);
        if (!$doc) {
            return;
        }

        $this->firstOrCreateOdobrenaFileForPlan(
            $plan,
            $doc->google_file_id ?: null,
            $doc->filename ?: ('Odobrena ponuda #' . $doc->id),
            $doc
        );

        if (empty($plan->poslovni_partner_id) && !empty($doc->ponuda?->poslovni_partner_id)) {
            $plan->poslovni_partner_id = $doc->ponuda->poslovni_partner_id;
            $plan->save();
        }

        if (empty($plan->kooperant)) {
            $plan->kooperant = $doc->ponuda?->poslovniPartner?->naziv ?? $doc->ponuda?->naziv_ponudjaca;
            $plan->save();
        }
    }

    /**
     * Odobreni fajl na stavci plana mora imati saglasnost i poklapati kategorije radova ponude sa stavkom plana.
     */
    private function odobrenaFileMatchesPlanWithSaglasnost(
        PlanUgovaranjaFile $file,
        PlanUgovaranja $plan,
        int $projectId,
        ?int $tenderId
    ): bool {
        if ((int) $file->plan_ugovaranja_id !== (int) $plan->id) {
            return false;
        }

        if (!empty($plan->odobrena_document_id)) {
            $planDoc = $plan->relationLoaded('odobrenaPonuda')
                ? $plan->odobrenaPonuda
                : PonudaDokument::with(['ponuda.grupeRadova', 'ponuda.vrstaRadova', 'ponuda.pozicijaRadova'])->find($plan->odobrena_document_id);

            if ($planDoc && $this->ponudaDokumentMatchesPlan($planDoc, $plan, $projectId, $tenderId, false)) {
                if (!empty($file->google_file_id) && !empty($planDoc->google_file_id)) {
                    return $file->google_file_id === $planDoc->google_file_id;
                }

                return true;
            }
        }

        if (!empty($file->google_file_id)) {
            $doc = PonudaDokument::with(['ponuda.grupeRadova', 'ponuda.vrstaRadova', 'ponuda.pozicijaRadova'])
                ->where('google_file_id', $file->google_file_id)
                ->where('approved', true)
                ->first();

            if ($doc) {
                $requireSaglasnost = !$this->ponudaDokumentExplicitOnPlan($doc, $plan);
                if ($this->ponudaDokumentMatchesPlan($doc, $plan, $projectId, $tenderId, $requireSaglasnost)) {
                    return true;
                }
            }
        }

        if (!empty($plan->odobrena_lista_ponuda_id) && !empty($file->filename)) {
            return true;
        }

        return false;
    }

    /**
     * Sve odobrene ponude (fajlovi) na stavci koje odgovaraju kategorijama radova (saglasnost ili eksplicitna veza sa planom).
     */
    private function eligibleOdobrenaFileIdsForPlan(int $planId, int $projectId): array
    {
        $plan = PlanUgovaranja::where('project_id', $projectId)
            ->where('id', $planId)
            ->with([
                'odobrenaPonuda.ponuda.grupeRadova',
                'odobrenaPonuda.ponuda.vrstaRadova',
                'odobrenaPonuda.ponuda.pozicijaRadova',
                'odobrenaListaPonuda.poslovniPartner',
            ])
            ->first();

        if (!$plan) {
            return [];
        }

        $this->syncOdobrenaFilesForPlan($plan, $projectId);

        $project = Project::find($projectId);
        $tenderId = $project?->tender_id;

        $takenIds = UgovorPodizvodjac::whereNotNull('odobrena_ponuda_file_id')
            ->pluck('odobrena_ponuda_file_id')
            ->all();

        $files = PlanUgovaranjaFile::where('plan_ugovaranja_id', $planId)
            ->where('type', 'odobrena_ponuda')
            ->when(!empty($takenIds), fn ($q) => $q->whereNotIn('id', $takenIds))
            ->orderByDesc('id')
            ->get();

        $eligible = [];
        foreach ($files as $file) {
            if ($this->odobrenaFileMatchesPlanWithSaglasnost($file, $plan, $projectId, $tenderId)) {
                $eligible[] = (int) $file->id;
            }
        }

        return $eligible;
    }

    /**
     * Automatski izbor samo ako postoji tačno jedna odobrena ponuda sa saglasnošću za kategorije stavke plana.
     */
    private function resolveOdobrenaFileIdForPlan(int $planId, int $projectId): ?int
    {
        $eligible = $this->eligibleOdobrenaFileIdsForPlan($planId, $projectId);

        return count($eligible) === 1 ? $eligible[0] : null;
    }

    /**
     * Odobreni PonudaDokument ID-jevi za koje već postoji ugovor na stavci plana.
     *
     * @return list<int>
     */
    private function zauzetiOdobrenaDocumentIdsForProject(int $projectId): array
    {
        return PlanUgovaranja::where('project_id', $projectId)
            ->whereNotNull('odobrena_document_id')
            ->whereHas('ugovoriPodizvodjaca')
            ->pluck('odobrena_document_id')
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Ponude sa dokumentom za projekat/tender — za listu na ažuriranju ugovaranja / odobrene ponude.
     * Uključuje sve dokumente koji imaju fajl (Drive ili lokalni naziv), plus već approved/finalna/vezane na plan.
     * Saglasnost nije obavezna.
     */
    private function fetchOdobrenePonudeSaSaglasnoscuForProject(int $projectId, ?int $tenderId): Collection
    {
        $scopePonuda = function ($q) use ($projectId, $tenderId) {
            $q->where(function ($q2) use ($projectId, $tenderId) {
                $q2->where('project_id', $projectId);
                if ($tenderId) {
                    $q2->orWhere('tender_id', $tenderId);
                }
            });
        };

        // Sve ponude koje imaju dodat dokument (fajl) — mogu biti odobrene / uparene.
        $byDokument = PonudaDokument::query()
            ->where(function ($q) {
                $q->where(function ($q2) {
                    $q2->whereNotNull('google_file_id')->where('google_file_id', '<>', '');
                })->orWhere(function ($q2) {
                    $q2->whereNotNull('filename')->where('filename', '<>', '');
                });
            })
            ->whereHas('ponuda', $scopePonuda)
            ->pluck('id');

        $byApproved = PonudaDokument::query()
            ->where('approved', true)
            ->whereHas('ponuda', $scopePonuda)
            ->pluck('id');

        $byFinalna = PonudaDokument::query()
            ->whereHas('ponuda', function ($q) use ($scopePonuda) {
                $scopePonuda($q);
                $q->where(function ($q2) {
                    $q2->where('finalna', 'yes')
                        ->orWhere('finalna', 'da')
                        ->orWhere('finalna', 1)
                        ->orWhere('finalna', '1');
                });
            })
            ->pluck('id');

        $byPlan = PlanUgovaranja::where('project_id', $projectId)
            ->whereNotNull('odobrena_document_id')
            ->pluck('odobrena_document_id');

        $ids = $byDokument->merge($byApproved)->merge($byFinalna)->merge($byPlan)->unique()->filter()->values()->all();

        if (empty($ids)) {
            return collect();
        }

        return PonudaDokument::whereIn('id', $ids)
            ->with([
                'ponuda.poslovniPartner',
                'ponuda.grupaRadova',
                'ponuda.grupeRadova',
                'ponuda.vrstaRadova',
                'ponuda.pozicijaRadova',
                'poslovniPartner',
            ])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Kreira minimalnu stavku plana iz odobrenog PonudaDokumenta (bez dinamike — dinamika se dodaje kasnije).
     */
    private function createPlanFromOdobrenaDocument(Project $project, PonudaDokument $doc): PlanUgovaranja
    {
        $ponuda = $doc->ponuda;
        $grupaId = (int) ($ponuda?->grupa_radova_id ?? 0);
        if ($grupaId <= 0 && $ponuda) {
            $grupaId = (int) ($ponuda->grupeRadova?->first()?->id ?? 0);
        }
        $vrstaId = (int) ($ponuda?->vrstaRadova?->first()?->id ?? 0);
        $pozicijaId = (int) ($ponuda?->pozicijaRadova?->first()?->id ?? 0);

        $valuta = null;
        if ($ponuda && !empty($ponuda->valuta_placanja) && Schema::hasColumn('plan_ugovaranjas', 'valuta')) {
            $valuta = strtoupper(trim((string) $ponuda->valuta_placanja));
        }

        $data = [
            'project_id' => $project->id,
            'user_id' => (string) (auth()->id() ?? ''),
            'parent_id' => '0',
            'status' => 'u toku ugovaranja',
            'odobrena_document_id' => $doc->id,
            'odobrena_lista_ponuda_id' => $doc->lista_ponuda_id ?: null,
            'poslovni_partner_id' => $ponuda?->poslovni_partner_id,
            'kooperant' => $ponuda?->poslovniPartner?->naziv ?? $ponuda?->naziv_ponudjaca,
            'vrednost_radova' => $ponuda?->vrednost_radova,
            'grupa_radova_id' => $grupaId > 0 ? $grupaId : null,
            'vrsta_radova_id' => $vrstaId > 0 ? $vrstaId : null,
            'pozicija_radova_id' => $pozicijaId > 0 ? $pozicijaId : null,
            'opis' => $doc->filename ? ('Odobrena ponuda: ' . $doc->filename) : 'Odobrena ponuda',
        ];

        if ($valuta !== null && $valuta !== '') {
            $data['valuta'] = $valuta;
        }

        return PlanUgovaranja::createIfHasSifra($data);
    }

    /**
     * Za upload ugovora bez prethodno izabrane stavke plana: pronađi ili kreiraj plan + odobreni fajl.
     *
     * @return array{0: PlanUgovaranja, 1: PlanUgovaranjaFile}
     */
    private function ensurePlanAndOdobrenaForUpload(
        int $projectId,
        ?int $ponudaDokumentId,
        ?int $planOdobrenaFileId
    ): array {
        $pid = (int) ($ponudaDokumentId ?? 0);
        $fid = (int) ($planOdobrenaFileId ?? 0);

        if (($pid <= 0 && $fid <= 0) || ($pid > 0 && $fid > 0)) {
            throw new \InvalidArgumentException('Izaberite tačno jednu odobrenu ponudu (iz analize ili sa plana).');
        }

        $project = Project::findOrFail($projectId);
        $tenderId = $project->tender_id;

        if ($pid > 0) {
            $doc = PonudaDokument::where('id', $pid)
                ->where(function ($q) {
                    $q->where('approved', true)
                        ->orWhereHas('ponuda', function ($q2) {
                            $q2->where('finalna', 'yes')
                                ->orWhere('finalna', 'da')
                                ->orWhere('finalna', 1)
                                ->orWhere('finalna', '1');
                        })
                        ->orWhere(function ($q2) {
                            $q2->whereNotNull('google_file_id')->where('google_file_id', '<>', '');
                        })
                        ->orWhere(function ($q2) {
                            $q2->whereNotNull('filename')->where('filename', '<>', '');
                        });
                })
                ->with(['ponuda.poslovniPartner', 'ponuda.grupeRadova', 'ponuda.vrstaRadova', 'ponuda.pozicijaRadova'])
                ->first();

            if (!$doc || !$doc->ponuda) {
                throw new \InvalidArgumentException('Ponuda sa dokumentom nije pronađena.');
            }

            $inProject = ((int) ($doc->ponuda->project_id ?? 0) === $projectId)
                || ($tenderId && (int) ($doc->ponuda->tender_id ?? 0) === (int) $tenderId);

            if (!$inProject) {
                throw new \InvalidArgumentException('Ponuda nije u ovom projektu/tenderu.');
            }

            if (! $doc->approved) {
                $doc->approved = true;
                $doc->save();
            }
            if (!empty($doc->lista_ponuda_id)) {
                ListaPonuda::where('id', $doc->lista_ponuda_id)->update([
                    'finalna' => 'yes',
                    'odobrio_user_id' => auth()->id(),
                ]);
            }

            $existingPlan = PlanUgovaranja::where('project_id', $projectId)
                ->where('odobrena_document_id', $doc->id)
                ->first();

            if ($existingPlan && UgovorPodizvodjac::where('plan_ugovaranja_id', $existingPlan->id)->exists()) {
                throw new \InvalidArgumentException('Za ovu odobrenu ponudu već postoji ugovor.');
            }

            $plan = $existingPlan;
            if (!$plan) {
                $plan = $this->createPlanFromOdobrenaDocument($project, $doc);
            } else {
                DB::transaction(function () use ($plan, $doc) {
                    $plan->status = 'u toku ugovaranja';
                    $plan->odobrena_document_id = $doc->id;
                    if (!empty($doc->lista_ponuda_id)) {
                        $plan->odobrena_lista_ponuda_id = $doc->lista_ponuda_id;
                    }
                    if (!empty($doc->ponuda?->vrednost_radova) && (float) $doc->ponuda->vrednost_radova > 0) {
                        $plan->vrednost_radova = $doc->ponuda->vrednost_radova;
                    }
                    if (!empty($doc->ponuda?->poslovni_partner_id)) {
                        $plan->poslovni_partner_id = $doc->ponuda->poslovni_partner_id;
                    }
                    if (empty($plan->kooperant)) {
                        $plan->kooperant = $doc->ponuda?->poslovniPartner?->naziv ?? $doc->ponuda?->naziv_ponudjaca;
                    }
                    if (empty($plan->opis)) {
                        $plan->opis = $doc->filename ? ('Odobrena ponuda: ' . $doc->filename) : 'Odobrena ponuda';
                    }
                    $plan->save();
                });
            }

            $this->fillPlanFromApprovedDocument($plan);
            $this->syncOdobrenaFilesForPlan($plan, $projectId);
            $plan->refresh();

            $odobrenaFile = PlanUgovaranjaFile::where('plan_ugovaranja_id', $plan->id)
                ->where('type', 'odobrena_ponuda')
                ->orderByDesc('id')
                ->first();

            if (!$odobrenaFile) {
                $odobrenaFile = $this->firstOrCreateOdobrenaFileForPlan(
                    $plan,
                    $doc->google_file_id ?: null,
                    $doc->filename ?: ('Odobrena ponuda #' . $doc->id),
                    $doc
                );
            }

            if (!$odobrenaFile) {
                throw new \InvalidArgumentException('Nije moguće kreirati zapis odobrene ponude na planu.');
            }

            if (UgovorPodizvodjac::where('odobrena_ponuda_file_id', $odobrenaFile->id)->exists()) {
                throw new \InvalidArgumentException('Ova odobrena ponuda je već povezana sa ugovorom (1:1).');
            }

            return [$plan, $odobrenaFile];
        }

        $file = PlanUgovaranjaFile::where('id', $fid)
            ->where('type', 'odobrena_ponuda')
            ->with(['plan.poslovniPartner'])
            ->first();

        if (!$file || !$file->plan || (int) $file->plan->project_id !== $projectId) {
            throw new \InvalidArgumentException('Dokument odobrene ponude nije na planu ovog projekta.');
        }

        if (UgovorPodizvodjac::where('odobrena_ponuda_file_id', $file->id)->exists()) {
            throw new \InvalidArgumentException('Ova odobrena ponuda je već povezana sa ugovorom (1:1).');
        }

        $plan = $file->plan;
        $this->syncOdobrenaFilesForPlan($plan, $projectId);

        return [$plan, $file];
    }

    private function mapUracunatoInvestitorValuesByDinamika(Collection $dinamikaStavke, int $projectId): array
    {
        if ($dinamikaStavke->isEmpty()) {
            return [];
        }

        $uracunatoDocs = PonudaDokument::query()
            ->where('uracunato_u_izlaznu_ponudu', true)
            ->whereHas('ponuda', function ($q) use ($projectId) {
                $q->where('project_id', $projectId);
            })
            ->with([
                'ponuda:id,project_id,grupa_radova_id,vrednost_radova',
                'ponuda.grupeRadova:id',
                'ponuda.vrstaRadova:id',
                'ponuda.pozicijaRadova:id',
            ])
            ->get();

        $ponude = $uracunatoDocs
            ->map(function ($doc) {
                $p = $doc->ponuda;
                if (!$p) {
                    return null;
                }
                return [
                    'vrednost' => (float) ($p->vrednost_radova ?? 0),
                    'grupa_id' => (int) ($p->grupa_radova_id ?? 0),
                    'grupe_ids' => $p->grupeRadova->pluck('id')->map(fn ($v) => (int) $v)->all(),
                    'vrste_ids' => $p->vrstaRadova->pluck('id')->map(fn ($v) => (int) $v)->all(),
                    'pozicije_ids' => $p->pozicijaRadova->pluck('id')->map(fn ($v) => (int) $v)->all(),
                ];
            })
            ->filter()
            ->values();

        $map = [];
        foreach ($dinamikaStavke as $d) {
            $grupaId = (int) ($d->grupa_radova_id ?? 0);
            $vrstaId = (int) ($d->vrsta_radova_id ?? 0);
            $pozicijaId = (int) ($d->pozicija_radova_id ?? 0);

            $sum = 0.0;
            foreach ($ponude as $p) {
                $grupaMatch = ($p['grupa_id'] > 0 && $p['grupa_id'] === $grupaId)
                    || in_array($grupaId, $p['grupe_ids'], true);
                if (!$grupaMatch) {
                    continue;
                }

                if ($vrstaId > 0 && !empty($p['vrste_ids']) && !in_array($vrstaId, $p['vrste_ids'], true)) {
                    continue;
                }
                if ($pozicijaId > 0 && !empty($p['pozicije_ids']) && !in_array($pozicijaId, $p['pozicije_ids'], true)) {
                    continue;
                }

                $sum += (float) ($p['vrednost'] ?? 0);
            }

            $map[(int) $d->id] = $sum > 0 ? $sum : null;
        }

        return $map;
    }

    public function planPoFazama(Request $request, $projectId)
    {
        $project = Project::findOrFail($projectId);
        $prikaziDodeljene = $request->boolean('prikazi_dodeljene', false);
        $currency = $project->ugovorInvestitora()->first()?->valuta ?? null;

        $dinamikaStavke = \App\Http\Controllers\PlanUgovaranjaController::fetchDinamikaForProject($projectId);

        // Mark assignment status using the new pivot links (dinamika_plan_links)
        $dinamikaIds = $dinamikaStavke->pluck('id')->filter()->map(fn ($v) => (int) $v)->all();
        $tipsByDinamika = [];
        $planIdsByDinamika = [];
        $dinamikaIdsByPlan = [];
        if (!empty($dinamikaIds) && Schema::hasTable('dinamika_plan_links')) {
            $links = \DB::table('dinamika_plan_links')
                ->where('project_id', (int) $projectId)
                ->whereIn('dinamika_id', $dinamikaIds)
                ->get(['dinamika_id', 'plan_id', 'tip_angazovanja']);

            foreach ($links as $lnk) {
                $did = (int) ($lnk->dinamika_id ?? 0);
                $pid = (int) ($lnk->plan_id ?? 0);
                if ($did <= 0) {
                    continue;
                }
                $tip = (string) ($lnk->tip_angazovanja ?? '');
                if (!isset($tipsByDinamika[$did])) {
                    $tipsByDinamika[$did] = [];
                }
                if ($tip !== '' && !in_array($tip, $tipsByDinamika[$did], true)) {
                    $tipsByDinamika[$did][] = $tip;
                }
                if ($pid > 0) {
                    if (!isset($planIdsByDinamika[$did])) {
                        $planIdsByDinamika[$did] = [];
                    }
                    if (!in_array($pid, $planIdsByDinamika[$did], true)) {
                        $planIdsByDinamika[$did][] = $pid;
                    }
                    if (!isset($dinamikaIdsByPlan[$pid])) {
                        $dinamikaIdsByPlan[$pid] = [];
                    }
                    if (!in_array($did, $dinamikaIdsByPlan[$pid], true)) {
                        $dinamikaIdsByPlan[$pid][] = $did;
                    }
                }
            }
        }

        $dinamikaStavke = $dinamikaStavke->map(function ($stavka) use ($tipsByDinamika, &$planIdsByDinamika, &$dinamikaIdsByPlan) {
            $did = (int) ($stavka->id ?? 0);
            $tips = $tipsByDinamika[$did] ?? [];
            $fkPlanId = (int) ($stavka->plan_ugovaranja_id ?? 0);
            if ($fkPlanId > 0) {
                if (!isset($planIdsByDinamika[$did])) {
                    $planIdsByDinamika[$did] = [];
                }
                if (!in_array($fkPlanId, $planIdsByDinamika[$did], true)) {
                    $planIdsByDinamika[$did][] = $fkPlanId;
                }
                if (!isset($dinamikaIdsByPlan[$fkPlanId])) {
                    $dinamikaIdsByPlan[$fkPlanId] = [];
                }
                if (!in_array($did, $dinamikaIdsByPlan[$fkPlanId], true)) {
                    $dinamikaIdsByPlan[$fkPlanId][] = $did;
                }
            }
            $stavka->assigned_tips = $tips;
            $stavka->assigned_plan_ids = $planIdsByDinamika[$did] ?? [];
            $stavka->assigned_izvodjenje = in_array('rad', $tips, true) || in_array('radimaterijal', $tips, true) || $fkPlanId > 0;
            $stavka->assigned_nabavka = in_array('materijal', $tips, true);
            $stavka->assigned_any = $stavka->assigned_izvodjenje || $stavka->assigned_nabavka;
            return $stavka;
        });

        // Default: show only unassigned dinamika items (not yet linked to any plan via pivot)
        // When editing a specific plan (?plan_id=), always include that plan's linked items.
        $focusPlanId = (int) $request->input('plan_id', 0);
        if (!$prikaziDodeljene) {
            $focusIds = $focusPlanId > 0 ? ($dinamikaIdsByPlan[$focusPlanId] ?? []) : [];
            $dinamikaStavke = $dinamikaStavke
                ->filter(function ($stavka) use ($focusIds) {
                    if (!empty($stavka->assigned_any)) {
                        return in_array((int) $stavka->id, $focusIds, true);
                    }

                    return true;
                })
                ->values();
        }

        $uracunatoMap = $this->mapUracunatoInvestitorValuesByDinamika($dinamikaStavke, (int) $projectId);
        $planStavke = PlanUgovaranja::where('project_id', $projectId)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova'])
            ->orderBy('sifra_ugovaranja')
            ->orderBy('id')
            ->get();

        $stavkePoFazama = $dinamikaStavke
            ->map(function ($stavka) {
                $napomena = trim((string) ($stavka->napomene ?? ''));
                $faza = $napomena !== '' ? trim(explode(',', $napomena, 2)[0]) : '';
                $stavka->faza_podugovaranja = $faza !== '' ? $faza : 'Bez definisane faze';
                return $stavka;
            })
            ->map(function ($stavka) use ($uracunatoMap) {
                $stavka->investitor_uracunato_vrednost = $uracunatoMap[(int) $stavka->id] ?? null;
                return $stavka;
            })
            ->groupBy('faza_podugovaranja')
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);

        return view('plan.ugovaranja.plan_podugovaranja', [
            'project' => $project,
            'stavkePoFazama' => $stavkePoFazama,
            'ukupnoStavki' => (int) $dinamikaStavke->count(),
            'planStavke' => $planStavke,
            'prikaziDodeljene' => $prikaziDodeljene,
            'currency' => $currency,
            'dinamikaIdsByPlan' => (object) $dinamikaIdsByPlan,
            'focusPlanId' => $focusPlanId > 0 ? $focusPlanId : null,
            'latestDinamikaVerzija' => (int) (DinamikaIzvodjenja::where('project_id', $projectId)->max('verzija_br') ?? 0),
        ]);
    }

    private function fillPlanFromApprovedDocument(PlanUgovaranja $plan): void
    {
        if (empty($plan->odobrena_document_id)) {
            return;
        }

        $doc = PonudaDokument::with(['ponuda.poslovniPartner'])->find($plan->odobrena_document_id);
        if (!$doc || !$doc->ponuda) {
            return;
        }

        if (empty($plan->odobrena_lista_ponuda_id) && !empty($doc->lista_ponuda_id)) {
            $plan->odobrena_lista_ponuda_id = $doc->lista_ponuda_id;
        }

        if (empty($plan->poslovni_partner_id) && !empty($doc->ponuda->poslovni_partner_id)) {
            $plan->poslovni_partner_id = $doc->ponuda->poslovni_partner_id;
        }

        if ((float) ($plan->vrednost_radova ?? 0) <= 0 && !empty($doc->ponuda->vrednost_radova)) {
            $plan->vrednost_radova = $doc->ponuda->vrednost_radova;
        }

        // Valuta sa odobrene ponude (ListaPonuda.valuta_placanja) -> PlanUgovaranja.valuta
        try {
            if (Schema::hasColumn('plan_ugovaranjas', 'valuta')) {
                if (empty($plan->valuta)) {
                    $v = $doc->ponuda->valuta_placanja ?? null;
                    if (!empty($v)) {
                        $plan->valuta = strtoupper(trim((string) $v));
                    }
                }
            }
        } catch (\Throwable $e) {
            // ignore schema checks
        }

        if (empty($plan->kooperant)) {
            $plan->kooperant = $doc->ponuda->poslovniPartner?->naziv ?? $doc->ponuda->naziv_ponudjaca;
        }

        if (empty($plan->opis)) {
            $plan->opis = $doc->filename ? ('Odobrena ponuda: ' . $doc->filename) : 'Odobrena ponuda';
        }

        // status: ima odobrenu ponudu => u toku ugovaranja
        $plan->status = 'u toku ugovaranja';

        // Održavaj vezu: odobrena ponuda -> ugovor podizvođača (vrednost + valuta).
        // Ne prepisuj ručno unete vrednosti: samo popuni ako fale.
        try {
            $partnerId = $plan->poslovni_partner_id ?? null;
            $up = [
                'vrednost' => (float) ($plan->vrednost_radova ?? 0),
                'valuta' => !empty($plan->valuta) ? strtoupper(trim((string) $plan->valuta)) : null,
            ];
            // skip if nothing to persist
            if (($up['vrednost'] ?? 0) > 0 || !empty($up['valuta'])) {
                $existing = UgovorPodizvodjac::query()
                    ->where('plan_ugovaranja_id', $plan->id)
                    ->orderByDesc('created_at')
                    ->first();

                if ($existing) {
                    $patch = [];
                    if ((float) ($existing->vrednost ?? 0) <= 0 && ($up['vrednost'] ?? 0) > 0) {
                        $patch['vrednost'] = $up['vrednost'];
                    }
                    if (empty($existing->valuta) && !empty($up['valuta'])) {
                        $patch['valuta'] = $up['valuta'];
                    }
                    if (!empty($patch)) {
                        $existing->update($patch);
                    }
                } else {
                    UgovorPodizvodjac::create([
                        'plan_ugovaranja_id' => $plan->id,
                        'created_by' => auth()->id(),
                        'poslovni_partner_id' => $partnerId,
                        'google_file_id' => null,
                        'vrednost' => ($up['vrednost'] ?? 0) > 0 ? $up['vrednost'] : 0,
                        'valuta' => $up['valuta'],
                    ]);
                }
            }
        } catch (\Throwable $e) {
            // keep UI flow stable even if ugovor schema differs
        }
    }
    public function index(Request $request, $projectId)
    {
        $project = Project::findOrFail($projectId);
        $planIds = PlanUgovaranja::where(
            'project_id', $projectId)
            ->pluck('id')
            ->all();
        $documents = UgovorPodizvodjac::whereIn('plan_ugovaranja_id', $planIds)
            ->with([
                'partner',
                'aneksi',
                'planUgovaranja.grupaRadova',
                'planUgovaranja.vrstaRadova',
                'planUgovaranja.pozicijaRadova',
                'planUgovaranja.poslovniPartner',
                'odobrenaPonudaFile',
            ])
            ->orderBy('created_at', 'desc')
            ->get();

        // Fetch dinamika stavke using the canonical helper from PlanUgovaranjaController
        $dinamikaStavke = \App\Http\Controllers\PlanUgovaranjaController::fetchDinamikaForProject($projectId);

        // exclude already linked dinamika stavke (vezane za ugovore ili anekse ovog projekta)
        $linkedIds = [];
        if (Schema::hasTable('podugovaranja_dinamika')) {
            $ugovorIds = UgovorPodizvodjac::whereIn('plan_ugovaranja_id', $planIds)->pluck('id')->all();
            $anexIds = AnexUgovorPodizvodjac::whereIn('ugovor_podizvodjac_id', $ugovorIds)->pluck('id')->all();

            if (Schema::hasColumn('podugovaranja_dinamika', 'document_type')) {
                $linkedIds = DB::table('podugovaranja_dinamika')
                    ->where(function ($q) use ($ugovorIds, $anexIds) {
                        $q->where(function ($q2) use ($ugovorIds) {
                            $q2->where('document_type', 'ugovor')->whereIn('document_id', $ugovorIds);
                        })->orWhere(function ($q2) use ($anexIds) {
                            $q2->where('document_type', 'anex')->whereIn('document_id', $anexIds);
                        });
                    })
                    ->pluck('dinamika_stavka_id')
                    ->unique()
                    ->values()
                    ->all();
            } else {
                $linkedIds = DB::table('podugovaranja_dinamika')
                    ->join('ugovor_podizvodjacs', 'podugovaranja_dinamika.document_id', '=', 'ugovor_podizvodjacs.id')
                    ->whereIn('ugovor_podizvodjacs.plan_ugovaranja_id', $planIds)
                    ->pluck('podugovaranja_dinamika.dinamika_stavka_id')
                    ->unique()
                    ->filter()
                    ->values()
                    ->all();
            }

            if (!empty($linkedIds)) {
                $dinamikaStavke = $dinamikaStavke->filter(function ($d) use ($linkedIds) {
                    return !in_array($d->id, $linkedIds);
                })->values();
            }
        }

        $planStavke = PlanUgovaranja::where('project_id', $projectId)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova'])
            ->orderBy('sifra_ugovaranja')
            ->get();

        // Na ovoj strani ugovor/aneks se dodaje samo na stavke plana koje imaju odobrenu ponudu
        $planStavkeSaOdobrenom = $this->planStavkeSaOdobrenomQuery($projectId)
            ->with([
                'grupaRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'poslovniPartner',
                'odobrenaListaPonuda.poslovniPartner',
                'odobrenaPonuda.ponuda.poslovniPartner',
            ])
            ->orderBy('sifra_ugovaranja')
            ->orderBy('id')
            ->get();

        foreach ($planStavkeSaOdobrenom as $ps) {
            $this->syncOdobrenaFilesForPlan($ps, (int) $projectId);
        }

        $odobrenaPonudaFiles = PlanUgovaranjaFile::where('type', 'odobrena_ponuda')
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->with([
                'plan:id,project_id,sifra_ugovaranja,grupa_radova_id,vrsta_radova_id,pozicija_radova_id,poslovni_partner_id,kooperant',
                'plan.grupaRadova',
                'plan.vrstaRadova',
                'plan.pozicijaRadova',
                'plan.poslovniPartner',
            ])
            ->orderBy('id', 'desc')
            ->get();
        $ponudaFiles = PlanUgovaranjaFile::where('type', 'ponuda')
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->with(['plan:id,project_id,sifra_ugovaranja,grupa_radova_id,vrsta_radova_id,pozicija_radova_id', 'plan.grupaRadova', 'plan.vrstaRadova', 'plan.pozicijaRadova'])
            ->orderBy('created_at', 'desc')
            ->get();

        $zauzeteOdobrenaIds = UgovorPodizvodjac::whereIn('plan_ugovaranja_id', $planIds)
            ->whereNotNull('odobrena_ponuda_file_id')
            ->pluck('odobrena_ponuda_file_id')
            ->unique()
            ->values()
            ->all();

        $eligibleOdobrenaIdsByPlan = [];
        $autoOdobrenaByPlanId = [];
        foreach ($planStavkeSaOdobrenom as $ps) {
            $eligible = $this->eligibleOdobrenaFileIdsForPlan((int) $ps->id, (int) $projectId);
            $eligibleOdobrenaIdsByPlan[$ps->id] = $eligible;
            if (count($eligible) === 1) {
                $autoOdobrenaByPlanId[$ps->id] = $eligible[0];
            }
        }

        $tenderId = $project->tender_id;
        $zauzetiOdobrenaDocIds = $this->zauzetiOdobrenaDocumentIdsForProject((int) $projectId);
        $odobrenePonudeSaSaglasnoscu = $this->fetchOdobrenePonudeSaSaglasnoscuForProject((int) $projectId, $tenderId)
            ->filter(function ($doc) use ($zauzetiOdobrenaDocIds) {
                return !in_array((int) $doc->id, $zauzetiOdobrenaDocIds, true);
            })
            ->values();

        $googleIdsIzAnalize = $odobrenePonudeSaSaglasnoscu->pluck('google_file_id')->filter()->unique()->values()->all();
        $odobrenePonudeSaPlana = PlanUgovaranjaFile::where('type', 'odobrena_ponuda')
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->where(function ($q) {
                $q->whereNotNull('google_file_id')
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('filename')->where('filename', '<>', '');
                    });
            })
            ->whereNotIn('id', $zauzeteOdobrenaIds)
            ->with([
                'plan' => function ($q) {
                    $q->select('id', 'project_id', 'grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id', 'kooperant', 'vrednost_radova', 'poslovni_partner_id', 'valuta');
                },
                'plan.grupaRadova',
                'plan.vrstaRadova',
                'plan.pozicijaRadova',
                'plan.poslovniPartner',
            ])
            ->orderByDesc('id')
            ->get()
            ->filter(function ($f) use ($googleIdsIzAnalize) {
                if (!empty($f->google_file_id) && in_array($f->google_file_id, $googleIdsIzAnalize, true)) {
                    return false;
                }

                return true;
            })
            ->values();

        return view('plan.ugovaranja.azuriranje', compact(
            'project',
            'documents',
            'dinamikaStavke',
            'planStavke',
            'planStavkeSaOdobrenom',
            'odobrenaPonudaFiles',
            'ponudaFiles',
            'zauzeteOdobrenaIds',
            'eligibleOdobrenaIdsByPlan',
            'autoOdobrenaByPlanId',
            'odobrenePonudeSaSaglasnoscu',
            'odobrenePonudeSaPlana',
        ));
    }

    /**
     * Export liste ugovorenih podizvođača/kooperanata sa plana podugovaranja.
     * Uključuje samo stavke sa ugovorom ili statusom „ugovoreno” i poznatim kooperantom.
     * Finansijske kolone (vrednost/valuta) vide Koordinator projekta, Plan i analiza i direktori.
     */
    public function exportPodugovaranje(Request $request, $projectId)
    {
        $project = Project::findOrFail($projectId);

        $user = auth()->user();
        $allowedRoles = [
            'admin',
            'superadmin',
            'Direktor',
            'Izvršni direktor',
            'Operativni direktor',
            'Koordinator projekta',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Menadžer gradilišne dokumentacije',
            'Menadzer gradilisne dokumentacije',
            'Rukovodilac službe tehničke pripreme',
            'Rukovodilac sektora za MEP',
            'Plan i analiza',
        ];
        if (!$user || !$user->hasAnyRole($allowedRoles)) {
            abort(403);
        }

        $financialsRoles = [
            'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor',
            'Koordinator projekta', 'Plan i analiza',
        ];
        $includeFinancials = (bool) $user->hasAnyRole($financialsRoles);

        $planStavke = PlanUgovaranja::where('project_id', $projectId)
            ->where(function ($q) {
                $q->whereHas('poslednjiUgovorPodizvodjac')
                    ->orWhere(function ($q2) {
                        $q2->where('status', 'ugovoreno')
                            ->where(function ($q3) {
                                $q3->where(function ($q4) {
                                    $q4->whereNotNull('kooperant')->where('kooperant', '!=', '');
                                })->orWhereNotNull('poslovni_partner_id');
                            });
                    });
            })
            ->with([
                'grupaRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'poslovniPartner',
                'poslednjiUgovorPodizvodjac',
                'poslednjiUgovorPodizvodjac.partner',
            ])
            ->orderBy('sifra_ugovaranja')
            ->orderBy('id')
            ->get();

        $rows = [];
        foreach ($planStavke as $plan) {
            $grupa = trim((string) (optional($plan->grupaRadova)->sifra ?? '') . ' ' . (string) (optional($plan->grupaRadova)->naziv ?? ''));
            $vrsta = trim((string) (optional($plan->vrstaRadova)->sifra ?? '') . ' ' . (string) (optional($plan->vrstaRadova)->naziv ?? ''));
            $pozicija = trim((string) (optional($plan->pozicijaRadova)->sifra ?? '') . ' ' . (string) (optional($plan->pozicijaRadova)->naziv ?? ''));
            $kategorija = implode(' / ', array_filter([$grupa, $vrsta, $pozicija]));
            if ($kategorija === '') {
                $kategorija = (string) ($plan->opis ?? '');
            }

            $ugovor = $plan->poslednjiUgovorPodizvodjac;
            $partnerNaziv = trim((string) (
                optional($ugovor?->partner)->naziv
                ?? optional($plan->poslovniPartner)->naziv
                ?? ($plan->kooperant ?? '')
            ));
            if ($partnerNaziv === '' && ! $ugovor) {
                continue;
            }

            $vrednost = $ugovor
                ? (float) ($ugovor->vrednost ?? 0)
                : (float) ($plan->vrednost_radova ?? 0);
            $valuta = $ugovor
                ? (string) ($ugovor->valuta ?? '')
                : (string) ($plan->valuta ?? '');

            $datumUgovora = $this->formatPlanExportDate($plan->potpisivanje_ugovora)
                ?: ($ugovor && ! empty($ugovor->pocetak) ? $this->formatPlanExportDate($ugovor->pocetak) : '')
                ?: ($ugovor && ! empty($ugovor->created_at) ? Carbon::parse($ugovor->created_at)->format('d.m.Y') : '');

            $pocetakIr = $this->formatPlanExportDate($plan->pocetak_ir);
            $krajIr = $this->formatPlanExportDate($plan->kraj_ir);
            $rokOdobrenja = $this->formatPlanExportDate($plan->krajnji_datum_odobrenje_podizvodjaca);

            $sifra = (string) ($plan->sifra_ugovaranja ?? '');
            if ($sifra === '') {
                $sifra = '#' . $plan->id;
            }

            if ($includeFinancials) {
                $rows[] = [
                    $sifra,
                    $kategorija,
                    $partnerNaziv,
                    $vrednost > 0 ? $vrednost : '',
                    $valuta,
                    $datumUgovora,
                    $pocetakIr,
                    $krajIr,
                    $rokOdobrenja,
                ];
            } else {
                $rows[] = [
                    $sifra,
                    $kategorija,
                    $partnerNaziv,
                    $datumUgovora,
                    $pocetakIr,
                    $krajIr,
                    $rokOdobrenja,
                ];
            }
        }

        $filename = 'lista_ugovorenih_podizvodjaca_'
            . preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $project->name)
            . '_' . date('Ymd_His') . '.xlsx';

        return Excel::download(
            new PlanPodugovaranjaExport($rows, (string) ($project->name ?? ''), null, $includeFinancials),
            $filename
        );
    }

    /**
     * Export svih sačuvanih ugovora i aneksa sa strane „Ažuriranje ugovaranja”.
     * Pristup: svi ulogovani korisnici koji mogu pristupiti strani.
     * Finansijske kolone vide iste role kao u exportPodugovaranje.
     */
    public function exportAzuriranjeUgovaranja(Request $request, $projectId)
    {
        $project = Project::findOrFail($projectId);

        $user = auth()->user();
        if (!$user) {
            abort(403);
        }

        $financialsRoles = [
            'admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor',
            'Koordinator projekta', 'Plan i analiza',
        ];
        $includeFinancials = (bool) $user->hasAnyRole($financialsRoles);

        $planIds = PlanUgovaranja::where('project_id', $projectId)->pluck('id')->all();

        $ugovori = UgovorPodizvodjac::whereIn('plan_ugovaranja_id', $planIds)
            ->with([
                'partner',
                'aneksi',
                'odobrenaPonudaFile',
                'planUgovaranja.grupaRadova',
                'planUgovaranja.vrstaRadova',
                'planUgovaranja.pozicijaRadova',
                'planUgovaranja.poslovniPartner',
            ])
            ->orderByDesc('created_at')
            ->get();

        $nalogIds = \App\Models\Nalog::query()
            ->where(function ($q) use ($projectId) {
                $q->where('projekat', $projectId)
                    ->orWhere('project_id', $projectId);
            })
            ->pluck('id');
        $troskoviGradilista = (float) \App\Models\RacunNaloga::query()
            ->whereIn('nalog_id', $nalogIds)
            ->sum('iznos');

        $rows = [];
        foreach ($ugovori as $ugovor) {
            $context = $this->buildAzuriranjeUgovaranjaContext($ugovor, $troskoviGradilista);
            $rows[] = $this->buildAzuriranjeUgovaranjaRow(
                'Ugovor',
                $context,
                $this->resolveUgovorDocumentName($ugovor),
                $this->formatPlanExportDate($ugovor->created_at),
                $includeFinancials
            );

            foreach ($ugovor->aneksi ?? [] as $aneks) {
                $rows[] = $this->buildAzuriranjeUgovaranjaRow(
                    'Aneks',
                    $context,
                    (string) ($aneks->original_name ?? 'Aneks'),
                    $this->formatPlanExportDate($aneks->created_at),
                    $includeFinancials
                );
            }
        }

        $filename = 'azuriranje_ugovaranja_'
            . preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $project->name)
            . '_' . date('Ymd_His') . '.xlsx';

        return Excel::download(
            new AzuriranjeUgovaranjaExport($rows, (string) ($project->name ?? ''), null, $includeFinancials),
            $filename
        );
    }

    /**
     * @return array{kategorija: string, partner: string, uslovi: string, napomene: string, prilozi: string, sredstva_obezbedjenja: string, troskovi_gradilista: float, vrednost: float, valuta: string}
     */
    private function buildAzuriranjeUgovaranjaContext(UgovorPodizvodjac $ugovor, float $troskoviGradilista): array
    {
        $plan = $ugovor->planUgovaranja;

        $grupa = trim((string) (optional($plan?->grupaRadova)->sifra ?? '') . ' ' . (string) (optional($plan?->grupaRadova)->naziv ?? ''));
        $vrsta = trim((string) (optional($plan?->vrstaRadova)->sifra ?? '') . ' ' . (string) (optional($plan?->vrstaRadova)->naziv ?? ''));
        $pozicija = trim((string) (optional($plan?->pozicijaRadova)->sifra ?? '') . ' ' . (string) (optional($plan?->pozicijaRadova)->naziv ?? ''));
        $kategorija = implode(' / ', array_filter([$grupa, $vrsta, $pozicija]));
        if ($kategorija === '') {
            $kategorija = (string) ($plan?->opis ?? '');
        }

        $partner = trim((string) (
            optional($ugovor->partner)->naziv
            ?? optional($plan?->poslovniPartner)->naziv
            ?? ($plan?->kooperant ?? '')
        ));

        $prilozi = [];
        if ((bool) $ugovor->bznr) {
            $prilozi[] = 'BZnR';
        }
        if ((bool) $ugovor->otpad) {
            $prilozi[] = 'Otpad';
        }

        $sredstvaObezbedjenja = [];
        if ((bool) $ugovor->bankarska_garancija) {
            $sredstvaObezbedjenja[] = 'Bankarska garancija';
        }
        if ((bool) $ugovor->menica) {
            $sredstvaObezbedjenja[] = 'Menica';
        }
        if ((bool) $ugovor->dobro_izvrsenje_posla) {
            $sredstvaObezbedjenja[] = 'Dobro izvršenje posla';
        }
        if ((bool) $ugovor->garancija_garantni_rok) {
            $sredstvaObezbedjenja[] = 'Garancija garantni rok';
        }
        if ((bool) $ugovor->depozit) {
            $sredstvaObezbedjenja[] = 'Depozit';
        }
        $garProc = $ugovor->garancijaProcenat();
        if ($garProc > 0 && !empty($sredstvaObezbedjenja)) {
            $last = array_pop($sredstvaObezbedjenja);
            $sredstvaObezbedjenja[] = $last . ' ' . rtrim(rtrim(number_format($garProc, 2, '.', ''), '0'), '.') . '%';
        }

        $usloviPlacanja = $ugovor->avansPrikaz();

        return [
            'kategorija' => $kategorija,
            'partner' => $partner,
            'uslovi' => $usloviPlacanja,
            'napomene' => (string) ($ugovor->napomene ?? ''),
            'prilozi' => implode(', ', $prilozi),
            'sredstva_obezbedjenja' => implode(', ', $sredstvaObezbedjenja),
            'troskovi_gradilista' => $troskoviGradilista,
            'vrednost' => (float) ($ugovor->vrednost ?? 0),
            'valuta' => (string) ($ugovor->valuta ?? ''),
        ];
    }

    /**
     * @param array{kategorija: string, partner: string, uslovi: string, napomene: string, prilozi: string, sredstva_obezbedjenja: string, troskovi_gradilista: float, vrednost: float, valuta: string} $context
     * @return array<int, mixed>
     */
    private function buildAzuriranjeUgovaranjaRow(
        string $tip,
        array $context,
        string $documentName,
        string $documentDate,
        bool $includeFinancials
    ): array {
        $row = [
            $tip,
            $context['kategorija'],
            $context['partner'],
            $documentName,
            $documentDate,
            $context['uslovi'],
            $context['napomene'],
            $context['prilozi'],
            $context['sredstva_obezbedjenja'],
        ];

        if ($includeFinancials) {
            $row[] = $context['troskovi_gradilista'] > 0 ? $context['troskovi_gradilista'] : '';
            $row[] = $context['vrednost'] > 0 ? $context['vrednost'] : '';
            $row[] = $context['valuta'];
        }

        return $row;
    }

    private function resolveUgovorDocumentName(UgovorPodizvodjac $ugovor): string
    {
        if (!empty($ugovor->google_file_id)) {
            $planFile = PlanUgovaranjaFile::where('plan_ugovaranja_id', $ugovor->plan_ugovaranja_id)
                ->where('type', 'ugovor')
                ->when($ugovor->created_at, function ($q) use ($ugovor) {
                    $q->where('created_at', '<=', $ugovor->created_at);
                })
                ->orderByDesc('created_at')
                ->first();

            if ($planFile && !empty($planFile->filename)) {
                return basename((string) $planFile->filename);
            }

            return 'Ugovor (Drive)';
        }

        $planFile = PlanUgovaranjaFile::where('plan_ugovaranja_id', $ugovor->plan_ugovaranja_id)
            ->where('type', 'ugovor')
            ->orderByDesc('created_at')
            ->first();

        if ($planFile && !empty($planFile->filename)) {
            return basename((string) $planFile->filename);
        }

        return 'Ugovor';
    }

    private function formatPlanExportDate(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            return Carbon::parse($value)->format('d.m.Y');
        } catch (\Throwable $e) {
            return '';
        }
    }

    public function upload(Request $request, $projectId)
    {
        $type = (string) ($request->input('type') ?? '');
        $isAneks = $type === 'anex';

        if (!$isAneks) {
            $ponudaDocId = (int) $request->input('ponuda_dokument_id', 0);
            $planOdobrenaFileId = (int) $request->input('plan_odobrena_file_id', 0);
            $hasPlanId = $request->filled('plan_id');

            // Bez stavke plana: kreiraj novu iz odobrene ponude.
            // Sa stavkom plana + PD/PF sa liste: upari odobrenu ponudu na izabranu stavku.
            if ($ponudaDocId > 0 || $planOdobrenaFileId > 0) {
                try {
                    if (!$hasPlanId) {
                        [$resolvedPlan, $resolvedOdobrenaFile] = $this->ensurePlanAndOdobrenaForUpload(
                            (int) $projectId,
                            $ponudaDocId > 0 ? $ponudaDocId : null,
                            $planOdobrenaFileId > 0 ? $planOdobrenaFileId : null
                        );
                        $request->merge([
                            'plan_id' => $resolvedPlan->id,
                            'odobrena_ponuda_file_id' => $resolvedOdobrenaFile->id,
                        ]);
                    } elseif ($ponudaDocId > 0 && !$request->filled('odobrena_ponuda_file_id')) {
                        $plan = PlanUgovaranja::where('project_id', $projectId)
                            ->where('id', (int) $request->input('plan_id'))
                            ->firstOrFail();
                        $doc = PonudaDokument::where('id', $ponudaDocId)
                            ->where(function ($q) {
                                $q->where('approved', true)
                                    ->orWhereHas('ponuda', function ($q2) {
                                        $q2->where('finalna', 'yes')
                                            ->orWhere('finalna', 'da')
                                            ->orWhere('finalna', 1)
                                            ->orWhere('finalna', '1');
                                    })
                                    ->orWhere(function ($q2) {
                                        $q2->whereNotNull('google_file_id')->where('google_file_id', '<>', '');
                                    })
                                    ->orWhere(function ($q2) {
                                        $q2->whereNotNull('filename')->where('filename', '<>', '');
                                    });
                            })
                            ->with(['ponuda.poslovniPartner', 'ponuda.grupeRadova', 'ponuda.vrstaRadova', 'ponuda.pozicijaRadova'])
                            ->firstOrFail();

                        if (! $doc->approved) {
                            $doc->approved = true;
                            $doc->save();
                        }
                        if (!empty($doc->lista_ponuda_id)) {
                            ListaPonuda::where('id', $doc->lista_ponuda_id)->update([
                                'finalna' => 'yes',
                                'odobrio_user_id' => auth()->id(),
                            ]);
                        }

                        $plan->odobrena_document_id = $doc->id;
                        if (!empty($doc->lista_ponuda_id)) {
                            $plan->odobrena_lista_ponuda_id = $doc->lista_ponuda_id;
                        }
                        $plan->status = 'u toku ugovaranja';
                        $plan->save();
                        $this->fillPlanFromApprovedDocument($plan);
                        $this->syncOdobrenaFilesForPlan($plan, (int) $projectId);
                        $odobrenaFile = PlanUgovaranjaFile::where('plan_ugovaranja_id', $plan->id)
                            ->where('type', 'odobrena_ponuda')
                            ->orderByDesc('id')
                            ->first();
                        if (!$odobrenaFile) {
                            $odobrenaFile = $this->firstOrCreateOdobrenaFileForPlan(
                                $plan,
                                $doc->google_file_id ?: null,
                                $doc->filename ?: ('Odobrena ponuda #' . $doc->id),
                                $doc
                            );
                        }
                        if ($odobrenaFile) {
                            $request->merge(['odobrena_ponuda_file_id' => $odobrenaFile->id]);
                        }
                    } elseif ($planOdobrenaFileId > 0 && !$request->filled('odobrena_ponuda_file_id')) {
                        $file = PlanUgovaranjaFile::where('id', $planOdobrenaFileId)
                            ->where('type', 'odobrena_ponuda')
                            ->with('plan')
                            ->firstOrFail();
                        $targetPlanId = (int) $request->input('plan_id');
                        if ((int) $file->plan_ugovaranja_id !== $targetPlanId) {
                            $file->plan_ugovaranja_id = $targetPlanId;
                            $file->save();
                        }
                        $request->merge(['odobrena_ponuda_file_id' => $file->id]);
                    }
                } catch (\InvalidArgumentException $e) {
                    if ($request->expectsJson() || $request->boolean('_ajax')) {
                        return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
                    }

                    return redirect()->route('plan.podugovaranja.index', $projectId)
                        ->with('error', $e->getMessage());
                } catch (\Throwable $e) {
                    if ($request->expectsJson() || $request->boolean('_ajax')) {
                        return response()->json(['success' => false, 'error' => $e->getMessage()], 422);
                    }

                    return redirect()->route('plan.podugovaranja.index', $projectId)
                        ->with('error', $e->getMessage());
                }
            }
        }

        $planIdForOdobrena = (int) $request->input('plan_id');
        if ($planIdForOdobrena > 0) {
            $planForSync = PlanUgovaranja::where('project_id', $projectId)->where('id', $planIdForOdobrena)->first();
            if ($planForSync) {
                $this->syncOdobrenaFilesForPlan($planForSync, (int) $projectId);
            }
        }
        if (!$isAneks && !$request->filled('odobrena_ponuda_file_id') && $planIdForOdobrena > 0) {
            $autoOdobrena = $this->resolveOdobrenaFileIdForPlan($planIdForOdobrena, (int) $projectId);
            if ($autoOdobrena) {
                $request->merge(['odobrena_ponuda_file_id' => $autoOdobrena]);
            }
        }

        $rules = [
            'file' => 'required|file|max:512000',
            'type' => 'nullable|string',
            'supplier_id' => 'nullable|integer',
            'version' => 'nullable|integer',
            'plan_id' => 'required|integer|exists:plan_ugovaranjas,id',
            'ponuda_dokument_id' => 'nullable|integer|exists:ponuda_dokuments,id',
            'plan_odobrena_file_id' => 'nullable|integer|exists:plan_ugovaranja_files,id',
            // for aneks we attach to an existing ugovor, so approved offer is not mandatory here
            'odobrena_ponuda_file_id' => $isAneks ? 'nullable|integer|exists:plan_ugovaranja_files,id' : 'required|integer|exists:plan_ugovaranja_files,id',
            'ugovor_podizvodjac_id' => $isAneks ? 'required|integer|exists:ugovor_podizvodjacs,id' : 'nullable|integer|exists:ugovor_podizvodjacs,id',
            'vrednost' => 'nullable|numeric',
            'valuta' => 'nullable|string|max:10',
            'uslovi_placanja' => 'nullable|string|max:5000',
            'avans' => 'nullable|boolean',
            'avans_tip' => 'nullable|in:procenat,iznos',
            'avans_iznos' => [
                'nullable',
                'numeric',
                'min:0',
                function ($attribute, $value, $fail) use ($request) {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $tip = (string) $request->input('avans_tip', 'procenat');
                    if ($tip !== 'iznos' && (float) $value > 100) {
                        $fail('Procenat avansa ne sme biti veći od 100.');
                    }
                },
            ],
            'avans_osnova_datuma' => 'nullable|in:uvodjenje_u_posao,potpisivanje_ugovora',
            'datum_potpisivanja' => 'nullable|date',
            'pocetak' => 'nullable|date',
            'kraj' => 'nullable|date',
            'napomene' => 'nullable|string|max:5000',
            'bznr' => 'nullable|boolean',
            'otpad' => 'nullable|boolean',
            'garancija_instrument' => 'nullable|in:bankarska_garancija,menica',
            'garancija_tip' => 'nullable|in:dobro_izvrsenje_posla,garancija_garantni_rok,depozit',
            'garancija_procenat' => 'nullable|numeric|min:0|max:100',
        ];

        $this->mergeLocalizedDecimals($request, ['vrednost', 'avans_iznos', 'garancija_procenat']);
        $request->validate($rules);

        $file = $request->file('file');
        $project = Project::findOrFail($projectId);
        $originalName = $file->getClientOriginalName();
        $drivePath = $isAneks ? self::DRIVE_ANEKSI_PODIZVODJACI : self::DRIVE_UGOVORI_PODIZVODJACI;
        $driveFileId = null;
        $driveViewLink = null;
        $disk = 'public';
        $path = null;

        try {
            $driveUpload = $this->uploadPodizvodjacDokumentToDrive($project, $file, $drivePath, $originalName);
            $driveFileId = $driveUpload['id'];
            $driveViewLink = $driveUpload['webViewLink']
                ?? ('https://drive.google.com/file/d/' . $driveFileId . '/view');
        } catch (\Throwable $e) {
            if ($request->expectsJson() || $request->boolean('_ajax')) {
                return response()->json([
                    'success' => false,
                    'error' => 'Upload na Drive nije uspeo: ' . $e->getMessage(),
                ], 422);
            }

            return redirect()->route('plan.podugovaranja.index', $projectId)
                ->with('error', 'Upload na Drive nije uspeo: ' . $e->getMessage());
        }

        // Aneks i dalje drži lokalnu kopiju (nema google_file_id kolonu); ugovor ide na Drive.
        if ($isAneks) {
            $path = $file->store("podugovaranja/{$projectId}", $disk);
        }

        $planId = (int) $request->input('plan_id');

        $created = null;
        if ($planId) {
            $plan = PlanUgovaranja::where('project_id', $projectId)->where('id', $planId)->first();
            if ($plan) {
                if ($isAneks) {
                    $ugovorId = (int) $request->input('ugovor_podizvodjac_id');
                    $ugovor = UgovorPodizvodjac::where('id', $ugovorId)
                        ->where('plan_ugovaranja_id', $plan->id)
                        ->first();

                    if (!$ugovor) {
                        return response()->json(['error' => 'Ugovor nije pronađen za izabranu stavku plana.'], 422);
                    }

                    $anex = AnexUgovorPodizvodjac::create([
                        'ugovor_podizvodjac_id' => $ugovor->id,
                        'original_name' => $originalName,
                        'path' => $path,
                        'storage_disk' => $disk,
                        'user_id' => $request->user() ? $request->user()->id : null,
                    ]);
                    $created = $anex;
                } else {
                    // ensure selected approved offer file belongs to this plan and is eligible (1:1)
                    $odobrenaFileId = (int) $request->input('odobrena_ponuda_file_id');
                    $odobrenaFile = PlanUgovaranjaFile::where('id', $odobrenaFileId)
                        ->where('plan_ugovaranja_id', $plan->id)
                        ->where('type', 'odobrena_ponuda')
                        ->first();
                    if (!$odobrenaFile) {
                        return response()->json(['error' => 'Odobrena ponuda nije na izabranoj stavci plana.'], 422);
                    }
                    if (UgovorPodizvodjac::where('odobrena_ponuda_file_id', $odobrenaFile->id)->exists()) {
                        return response()->json(['error' => 'Ova odobrena ponuda je već povezana sa ugovorom (1:1).'], 422);
                    }

                    $garInstrument = (string) $request->input('garancija_instrument', '');
                    $garTip = (string) $request->input('garancija_tip', '');
                    $garProc = $request->filled('garancija_procenat') ? (float) $request->input('garancija_procenat') : null;

                    $ugovor = UgovorPodizvodjac::create([
                        'plan_ugovaranja_id' => $plan->id,
                        'created_by' => auth()->id(),
                        'odobrena_ponuda_file_id' => $odobrenaFile->id,
                        'poslovni_partner_id' => $request->input('supplier_id') ?: ($plan->poslovni_partner_id ?? null),
                        'google_file_id' => $driveFileId,
                        'vrednost' => $request->input('vrednost') ?? 0,
                        'valuta' => $request->input('valuta') ?: ($plan->valuta ?? null),
                        'uslovi_placanja' => $request->input('uslovi_placanja') ?: ($plan->dinamika_placanja ?? null),
                        'avans' => (bool) $request->boolean('avans', false),
                        'avans_iznos' => $request->input('avans_iznos'),
                        'avans_tip' => (string) $request->input('avans_tip', 'procenat') === 'iznos' ? 'iznos' : 'procenat',
                        'avans_osnova_datuma' => (string) $request->input('avans_osnova_datuma', 'potpisivanje_ugovora') === 'uvodjenje_u_posao'
                            ? 'uvodjenje_u_posao'
                            : 'potpisivanje_ugovora',
                        'datum_potpisivanja' => $request->input('datum_potpisivanja') ?: null,
                        'pocetak' => $request->input('pocetak') ?: ($plan->pocetak_ir ?? null),
                        'kraj' => $request->input('kraj') ?: ($plan->kraj_ir ?? null),
                        'napomene' => $request->input('napomene') ?: ($plan->napomene ?? null),
                        'bznr' => (bool) $request->boolean('bznr', false),
                        'otpad' => (bool) $request->boolean('otpad', false),
                        'bankarska_garancija' => $garInstrument === 'bankarska_garancija',
                        'menica' => $garInstrument === 'menica',
                        'dobro_izvrsenje_posla' => $garTip === 'dobro_izvrsenje_posla',
                        'garancija_garantni_rok' => $garTip === 'garancija_garantni_rok',
                        'depozit' => $garTip === 'depozit',
                        'garancija_procenat' => $garProc,
                    ]);

                    PlanUgovaranjaFile::create([
                        'plan_ugovaranja_id' => $plan->id,
                        'type' => $type ?: 'ugovor',
                        'filename' => $originalName,
                        'google_file_id' => $driveFileId,
                        'value' => 0,
                        'currency' => null,
                    ]);

                    // Cim je ugovor zakacen na stavku plana, status prelazi u "ugovoreno".
                    if (($type ?: 'ugovor') === 'ugovor') {
                        $plan->status = 'ugovoreno';
                        $plan->save();
                    }
                    $created = $ugovor;
                }
            }
        }

        if (!$created) {
            return response()->json([
                'success' => false,
                'error' => 'Ugovor nije kreiran. Proverite stavku plana, odobrenu ponudu i da ponuda nije već povezana sa drugim ugovorom.',
            ], 422);
        }

        $docType = $isAneks ? 'anex' : 'ugovor';
        $responsePath = $driveViewLink
            ?? ($path ? Storage::disk($disk)->url($path) : null);

        if ($request->expectsJson() || $request->boolean('_ajax')) {
            return response()->json([
                'success' => true,
                'document_id' => $created->id,
                'type' => $docType,
                'path' => $responsePath,
                'google_file_id' => $driveFileId,
                'drive_path' => $drivePath,
            ]);
        }

        return redirect()->route('plan.podugovaranja.index', $projectId)
            ->with('success', $isAneks
                ? 'Aneks je uspešno sačuvan na Drive (Podizvođači/Aneksi).'
                : 'Ugovor je uspešno sačuvan na Drive (1.04 Ugovori/Podizvođači).');
    }

    /**
     * Izmena postojećeg ugovora podizvođača (UgovorPodizvodjac) iz modala
     * na strani „Ažuriranje ugovaranja".
     */
    public function updateUgovor(Request $request, $projectId, $ugovorId)
    {
        $project = Project::findOrFail($projectId);

        $ugovor = UgovorPodizvodjac::where('id', $ugovorId)
            ->whereHas('planUgovaranja', function ($q) use ($project) {
                $q->where('project_id', $project->id);
            })
            ->first();

        if (!$ugovor) {
            if ($request->expectsJson() || $request->boolean('_ajax')) {
                return response()->json(['success' => false, 'error' => 'Ugovor nije pronađen za ovaj projekat.'], 404);
            }
            return back()->with('error', 'Ugovor nije pronađen za ovaj projekat.');
        }

        $this->mergeLocalizedDecimals($request, ['vrednost', 'avans_iznos', 'garancija_procenat']);

        // Odobrena ponuda: zadrži postojeću ako forma pošalje prazno (stari ugovori / filter).
        if (! $request->filled('odobrena_ponuda_file_id') && ! empty($ugovor->odobrena_ponuda_file_id)) {
            $request->merge(['odobrena_ponuda_file_id' => (int) $ugovor->odobrena_ponuda_file_id]);
        }
        if (! $request->filled('plan_id') && ! empty($ugovor->plan_ugovaranja_id)) {
            $request->merge(['plan_id' => (int) $ugovor->plan_ugovaranja_id]);
        }

        try {
            $data = $request->validate([
                'plan_id' => 'required|integer|exists:plan_ugovaranjas,id',
                'odobrena_ponuda_file_id' => 'nullable|integer|exists:plan_ugovaranja_files,id',
                'vrednost' => 'nullable|numeric',
                'valuta' => 'nullable|string|max:10',
                'uslovi_placanja' => 'nullable|string|max:5000',
                'avans' => 'nullable|boolean',
                'avans_tip' => 'nullable|in:procenat,iznos',
                'avans_iznos' => [
                    'nullable',
                    'numeric',
                    'min:0',
                    function ($attribute, $value, $fail) use ($request) {
                        if ($value === null || $value === '') {
                            return;
                        }
                        $tip = (string) $request->input('avans_tip', 'procenat');
                        if ($tip !== 'iznos' && (float) $value > 100) {
                            $fail('Procenat avansa ne sme biti veći od 100.');
                        }
                    },
                ],
                'avans_osnova_datuma' => 'nullable|in:uvodjenje_u_posao,potpisivanje_ugovora',
                'datum_potpisivanja' => 'nullable|date',
                'pocetak' => 'nullable|date',
                'kraj' => 'nullable|date',
                'napomene' => 'nullable|string|max:5000',
                'bznr' => 'nullable|boolean',
                'otpad' => 'nullable|boolean',
                'garancija_instrument' => 'nullable|in:bankarska_garancija,menica',
                'garancija_tip' => 'nullable|in:dobro_izvrsenje_posla,garancija_garantni_rok,depozit',
                'garancija_procenat' => 'nullable|numeric|min:0|max:100',
                'supplier_id' => 'nullable|integer|exists:poslovni_partners,id',
                'file' => 'nullable|file|max:512000',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($request->expectsJson() || $request->boolean('_ajax')) {
                $flat = collect($e->errors())->flatten()->implode(' ');
                return response()->json([
                    'success' => false,
                    'error' => $flat !== '' ? $flat : 'Validacija nije prošla.',
                    'errors' => $e->errors(),
                ], 422);
            }
            throw $e;
        }

        $plan = PlanUgovaranja::where('project_id', $project->id)
            ->where('id', (int) $data['plan_id'])
            ->first();

        if (!$plan) {
            if ($request->expectsJson() || $request->boolean('_ajax')) {
                return response()->json(['success' => false, 'error' => 'Izabrana stavka plana nije pronađena za ovaj projekat.'], 422);
            }
            return back()->with('error', 'Izabrana stavka plana nije pronađena za ovaj projekat.');
        }

        $odobrenaFileId = (int) ($data['odobrena_ponuda_file_id'] ?? $ugovor->odobrena_ponuda_file_id ?? 0);
        $odobrenaFile = null;
        if ($odobrenaFileId > 0) {
            $odobrenaFile = PlanUgovaranjaFile::where('id', $odobrenaFileId)
                ->where('type', 'odobrena_ponuda')
                ->first();
            if ($odobrenaFile && (int) $odobrenaFile->plan_ugovaranja_id !== (int) $plan->id) {
                // Dozvoli ako je ista odobrena premeštanjem plana — inače traži na novom planu.
                $onPlan = PlanUgovaranjaFile::where('id', $odobrenaFileId)
                    ->where('plan_ugovaranja_id', $plan->id)
                    ->where('type', 'odobrena_ponuda')
                    ->first();
                if ($onPlan) {
                    $odobrenaFile = $onPlan;
                }
            }
        }

        if (! $odobrenaFile) {
            $odobrenaFile = PlanUgovaranjaFile::where('plan_ugovaranja_id', $plan->id)
                ->where('type', 'odobrena_ponuda')
                ->orderByDesc('id')
                ->first();
        }

        if (! $odobrenaFile) {
            if ($request->expectsJson() || $request->boolean('_ajax')) {
                return response()->json(['success' => false, 'error' => 'Nema odobrene ponude za izabranu stavku plana.'], 422);
            }
            return back()->with('error', 'Nema odobrene ponude za izabranu stavku plana.');
        }

        $odobrenaTaken = UgovorPodizvodjac::where('odobrena_ponuda_file_id', $odobrenaFile->id)
            ->where('id', '<>', $ugovor->id)
            ->exists();

        if ($odobrenaTaken) {
            if ($request->expectsJson() || $request->boolean('_ajax')) {
                return response()->json(['success' => false, 'error' => 'Ova odobrena ponuda je već povezana sa drugim ugovorom (1:1).'], 422);
            }
            return back()->with('error', 'Ova odobrena ponuda je već povezana sa drugim ugovorom (1:1).');
        }

        $garInstrument = (string) $request->input('garancija_instrument', '');
        $garTip = (string) $request->input('garancija_tip', '');
        $garProc = array_key_exists('garancija_procenat', $data) && $data['garancija_procenat'] !== null && $data['garancija_procenat'] !== ''
            ? (float) $data['garancija_procenat']
            : null;

        $vrednost = array_key_exists('vrednost', $data)
            ? ($data['vrednost'] !== null && $data['vrednost'] !== '' ? (float) $data['vrednost'] : null)
            : $ugovor->vrednost;
        // Ako je polje poslato prazno, zadrži staru vrednost (ne briši greškom).
        if ($request->exists('vrednost') && ($request->input('vrednost') === null || $request->input('vrednost') === '')) {
            $vrednost = $ugovor->vrednost;
        }

        $update = [
            'plan_ugovaranja_id' => $plan->id,
            'odobrena_ponuda_file_id' => $odobrenaFile->id,
            'vrednost' => $vrednost,
            'valuta' => $data['valuta'] !== '' ? ($data['valuta'] ?? $ugovor->valuta) : $ugovor->valuta,
            'uslovi_placanja' => $data['uslovi_placanja'] ?? $ugovor->uslovi_placanja,
            'napomene' => $data['napomene'] ?? $ugovor->napomene,
            'pocetak' => $data['pocetak'] ?? $ugovor->pocetak,
            'kraj' => $data['kraj'] ?? $ugovor->kraj,
            'avans' => (bool) $request->boolean('avans', (bool) $ugovor->avans),
            'avans_iznos' => array_key_exists('avans_iznos', $data) && $data['avans_iznos'] !== null
                ? (float) $data['avans_iznos']
                : $ugovor->avans_iznos,
            'avans_tip' => array_key_exists('avans_tip', $data) && $data['avans_tip']
                ? ((string) $data['avans_tip'] === 'iznos' ? 'iznos' : 'procenat')
                : ($ugovor->avans_tip ?: 'procenat'),
            'avans_osnova_datuma' => array_key_exists('avans_osnova_datuma', $data) && $data['avans_osnova_datuma']
                ? ((string) $data['avans_osnova_datuma'] === 'uvodjenje_u_posao'
                    ? 'uvodjenje_u_posao'
                    : 'potpisivanje_ugovora')
                : ($ugovor->avans_osnova_datuma ?: 'potpisivanje_ugovora'),
            'datum_potpisivanja' => array_key_exists('datum_potpisivanja', $data)
                ? ($data['datum_potpisivanja'] ?: null)
                : $ugovor->datum_potpisivanja,
            'bznr' => (bool) $request->boolean('bznr', (bool) $ugovor->bznr),
            'otpad' => (bool) $request->boolean('otpad', (bool) $ugovor->otpad),
            'bankarska_garancija' => $garInstrument === 'bankarska_garancija',
            'menica' => $garInstrument === 'menica',
            'dobro_izvrsenje_posla' => $garTip === 'dobro_izvrsenje_posla',
            'garancija_garantni_rok' => $garTip === 'garancija_garantni_rok',
            'depozit' => $garTip === 'depozit',
            'garancija_procenat' => $garProc,
        ];

        if (!empty($data['supplier_id'])) {
            $update['poslovni_partner_id'] = (int) $data['supplier_id'];
        }

        $currentPlanFile = PlanUgovaranjaFile::where('plan_ugovaranja_id', $ugovor->plan_ugovaranja_id)
            ->where('type', 'ugovor')
            ->when($ugovor->created_at, function ($q) use ($ugovor) {
                $q->where('created_at', '<=', $ugovor->created_at);
            })
            ->orderBy('created_at', 'desc')
            ->first();

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $originalName = $file->getClientOriginalName();

            try {
                $driveUpload = $this->uploadPodizvodjacDokumentToDrive(
                    $project,
                    $file,
                    self::DRIVE_UGOVORI_PODIZVODJACI,
                    $originalName
                );
            } catch (\Throwable $e) {
                if ($request->expectsJson() || $request->boolean('_ajax')) {
                    return response()->json([
                        'success' => false,
                        'error' => 'Upload na Drive nije uspeo: ' . $e->getMessage(),
                    ], 422);
                }

                return back()->with('error', 'Upload na Drive nije uspeo: ' . $e->getMessage());
            }

            $driveFileId = $driveUpload['id'];

            if ($currentPlanFile) {
                $currentPlanFile->update([
                    'plan_ugovaranja_id' => $plan->id,
                    'filename' => $originalName,
                    'google_file_id' => $driveFileId,
                ]);
            } else {
                $planFile = PlanUgovaranjaFile::create([
                    'plan_ugovaranja_id' => $plan->id,
                    'type' => 'ugovor',
                    'filename' => $originalName,
                    'google_file_id' => $driveFileId,
                    'value' => 0,
                    'currency' => null,
                ]);
                // Veza ugovor -> fajl nije eksplicitna u šemi; backdate čuva postojeću logiku prikaza fajla za ovaj ugovor.
                if ($ugovor->created_at) {
                    $planFile->forceFill(['created_at' => $ugovor->created_at])->save();
                }
            }

            $update['google_file_id'] = $driveFileId;
        } elseif ($currentPlanFile && (int) $currentPlanFile->plan_ugovaranja_id !== (int) $plan->id) {
            $currentPlanFile->update(['plan_ugovaranja_id' => $plan->id]);
        }

        $ugovor->update($update);

        if ($request->expectsJson() || $request->boolean('_ajax')) {
            return response()->json([
                'success' => true,
                'ugovor_id' => $ugovor->id,
            ]);
        }

        return redirect()->route('plan.podugovaranja.index', $project->id)
            ->with('success', 'Ugovor je uspešno ažuriran.');
    }

    /**
     * Obriši ugovor podizvođača (autor ili admin/superadmin).
     */
    public function deleteUgovor(Request $request, $projectId, $ugovorId)
    {
        $project = Project::findOrFail($projectId);

        $ugovor = UgovorPodizvodjac::where('id', $ugovorId)
            ->whereHas('planUgovaranja', function ($q) use ($project) {
                $q->where('project_id', $project->id);
            })
            ->with(['aneksi', 'planUgovaranja'])
            ->first();

        if (! $ugovor) {
            if ($request->expectsJson() || $request->boolean('_ajax')) {
                return response()->json(['success' => false, 'error' => 'Ugovor nije pronađen za ovaj projekat.'], 404);
            }

            return back()->with('error', 'Ugovor nije pronađen za ovaj projekat.');
        }

        if (! $ugovor->canBeDeletedBy(auth()->user())) {
            if ($request->expectsJson() || $request->boolean('_ajax')) {
                return response()->json([
                    'success' => false,
                    'error' => 'Nemate dozvolu da obrišete ovaj ugovor. Može ga obrisati samo korisnik koji ga je dodao (ili admin).',
                ], 403);
            }

            abort(403, 'Nemate dozvolu da obrišete ovaj ugovor. Može ga obrisati samo korisnik koji ga je dodao (ili admin).');
        }

        $planId = (int) $ugovor->plan_ugovaranja_id;
        $googleFileId = $ugovor->google_file_id;

        DB::transaction(function () use ($ugovor, $planId, $googleFileId) {
            $ugovor->aneksi()->delete();

            if (Schema::hasTable('situacija_ulazna') && Schema::hasColumn('situacija_ulazna', 'ugovor_podizvodjac_id')) {
                $q = DB::table('situacija_ulazna')->where('ugovor_podizvodjac_id', $ugovor->id);
                $update = ['ugovor_podizvodjac_id' => null];
                if (Schema::hasColumn('situacija_ulazna', 'anex_ugovor_podizvodjac_id')) {
                    $update['anex_ugovor_podizvodjac_id'] = null;
                }
                $q->update($update);
            }

            if (Schema::hasTable('podugovaranja_dinamika')) {
                DB::table('podugovaranja_dinamika')->where('document_id', $ugovor->id)->delete();
            }

            if ($googleFileId) {
                PlanUgovaranjaFile::where('plan_ugovaranja_id', $planId)
                    ->where('type', 'ugovor')
                    ->where('google_file_id', $googleFileId)
                    ->delete();
            }

            $ugovor->delete();

            if ($planId > 0 && ! UgovorPodizvodjac::where('plan_ugovaranja_id', $planId)->exists()) {
                $plan = PlanUgovaranja::find($planId);
                if ($plan && (string) ($plan->status ?? '') === 'ugovoreno') {
                    $plan->status = 'u toku ugovaranja';
                    $plan->save();
                }
            }
        });

        if ($request->expectsJson() || $request->boolean('_ajax')) {
            return response()->json(['success' => true]);
        }

        return redirect()->route('plan.podugovaranja.index', $project->id)
            ->with('success', 'Ugovor podizvođača je obrisan.');
    }

    public function tag(Request $request, $projectId)
    {
        $request->validate([
            'document_id' => 'required|string',
            'dinamika_ids' => 'required|array',
            'dinamika_ids.*' => 'integer'
        ]);

        if (!Schema::hasTable('podugovaranja_dinamika')) {
            return response()->json(['error' => 'Pivot table podugovaranja_dinamika does not exist. Run migrations.'], 500);
        }

        $raw = $request->input('document_id');
        $dinamikaIds = $request->input('dinamika_ids');
        $hasDocumentType = Schema::hasColumn('podugovaranja_dinamika', 'document_type');

        // parse prefixed id format 'u:123' (ugovor) or 'a:456' (anex)
        $docType = null;
        $id = null;
        if (is_string($raw) && str_contains($raw, ':')) {
            [$prefix, $val] = explode(':', $raw, 2);
            $docType = $prefix === 'a' ? 'anex' : 'ugovor';
            $id = (int) $val;
        } elseif (is_numeric($raw)) {
            $id = (int) $raw;
            $docType = 'ugovor';
        }

        $ugovor = null;
        $documentId = $id;
        if ($docType === 'anex') {
            $anex = AnexUgovorPodizvodjac::find($id);
            if (!$anex) {
                return response()->json(['error' => 'Document not found'], 404);
            }
            $ugovor = $anex->ugovor ?? UgovorPodizvodjac::find($anex->ugovor_podizvodjac_id);
        } else {
            $ugovor = UgovorPodizvodjac::find($id);
        }
        if (!$ugovor) {
            return response()->json(['error' => 'Document not found'], 404);
        }

        // Ako ugovor nema plan_ugovaranja_id, na osnovu izabranih stavki dinamike pronađi ili kreiraj plan
        if (!$ugovor->plan_ugovaranja_id && !empty($dinamikaIds)) {
            $stavke = DinamikaIzvodjenja::whereIn('id', $dinamikaIds)
                ->where('project_id', $projectId)
                ->get();
            $plan = null;
            foreach ($stavke as $s) {
                if ($s->plan_ugovaranja_id) {
                    $existing = PlanUgovaranja::where('id', $s->plan_ugovaranja_id)->where('project_id', $projectId)->first();
                    if ($existing) {
                        $plan = $existing;
                        break;
                    }
                }
            }
            if (!$plan) {
                $sifra = $stavke->map(fn ($s) => trim((string)($s->sifra_ugovaranja ?? '')))->filter()->first();
                if ($sifra !== null && $sifra !== '') {
                    $plan = PlanUgovaranja::where('project_id', $projectId)->where('sifra_ugovaranja', $sifra)->first();
                    if (!$plan) {
                        $plan = PlanUgovaranja::createIfHasSifra([
                            'project_id' => $projectId,
                            'sifra_ugovaranja' => $sifra,
                        ]);
                    }
                }
            }
            if ($plan) {
                $ugovor->update(['plan_ugovaranja_id' => $plan->id]);
            }
        }

        // Obriši stare veze za ovaj dokument
        $q = DB::table('podugovaranja_dinamika')->where('document_id', $documentId);
        if ($hasDocumentType) {
            $q->where('document_type', $docType ?? 'ugovor');
        }
        $q->delete();

        // Ubaci nove veze
        $rows = [];
        foreach ($dinamikaIds as $dinId) {
            $row = ['document_id' => $documentId, 'dinamika_stavka_id' => $dinId];
            if ($hasDocumentType) {
                $row['document_type'] = $docType ?? 'ugovor';
            }
            $rows[] = $row;
        }
        if (!empty($rows)) {
            DB::table('podugovaranja_dinamika')->insert($rows);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Panel za ažuriranje odobrene ponude i dinamike izvođenja.
     * Upload odobrene ponude sa obaveznim izborom stavki iz dinamike (ili kreiranjem novih).
     */
    public function indexOdobrenaPonuda(Request $request, $projectId)
    {
        $project = Project::findOrFail($projectId);
        $planIds = PlanUgovaranja::where('project_id', $projectId)->pluck('id')->all();
        $dinamikaStavke = \App\Http\Controllers\PlanUgovaranjaController::fetchDinamikaForProject($projectId);
        // Za novo uparivanje: samo stavke koje još nisu vezane za stavku plana (modal „Izmeni / dodaj“ i dalje vidi sve).
        $dinamikaStavkeSlobodne = $dinamikaStavke->filter(function ($d) {
            return empty($d->plan_ugovaranja_id);
        })->values();

        // Ponude sa dokumentom (saglasnost nije obavezna) — biraju se i na analizi i ovde
        $tenderId = $project->tender_id;

        $odobrenePonudeSaSaglasnoscu = $this->fetchOdobrenePonudeSaSaglasnoscuForProject((int) $projectId, $tenderId);

        // Isti Google fajl ne prikazujemo duplo (već je u listi iz analize ponuda)
        $googleIdsIzAnalize = $odobrenePonudeSaSaglasnoscu->pluck('google_file_id')->filter()->unique()->values()->all();

        // Odobrene ponude sa plana podugovaranja / plana ugovaranja (Drive ili lokalni public upload)
        $odobrenePonudeSaPlana = PlanUgovaranjaFile::where('type', 'odobrena_ponuda')
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->where(function ($q) {
                $q->whereNotNull('google_file_id')
                    ->orWhere(function ($q2) {
                        $q2->whereNotNull('filename')->where('filename', '<>', '');
                    });
            })
            ->with([
                'plan' => function ($q) {
                    $q->select('id', 'project_id', 'grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id', 'kooperant', 'vrednost_radova', 'poslovni_partner_id');
                },
                'plan.grupaRadova',
                'plan.vrstaRadova',
                'plan.pozicijaRadova',
                'plan.poslovniPartner',
            ])
            ->orderByDesc('id')
            ->get()
            ->filter(function ($f) use ($googleIdsIzAnalize) {
                if (!empty($f->google_file_id) && in_array($f->google_file_id, $googleIdsIzAnalize, true)) {
                    return false;
                }

                return true;
            })
            ->values();

        // Postojeća grupisanja: PonudaDokument na planu ILI upload odobrene ponude direktno na plan
        $grupisaneStavkePlana = $this->planStavkeSaOdobrenomQuery($projectId)
            ->with([
                'odobrenaPonuda.ponuda.poslovniPartner',
                'odobrenaListaPonuda.poslovniPartner',
                'dinamike',
                'files' => function ($q) {
                    $q->where('type', 'odobrena_ponuda')->orderByDesc('id');
                },
            ])
            ->orderByDesc('id')
            ->get();

        $planStavke = PlanUgovaranja::where('project_id', $projectId)
            ->with(['grupaRadova', 'vrstaRadova', 'pozicijaRadova', 'podpozicijaRadova'])
            ->orderBy('sifra_ugovaranja')
            ->orderBy('id')
            ->get();

        return view('plan.ugovaranja.azuriranje_odobrene_ponude', compact(
            'project',
            'dinamikaStavke',
            'dinamikaStavkeSlobodne',
            'odobrenePonudeSaSaglasnoscu',
            'odobrenePonudeSaPlana',
            'grupisaneStavkePlana',
            'planStavke'
        ));
    }

    /**
     * Upari odobrenu ponudu (PonudaDokument sa saglasnošću) sa izabranim stavkama dinamike.
     * Kreira novu stavku plana (status u toku ugovaranja) i prebacuje izabrane dinamika stavke pod nju.
     * Stare 1:1 plan stavke (planirano) bez dinamike se soft-delete.
     */
    public function linkOdobrenaPonudaToDinamika(Request $request, $projectId)
    {
        $request->validate([
            'ponuda_dokument_id' => 'nullable|integer|exists:ponuda_dokuments,id',
            'plan_odobrena_file_id' => 'nullable|integer|exists:plan_ugovaranja_files,id',
            'plan_id' => 'required|integer|exists:plan_ugovaranjas,id',
            // dinamika_ids is intentionally not used here anymore (uparivanje ide samo na stavku plana)
            // 'dinamika_ids' => 'required|array|min:1',
            // 'dinamika_ids.*' => 'integer|exists:dinamika_izvodjenjas,id',
        ]);

        $pid = (int) $request->input('ponuda_dokument_id', 0);
        $fid = (int) $request->input('plan_odobrena_file_id', 0);
        if (($pid <= 0 && $fid <= 0) || ($pid > 0 && $fid > 0)) {
            return response()->json(['error' => 'Izaberite tačno jednu odobrenu ponudu (iz analize ili sa plana).'], 422);
        }

        $project = Project::findOrFail($projectId);
        $tenderId = $project->tender_id;

        // Dinamika linkovanje je izbačeno sa ove strane (radi se na strani ažuriranja plana ugovaranja).
        // $dinamikaIds = ...
        // $dinamike = ...

        $planId = (int) $request->input('plan_id');
        $plan = PlanUgovaranja::where('project_id', $projectId)->where('id', $planId)->firstOrFail();
        $newPlanId = $plan->id;

        try {
            if ($pid > 0) {
                $doc = PonudaDokument::where('id', $pid)
                    ->where(function ($q) {
                        $q->where(function ($q2) {
                            $q2->whereNotNull('google_file_id')->where('google_file_id', '<>', '');
                        })->orWhere(function ($q2) {
                            $q2->whereNotNull('filename')->where('filename', '<>', '');
                        })->orWhere('approved', true);
                    })
                    ->with(['ponuda.poslovniPartner'])
                    ->firstOrFail();

                $ponuda = $doc->ponuda;
                if (!$ponuda) {
                    return response()->json(['error' => 'Dokument nije povezan sa ponudom.'], 422);
                }

                $ok =
                    ((int) ($ponuda->project_id ?? 0) === (int) $projectId) ||
                    (!empty($tenderId) && (int) ($ponuda->tender_id ?? 0) === (int) $tenderId);

                if (!$ok) {
                    return response()->json(['error' => 'Ponuda nije u ovom projektu/tenderu.'], 403);
                }

                $listaPonudaId = (int) ($doc->lista_ponuda_id ?? 0);

                DB::transaction(function () use ($plan, $doc, $listaPonudaId, $ponuda) {
                    // Uparivanjem se dokument tretira kao odobren (ako već nije).
                    if (! $doc->approved) {
                        $doc->approved = true;
                        $doc->save();
                    }
                    if ($listaPonudaId > 0) {
                        ListaPonuda::where('id', $listaPonudaId)->update([
                            'finalna' => 'yes',
                            'odobrio_user_id' => auth()->id(),
                        ]);
                    }

                    $plan->status = 'u toku ugovaranja';
                    $plan->odobrena_document_id = $doc->id;
                    $plan->odobrena_lista_ponuda_id = $listaPonudaId ?: null;

                    if (!empty($ponuda->vrednost_radova) && (float) $ponuda->vrednost_radova > 0) {
                        $plan->vrednost_radova = $ponuda->vrednost_radova;
                    }
                    if (!empty($ponuda->poslovni_partner_id)) {
                        $plan->poslovni_partner_id = $ponuda->poslovni_partner_id;
                    }
                    if (empty($plan->kooperant)) {
                        $plan->kooperant = $ponuda->poslovniPartner?->naziv ?? $ponuda->naziv_ponudjaca;
                    }
                    if (empty($plan->opis)) {
                        $plan->opis = $doc->filename ? ('Odobrena ponuda: ' . $doc->filename) : 'Odobrena ponuda';
                    }

                    $plan->save();
                });
            } else {
                $file = PlanUgovaranjaFile::where('id', $fid)
                    ->where('type', 'odobrena_ponuda')
                    ->with(['plan.poslovniPartner'])
                    ->firstOrFail();

                $sourcePlan = $file->plan;
                if (!$sourcePlan || (int) $sourcePlan->project_id !== (int) $projectId) {
                    return response()->json(['error' => 'Dokument nije na planu ovog projekta.'], 403);
                }

                $matchedDoc = null;
                if (!empty($file->google_file_id)) {
                    $matchedDoc = PonudaDokument::where('google_file_id', $file->google_file_id)
                        ->where('approved', true)
                        ->with(['ponuda.poslovniPartner'])
                        ->whereHas('ponuda', function ($q) use ($projectId, $tenderId) {
                            $q->where(function ($q2) use ($projectId, $tenderId) {
                                $q2->where('project_id', $projectId);
                                if ($tenderId) {
                                    $q2->orWhere('tender_id', $tenderId);
                                }
                            });
                        })
                        ->first();
                }

                $listaPonudaId = $matchedDoc ? (int) ($matchedDoc->lista_ponuda_id ?? 0) : (int) ($sourcePlan->odobrena_lista_ponuda_id ?? 0);
                $odobrenaDocId = $matchedDoc?->id ?: ($sourcePlan->odobrena_document_id ?: null);

                DB::transaction(function () use ($file, $sourcePlan, $plan, $listaPonudaId, $odobrenaDocId, $matchedDoc) {
                    $targetPlan = $plan;
                    if ((int) $file->plan_ugovaranja_id !== (int) $targetPlan->id) {
                        $file->plan_ugovaranja_id = $targetPlan->id;
                        $file->save();
                    }
                    // Izvor podataka za prenos na plan:
                    // 1) ako postoji poklapanje sa PonudaDokument (analiza), uzmi iz ponude;
                    // 2) u suprotnom uzmi iz postojeće stavke plana/fajla sa plana.
                    $vredFromFile = $file->value ?? null;
                    $vredPlan = $targetPlan->vrednost_radova ?: $sourcePlan->vrednost_radova;
                    $vredLista = $matchedDoc?->ponuda?->vrednost_radova;
                    $sourceVrednost = $vredLista;
                    if ($sourceVrednost === null || (float) $sourceVrednost <= 0) {
                        $sourceVrednost = ((float) ($vredFromFile ?? 0) > 0) ? $vredFromFile : $vredPlan;
                    }

                    $sourcePartnerId = $matchedDoc?->ponuda?->poslovni_partner_id
                        ?: $sourcePlan->poslovni_partner_id
                        ?: $targetPlan->poslovni_partner_id;
                    $sourceKooperant = $matchedDoc?->ponuda?->poslovniPartner?->naziv
                        ?? $matchedDoc?->ponuda?->naziv_ponudjaca
                        ?? $sourcePlan->poslovniPartner?->naziv
                        ?? $sourcePlan->kooperant
                        ?? $targetPlan->kooperant;
                    $sourceValuta = $file->currency ?: ($targetPlan->valuta ?? $sourcePlan->valuta ?? null);

                    $targetPlan->status = 'u toku ugovaranja';
                    if ($odobrenaDocId) {
                        $targetPlan->odobrena_document_id = $odobrenaDocId;
                    }
                    if ($listaPonudaId > 0) {
                        $targetPlan->odobrena_lista_ponuda_id = $listaPonudaId;
                    }

                    if ($sourceVrednost !== null && (float) $sourceVrednost > 0) {
                        $targetPlan->vrednost_radova = $sourceVrednost;
                    }
                    if (!empty($sourceValuta) && Schema::hasColumn('plan_ugovaranjas', 'valuta')) {
                        $targetPlan->valuta = $sourceValuta;
                    }

                    if (!empty($sourcePartnerId)) {
                        $targetPlan->poslovni_partner_id = $sourcePartnerId;
                    }
                    if (!empty($sourceKooperant)) {
                        $targetPlan->kooperant = $sourceKooperant;
                    }

                    if (empty($targetPlan->opis)) {
                        $targetPlan->opis = $file->filename ? ('Odobrena ponuda: ' . $file->filename) : 'Odobrena ponuda (plan)';
                    }

                    $targetPlan->save();
                });
            }
        } catch (\Throwable $e) {
            \Log::error('linkOdobrenaPonudaToDinamika failed: ' . $e->getMessage(), [
                'project_id' => $projectId,
                'ponuda_dokument_id' => $request->input('ponuda_dokument_id'),
                'plan_odobrena_file_id' => $request->input('plan_odobrena_file_id'),
            ]);
            return response()->json(['error' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'plan_id' => $newPlanId]);
    }

    /**
     * Soft-delete stare 1:1 plan stavke koje su ostale bez dinamike i bez sadržaja.
     *
     * @param  int|null  $skipPlanId  plan na koji smo upravo vezali (ne brišemo ga u ovoj petlji)
     */
    private function softDeleteEmptyOldPlansAfterLink(int $projectId, array $oldPlanIds, ?int $skipPlanId): void
    {
        foreach ($oldPlanIds as $oldId) {
            if ($skipPlanId !== null && (int) $oldId === (int) $skipPlanId) {
                continue;
            }

            $hasAnyDinamika = DinamikaIzvodjenja::where('project_id', $projectId)
                ->where('plan_ugovaranja_id', $oldId)
                ->exists();
            if ($hasAnyDinamika) {
                continue;
            }

            $oldPlan = PlanUgovaranja::where('project_id', $projectId)->where('id', $oldId)->first();
            if (!$oldPlan) {
                continue;
            }

            $hasFiles = PlanUgovaranjaFile::where('plan_ugovaranja_id', $oldPlan->id)->exists();
            $hasUgovor = UgovorPodizvodjac::where('plan_ugovaranja_id', $oldPlan->id)->exists();

            $hasAnyLink =
                !empty($oldPlan->odobrena_document_id) ||
                !empty($oldPlan->odobrena_lista_ponuda_id) ||
                !empty($oldPlan->poslovni_partner_id) ||
                !empty($oldPlan->kooperant) ||
                ((float) ($oldPlan->vrednost_radova ?? 0)) > 0 ||
                $hasFiles ||
                $hasUgovor;

            if (($oldPlan->status ?? '') === 'planirano' && !$hasAnyLink) {
                $oldPlan->delete();
            }
        }
    }

    public function deleteEmptyGroupedPlan(Request $request, $projectId)
    {
        $request->validate([
            'plan_id' => 'required|integer|exists:plan_ugovaranjas,id',
        ]);

        $plan = PlanUgovaranja::where('project_id', $projectId)
            ->where('id', (int) $request->plan_id)
            ->firstOrFail();

        // Grupisanje: PonudaDokument na planu ili odobreni fajl uploadovan direktno na plan
        $imaOdobrenFajlNaPlanu = PlanUgovaranjaFile::where('plan_ugovaranja_id', $plan->id)
            ->where('type', 'odobrena_ponuda')
            ->whereNotNull('google_file_id')
            ->exists();

        if (empty($plan->odobrena_document_id) && !$imaOdobrenFajlNaPlanu) {
            return response()->json(['error' => 'Ova stavka nije grupisanje odobrene ponude.'], 422);
        }

        $hasAnyDinamika = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('plan_ugovaranja_id', $plan->id)
            ->exists();

        if ($hasAnyDinamika) {
            return response()->json(['error' => 'Plan ima stavke dinamike i ne može se obrisati ovde.'], 422);
        }

        $plan->delete(); // soft delete
        return response()->json(['success' => true]);
    }

    /**
     * Sync stavke dinamike za POSTOJEĆU stavku plana (dodaj + ukloni).
     * Ne kreira novu stavku plana.
     */
    public function assignDinamikaToPlan(Request $request, $projectId)
    {
        $request->validate([
            'plan_id' => 'nullable|integer|exists:plan_ugovaranjas,id',
            'dinamika_ids' => 'nullable|array',
            'dinamika_ids.*' => 'integer|exists:dinamika_izvodjenjas,id',
            'tip_angazovanja' => 'nullable|in:rad,materijal,radimaterijal',
            'predmer_rb' => 'nullable|string|max:255',
            'jedinica_mere' => 'nullable|string|max:50',
            'kolicina' => ['nullable', 'string', 'max:50', 'regex:/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,3})?$/'],
            'krajnji_datum_podugovaranja' => 'nullable|date',
            'dopunska_ponuda' => 'nullable|boolean',
            'remove_unchecked' => 'nullable|boolean',
        ], [
            'kolicina.regex' => 'Količina mora biti u formatu 1.234,56 (tačka za hiljade, zarez za decimale).',
        ]);

        $dinamikaIds = array_values(array_unique(array_map('intval', (array) $request->input('dinamika_ids', []))));
        $planId = $request->input('plan_id');
        // Podrazumevano samo dodajemo; skidanje odčekiranih samo uz eksplicitnu potvrdu.
        $removeUnchecked = $request->boolean('remove_unchecked', false);

        // Nova stavka plana zahteva bar jednu dinamiku; postojeća može da se isprazni (naknadna izmena).
        if (empty($dinamikaIds) && empty($planId)) {
            return response()->json(['error' => 'Izaberite bar jednu stavku dinamike ili postojeću stavku plana.'], 422);
        }

        $dinamike = empty($dinamikaIds)
            ? collect()
            : DinamikaIzvodjenja::where('project_id', $projectId)
                ->whereIn('id', $dinamikaIds)
                ->orderBy('id')
                ->get();

        if ($dinamike->isEmpty() && empty($planId)) {
            return response()->json(['error' => 'Nema stavki dinamike.'], 422);
        }

        $plan = null;
        $existingPlanId = null;
        if (!empty($planId)) {
            $plan = PlanUgovaranja::where('project_id', $projectId)
                ->where('id', (int) $planId)
                ->firstOrFail();
            $existingPlanId = (int) $plan->id;
        }

        $tipAngazovanja = $request->input('tip_angazovanja');
        $predmerRb = $request->input('predmer_rb');
        $jedinicaMere = $tipAngazovanja === 'materijal' ? trim((string) $request->input('jedinica_mere', '')) : '';
        $kolicina = $tipAngazovanja === 'materijal' ? trim((string) $request->input('kolicina', '')) : null;
        $krajnjiDatumPod = $request->input('krajnji_datum_podugovaranja');
        $dopunskaPonuda = (bool) $request->boolean('dopunska_ponuda', false);
        DB::transaction(function () use (&$plan, $projectId, $dinamike, $tipAngazovanja, $predmerRb, $jedinicaMere, $kolicina, $krajnjiDatumPod, $dopunskaPonuda, $removeUnchecked, $existingPlanId) {
            // Ako nije izabrana stavka plana, kreiraj novu i dodeli stavke dinamike na nju
            if (!$plan) {
                $first = $dinamike->first();
                if (!$first) {
                    throw new \InvalidArgumentException('Nema stavki dinamike za kreiranje plana.');
                }
                $verzija = (int) ($dinamike->max('verzija_br') ?? 1);
                $sifra = trim((string) ($first->sifra_ugovaranja ?? $first->sifra ?? ''));

                $createData = [
                    'project_id' => $projectId,
                    'user_id' => (string) auth()->id(),
                    'parent_id' => '0',
                    'status' => 'planirano',
                    'grupa_radova_id' => $first->grupa_radova_id,
                    'vrsta_radova_id' => $first->vrsta_radova_id,
                    'pozicija_radova_id' => $first->pozicija_radova_id,
                    ...(Schema::hasColumn('plan_ugovaranjas', 'sifra_ugovaranja')
                        ? ['sifra_ugovaranja' => $sifra !== '' ? $sifra : null]
                        : []),
                    ...(Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id')
                        ? ['podpozicija_radova_id' => $first->podpozicija_radova_id]
                        : []),
                    'pocetak_ir' => $dinamike->min('pocetak_ir'),
                    ...(Schema::hasColumn('plan_ugovaranjas', 'kraj_ir')
                        ? ['kraj_ir' => $dinamike->max('kraj_ir')]
                        : []),
                    'verzija_dinamike_br' => $verzija,
                    'opis' => 'Plan podugovaranja (auto) — ' . \Illuminate\Support\Str::limit((string) ($first->opis_radova ?? ''), 60),
                ];

                if (!empty($tipAngazovanja) && Schema::hasColumn('plan_ugovaranjas', 'vrsta_obracuna')) {
                    $createData['vrsta_obracuna'] = $tipAngazovanja;
                }
                if (!empty($predmerRb) && Schema::hasColumn('plan_ugovaranjas', 'sifra')) {
                    $createData['sifra'] = $predmerRb;
                }
                if ($tipAngazovanja === 'materijal' && Schema::hasColumn('plan_ugovaranjas', 'jedinica_mere')) {
                    $createData['jedinica_mere'] = $jedinicaMere !== '' ? $jedinicaMere : null;
                }
                if ($tipAngazovanja === 'materijal' && Schema::hasColumn('plan_ugovaranjas', 'kolicina')) {
                    $createData['kolicina'] = $kolicina;
                }
                if (!empty($krajnjiDatumPod) && Schema::hasColumn('plan_ugovaranjas', 'krajnji_datum_odobrenje_podizvodjaca')) {
                    // using existing column for this deadline
                    $createData['krajnji_datum_odobrenje_podizvodjaca'] = $krajnjiDatumPod;
                }
                if (Schema::hasColumn('plan_ugovaranjas', 'dopunska_ponuda')) {
                    $createData['dopunska_ponuda'] = $dopunskaPonuda;
                }

                $plan = PlanUgovaranja::createIfHasSifra($createData);
            }

            $desiredIds = $dinamike->pluck('id')->map(fn ($v) => (int) $v)->all();
            $currentlyAssignedIds = DinamikaIzvodjenja::where('project_id', $plan->project_id)
                ->where('plan_ugovaranja_id', $plan->id)
                ->pluck('id')
                ->map(fn ($v) => (int) $v)
                ->all();

            if (Schema::hasTable('dinamika_plan_links')) {
                $fromLinks = \DB::table('dinamika_plan_links')
                    ->where('plan_id', $plan->id)
                    ->pluck('dinamika_id')
                    ->map(fn ($v) => (int) $v)
                    ->all();
                $currentlyAssignedIds = array_values(array_unique(array_merge($currentlyAssignedIds, $fromLinks)));
            }

            $toAdd = array_values(array_diff($desiredIds, $currentlyAssignedIds));
            // Postojeći plan: skidaj odčekirane samo uz eksplicitni remove_unchecked.
            // Nova stavka plana: nema prethodnih veza za skidanje.
            $toRemove = ($existingPlanId && $removeUnchecked)
                ? array_values(array_diff($currentlyAssignedIds, $desiredIds))
                : [];

            // NEW: keep a separate link record per tip_angazovanja so dinamika can be on both plans
            if (!empty($toAdd)) {
                $rows = [];
                foreach ($toAdd as $did) {
                    $rows[] = [
                        'project_id' => (int) $plan->project_id,
                        'dinamika_id' => (int) $did,
                        'plan_id' => (int) $plan->id,
                        'tip_angazovanja' => $tipAngazovanja ?: null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                // insert ignore duplicates (unique: dinamika_id+plan_id+tip)
                try {
                    \DB::table('dinamika_plan_links')->insertOrIgnore($rows);
                } catch (\Throwable $e) {
                    // keep going; FK path remains for backward compatibility
                }

                // Backward compatibility: only write plan_ugovaranja_id for "rad" and "radimaterijal"
                if (in_array($tipAngazovanja, ['rad', 'radimaterijal'], true) || empty($tipAngazovanja)) {
                    DinamikaIzvodjenja::where('project_id', $plan->project_id)
                        ->whereIn('id', $toAdd)
                        ->update([
                            'plan_ugovaranja_id' => $plan->id,
                            'odobrena_lista_ponuda_id' => $plan->odobrena_lista_ponuda_id,
                            ...(Schema::hasColumn('dinamika_izvodjenjas', 'dopunska_ponuda')
                                ? ['dopunska_ponuda' => $dopunskaPonuda]
                                : []),
                        ]);
                }
            }

            if (!empty($toRemove)) {
                // Pri sinhronizaciji skidamo sve tipove veze za te stavke na ovom planu
                try {
                    \DB::table('dinamika_plan_links')
                        ->where('plan_id', $plan->id)
                        ->whereIn('dinamika_id', $toRemove)
                        ->delete();
                } catch (\Throwable $e) {
                }

                DinamikaIzvodjenja::where('project_id', $plan->project_id)
                    ->whereIn('id', $toRemove)
                    ->where('plan_ugovaranja_id', $plan->id)
                    ->update([
                        'plan_ugovaranja_id' => null,
                        'odobrena_lista_ponuda_id' => null,
                        ...(Schema::hasColumn('dinamika_izvodjenjas', 'dopunska_ponuda')
                            ? ['dopunska_ponuda' => false]
                            : []),
                    ]);
            }

            // popuni kategorije na planu ako fale (prva izabrana dinamika)
            $first = $dinamike->first();
            if ($first) {
                if (empty($plan->grupa_radova_id)) {
                    $plan->grupa_radova_id = $first->grupa_radova_id;
                }
                if (empty($plan->vrsta_radova_id)) {
                    $plan->vrsta_radova_id = $first->vrsta_radova_id;
                }
                if (empty($plan->pozicija_radova_id)) {
                    $plan->pozicija_radova_id = $first->pozicija_radova_id;
                }
                if (Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id') && empty($plan->podpozicija_radova_id)) {
                    $plan->podpozicija_radova_id = $first->podpozicija_radova_id;
                }
            }

            // ako plan ima odobren dokument, dopuni kooperanta/vrednost/ponudu i status
            $this->fillPlanFromApprovedDocument($plan);

            // apply optional metadata updates (for existing plan too)
            if (!empty($tipAngazovanja) && Schema::hasColumn('plan_ugovaranjas', 'vrsta_obracuna')) {
                $plan->vrsta_obracuna = $tipAngazovanja;
            }
            if (!empty($predmerRb) && Schema::hasColumn('plan_ugovaranjas', 'sifra')) {
                $plan->sifra = $predmerRb;
            }
            if ($tipAngazovanja === 'materijal' && Schema::hasColumn('plan_ugovaranjas', 'jedinica_mere')) {
                $plan->jedinica_mere = $jedinicaMere !== '' ? $jedinicaMere : null;
            }
            if ($tipAngazovanja === 'materijal' && Schema::hasColumn('plan_ugovaranjas', 'kolicina')) {
                $plan->kolicina = $kolicina;
            }
            if (!empty($krajnjiDatumPod) && Schema::hasColumn('plan_ugovaranjas', 'krajnji_datum_odobrenje_podizvodjaca')) {
                $plan->krajnji_datum_odobrenje_podizvodjaca = $krajnjiDatumPod;
            }
            if (Schema::hasColumn('plan_ugovaranjas', 'dopunska_ponuda')) {
                $plan->dopunska_ponuda = $dopunskaPonuda;
            }

            // Ensure all currently assigned dinamika rows reflect the flag (not only newly added)
            if (Schema::hasColumn('dinamika_izvodjenjas', 'dopunska_ponuda')) {
                DinamikaIzvodjenja::where('project_id', $plan->project_id)
                    ->where('plan_ugovaranja_id', $plan->id)
                    ->update(['dopunska_ponuda' => $dopunskaPonuda]);
            }
            // refresh dates range based on assigned dinamika (if any)
            $remaining = DinamikaIzvodjenja::where('project_id', $plan->project_id)
                ->where('plan_ugovaranja_id', $plan->id)
                ->get(['pocetak_ir', 'kraj_ir']);
            if ($remaining->isNotEmpty()) {
                $plan->pocetak_ir = $remaining->min('pocetak_ir');
                if (Schema::hasColumn('plan_ugovaranjas', 'kraj_ir')) {
                    $plan->kraj_ir = $remaining->max('kraj_ir');
                }
            }

            $plan->save();
        });

        return response()->json(['success' => true, 'plan_id' => $plan?->id]);
    }

    public function setManualPlaniranaVrednost(Request $request, $projectId)
    {
        $user = auth()->user();
        if (!$user || !$user->hasAnyRole([
            'admin',
            'superadmin',
            'Koordinator projekta',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Menadžer gradilišne dokumentacije',
            'Menadzer gradilisne dokumentacije',
        ])) {
            return response()->json(['error' => 'Nemate dozvolu za ručni unos vrednosti.'], 403);
        }

        $request->validate([
            'dinamika_id' => 'required|integer|exists:dinamika_izvodjenjas,id',
            'planirana_vrednost_radova' => 'required|numeric|min:0',
        ]);

        $stavka = DinamikaIzvodjenja::where('project_id', $projectId)
            ->where('id', (int) $request->dinamika_id)
            ->firstOrFail();

        if ((float) ($stavka->planirana_vrednost_radova ?? 0) > 0) {
            return response()->json(['error' => 'Stavka već ima planiranu vrednost.'], 422);
        }

        $stavka->planirana_vrednost_radova = $request->input('planirana_vrednost_radova');
        $stavka->planirana_vrednost_rucno = true;
        $stavka->updated_by = auth()->id();
        $stavka->save();

        return response()->json([
            'success' => true,
            'value' => (float) $stavka->planirana_vrednost_radova,
            'manual' => true,
        ]);
    }

    /**
     * Stara ruta sa strane plana podugovaranja — veza odobrene ponude sa stavkama dinamike.
     */
    public function linkOdobrenaPonuda(Request $request, $projectId)
    {
        return $this->updateOdobrenaPonudaLinks($request, $projectId);
    }

    /**
     * Izmena veza postojeće odobrene ponude sa stavkama dinamike (dodaj ili zameni listu).
     */
    public function updateOdobrenaPonudaLinks(Request $request, $projectId)
    {
        $request->validate([
            'odobrena_file_id' => 'required|integer',
            'dinamika_ids' => 'required|array|min:1',
            'dinamika_ids.*' => 'integer|exists:dinamika_izvodjenjas,id',
        ]);

        $file = PlanUgovaranjaFile::where('id', $request->odobrena_file_id)
            ->where('type', 'odobrena_ponuda')
            ->with('plan')
            ->firstOrFail();

        if (!$file->plan || (int) $file->plan->project_id !== (int) $projectId) {
            return response()->json(['error' => 'Unauthorized or file not in project.'], 403);
        }

        $planId = $file->plan_ugovaranja_id;
        $dinamikaIds = $request->input('dinamika_ids');

        DB::transaction(function () use ($projectId, $dinamikaIds, $planId) {
            // grupiši izabrane stavke dinamike pod jednu plan stavku
            DinamikaIzvodjenja::where('project_id', $projectId)
                ->whereIn('id', $dinamikaIds)
                ->update(['plan_ugovaranja_id' => $planId]);

            // na plan stavku upiši kategorije po PRVOJ izabranoj dinamici (ako nisu već setovane)
            $first = DinamikaIzvodjenja::where('project_id', $projectId)
                ->whereIn('id', $dinamikaIds)
                ->orderBy('id')
                ->first();

            if ($first) {
                $plan = PlanUgovaranja::where('id', $planId)->where('project_id', $projectId)->first();
                if ($plan) {
                    if (empty($plan->grupa_radova_id)) $plan->grupa_radova_id = $first->grupa_radova_id;
                    if (empty($plan->vrsta_radova_id)) $plan->vrsta_radova_id = $first->vrsta_radova_id;
                    if (empty($plan->pozicija_radova_id)) $plan->pozicija_radova_id = $first->pozicija_radova_id;
                    if (Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id') && empty($plan->podpozicija_radova_id)) {
                        $plan->podpozicija_radova_id = $first->podpozicija_radova_id;
                    }

                    // dopuni podatke o odobrenoj ponudi (ako postoje) i status
                    $this->fillPlanFromApprovedDocument($plan);
                    $plan->save();
                }
            }
        });

        if (Schema::hasTable('odobrena_ponuda_dinamika')) {
            DB::table('odobrena_ponuda_dinamika')->where('plan_ugovaranja_file_id', $file->id)->delete();
            $rows = array_map(fn ($dinId) => [
                'plan_ugovaranja_file_id' => $file->id,
                'dinamika_stavka_id' => $dinId,
                'created_at' => now(),
                'updated_at' => now(),
            ], $dinamikaIds);
            DB::table('odobrena_ponuda_dinamika')->insert($rows);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true]);
        }
        return redirect()->route('plan.odobrena-ponuda.index', $projectId)->with('success', 'Veze sa stavkama dinamike su sačuvane.');
    }

    /**
     * Upload odobrene ponude sa obaveznim plan_id i obaveznim izborom stavki dinamike.
     */
    public function uploadOdobrenaPonuda(Request $request, $projectId)
    {
        $request->validate([
            'plan_id' => 'required|integer|exists:plan_ugovaranjas,id',
            'file' => 'required|file|max:512000',
            'dinamika_ids' => 'required|array|min:1',
            'dinamika_ids.*' => 'integer|exists:dinamika_izvodjenjas,id',
        ]);

        $plan = PlanUgovaranja::where('id', $request->plan_id)->where('project_id', $projectId)->firstOrFail();
        $file = $request->file('file');
        $disk = 'public';
        $path = $file->store("odobrene-ponude/{$projectId}", $disk);

        $planFile = PlanUgovaranjaFile::create([
            'plan_ugovaranja_id' => $plan->id,
            'type' => 'odobrena_ponuda',
            'filename' => $path,
            'google_file_id' => null,
            'value' => (float) ($plan->vrednost_radova ?? 0),
            'currency' => !empty($plan->valuta) ? strtoupper(trim((string) $plan->valuta)) : null,
        ]);

        $dinamikaIds = $request->input('dinamika_ids');

        DB::transaction(function () use ($projectId, $dinamikaIds, $plan) {
            // grupiši izabrane stavke dinamike pod jednu plan stavku
            DinamikaIzvodjenja::where('project_id', $projectId)
                ->whereIn('id', $dinamikaIds)
                ->update(['plan_ugovaranja_id' => $plan->id]);

            // na plan stavku upiši kategorije po PRVOJ izabranoj dinamici (ako nisu već setovane)
            $first = DinamikaIzvodjenja::where('project_id', $projectId)
                ->whereIn('id', $dinamikaIds)
                ->orderBy('id')
                ->first();
            if ($first) {
                if (empty($plan->grupa_radova_id)) $plan->grupa_radova_id = $first->grupa_radova_id;
                if (empty($plan->vrsta_radova_id)) $plan->vrsta_radova_id = $first->vrsta_radova_id;
                if (empty($plan->pozicija_radova_id)) $plan->pozicija_radova_id = $first->pozicija_radova_id;
                    if (Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id') && empty($plan->podpozicija_radova_id)) {
                        $plan->podpozicija_radova_id = $first->podpozicija_radova_id;
                    }
            }

            // status: ima odobrenu ponudu => u toku ugovaranja
            $plan->status = 'u toku ugovaranja';
            $plan->save();
        });

        if (Schema::hasTable('odobrena_ponuda_dinamika')) {
            $rows = [];
            foreach ($dinamikaIds as $dinId) {
                $rows[] = [
                    'plan_ugovaranja_file_id' => $planFile->id,
                    'dinamika_stavka_id' => $dinId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
            DB::table('odobrena_ponuda_dinamika')->insert($rows);
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'file_id' => $planFile->id]);
        }
        return redirect()->route('plan.odobrena-ponuda.index', $projectId)->with('success', 'Odobrena ponuda je uploadovana i povezana sa stavkama dinamike.');
    }
}
