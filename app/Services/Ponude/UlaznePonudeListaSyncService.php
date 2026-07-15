<?php

namespace App\Services\Ponude;

use App\Http\Adapter\ProjectStorage;
use App\Models\ListaPonuda;
use App\Models\PlanUgovaranja;
use App\Models\PlanUgovaranjaFile;
use App\Models\PonudaDokument;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\Tender;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UlaznePonudeListaSyncService
{
    /** Putanja na Google Drive-u projekta (kao u PlanUgovaranjaController::uploadDocument). */
    public const DRIVE_ULAZNE_PONUDE_PATH = '1.0 Administracija/1.10 Ponude/1.10.2 Ulazne ponude';

    private static array $allowedExtensions = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'xlsm', 'csv', 'zip', 'rar', '7z', 'odt', 'ods', 'ppt', 'pptx',
    ];

    /**
     * @return list<Project>
     */
    private function projectsForTender(Tender $tender): array
    {
        $tender->loadMissing('project');

        return $tender->project ? [$tender->project] : [];
    }

    /**
     * @return array{drive_files: int, plan_files: int, already_on_lista: int}
     */
    public function preview(Tender $tender): array
    {
        $driveFiles = 0;
        $planFiles = 0;
        $knownIds = $this->existingGoogleFileIds((int) $tender->id);

        foreach ($this->projectsForTender($tender) as $project) {
            foreach ($this->collectDriveFilesForProject($project) as $f) {
                if (!in_array($f['google_file_id'], $knownIds, true)) {
                    $driveFiles++;
                }
            }
            foreach ($this->collectPlanPonudaFilesForProject($project) as $pf) {
                if (!empty($pf['google_file_id']) && !in_array($pf['google_file_id'], $knownIds, true)) {
                    $planFiles++;
                }
            }
        }

        return [
            'drive_files' => $driveFiles,
            'plan_files' => $planFiles,
            'already_on_lista' => count($knownIds),
        ];
    }

    /**
     * @return array{imported: int, skipped_exists: int, skipped_no_partner: int, errors: list<string>}
     */
    public function import(Tender $tender): array
    {
        $stats = [
            'imported' => 0,
            'skipped_exists' => 0,
            'skipped_no_partner' => 0,
            'errors' => [],
        ];

        $knownIds = $this->existingGoogleFileIds((int) $tender->id);

        foreach ($this->projectsForTender($tender) as $project) {
            foreach ($this->collectPlanPonudaFilesForProject($project) as $pf) {
                $gid = $pf['google_file_id'] ?? null;
                if (!$gid) {
                    continue;
                }
                if (in_array($gid, $knownIds, true)) {
                    $stats['skipped_exists']++;
                    continue;
                }
                try {
                    $listaId = $this->importFromPlanFile($tender, $project, $pf);
                    if ($listaId) {
                        $knownIds[] = $gid;
                        $stats['imported']++;
                    }
                } catch (\Throwable $e) {
                    $stats['errors'][] = 'Plan fajl #' . ($pf['id'] ?? '?') . ': ' . $e->getMessage();
                }
            }

            foreach ($this->collectDriveFilesForProject($project) as $driveFile) {
                $gid = $driveFile['google_file_id'];
                if (in_array($gid, $knownIds, true)) {
                    $stats['skipped_exists']++;
                    continue;
                }
                try {
                    $listaId = $this->importFromDriveFile($tender, $project, $driveFile);
                    if ($listaId) {
                        $knownIds[] = $gid;
                        $stats['imported']++;
                    } else {
                        $stats['skipped_no_partner']++;
                    }
                } catch (\Throwable $e) {
                    $stats['errors'][] = ($driveFile['filename'] ?? 'fajl') . ': ' . $e->getMessage();
                }
            }
        }

        return $stats;
    }

    /**
     * @return list<string>
     */
    private function existingGoogleFileIds(int $tenderId): array
    {
        return PonudaDokument::where('tender_id', $tenderId)
            ->whereNotNull('google_file_id')
            ->pluck('google_file_id')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectPlanPonudaFilesForProject(Project $project): array
    {
        $planIds = PlanUgovaranja::where('project_id', $project->id)->pluck('id');
        if ($planIds->isEmpty()) {
            return [];
        }

        return PlanUgovaranjaFile::where('type', 'ponuda')
            ->whereIn('plan_ugovaranja_id', $planIds)
            ->with(['plan.poslovniPartner', 'plan.grupaRadova'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (PlanUgovaranjaFile $f) => [
                'id' => $f->id,
                'google_file_id' => $f->google_file_id,
                'filename' => $f->filename,
                'value' => $f->value,
                'currency' => $f->currency,
                'plan' => $f->plan,
                'created_at' => $f->created_at,
            ])
            ->all();
    }

    /**
     * @return list<array{google_file_id: string, filename: string, parent_folder: ?string, modified: ?int}>
     */
    private function collectDriveFilesForProject(Project $project): array
    {
        if (empty($project->google_refresh_token) && empty($project->google_client_id)) {
            return [];
        }

        try {
            $disk = (new ProjectStorage())->getDiskForProject($project);
        } catch (\Throwable $e) {
            return [];
        }

        $base = self::DRIVE_ULAZNE_PONUDE_PATH;
        $out = [];
        $this->walkDriveFolder($disk, $base, null, $out);

        return $out;
    }

    /**
     * @param  list<array{google_file_id: string, filename: string, parent_folder: ?string, modified: ?int}>  $out
     */
    private function walkDriveFolder($disk, string $path, ?string $parentFolderName, array &$out): void
    {
        $path = trim($path, '/');
        try {
            if (!$disk->directoryExists($path)) {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }

        foreach ($disk->listContents($path, false) as $item) {
            $type = method_exists($item, 'type') ? $item->type() : ($item['type'] ?? 'file');
            $itemPath = method_exists($item, 'path') ? $item->path() : (string) ($item['path'] ?? '');

            if ($type === 'dir') {
                $folderName = basename(str_replace('\\', '/', $itemPath));
                if (!in_array(mb_strtolower($folderName), ['podizvođači', 'podizvodjaci', 'podizvođač', 'podizvodjac'], true)) {
                    $this->walkDriveFolder($disk, $itemPath, $folderName, $out);
                } else {
                    $this->walkDriveFolder($disk, $itemPath, $parentFolderName, $out);
                }
                continue;
            }

            $filename = basename(str_replace('\\', '/', $itemPath));
            if (!$this->isAllowedDocument($filename)) {
                continue;
            }

            $meta = method_exists($item, 'extraMetadata') ? $item->extraMetadata() : [];
            $fileId = $meta['id'] ?? null;
            if (!$fileId) {
                continue;
            }

            $modified = null;
            if (method_exists($item, 'lastModified')) {
                $modified = $item->lastModified();
            } elseif (isset($item['lastModified'])) {
                $modified = $item['lastModified'];
            }

            $out[] = [
                'google_file_id' => (string) $fileId,
                'filename' => $filename,
                'parent_folder' => $parentFolderName,
                'modified' => is_int($modified) ? $modified : null,
            ];
        }
    }

    private function isAllowedDocument(string $filename): bool
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($ext === '') {
            return false;
        }

        return in_array($ext, self::$allowedExtensions, true);
    }

    /**
     * @param  array<string, mixed>  $pf
     */
    private function importFromPlanFile(Tender $tender, Project $project, array $pf): ?int
    {
        /** @var PlanUgovaranja|null $plan */
        $plan = $pf['plan'] ?? null;
        $partner = $plan?->poslovniPartner;
        $partnerId = $plan?->poslovni_partner_id;
        $partnerName = $partner?->naziv ?? $plan?->kooperant;

        if (!$partnerId && $partnerName) {
            $partner = $this->resolvePartnerByName($partnerName);
            $partnerId = $partner?->id;
        }

        if (!$partnerId) {
            return null;
        }

        return DB::transaction(function () use ($tender, $project, $pf, $plan, $partnerId, $partnerName) {
            $listaData = [
                'tender_id' => $tender->id,
                'project_id' => $project->id,
                'user_id' => Auth::id(),
                'poslovni_partner_id' => $partnerId,
                'naziv_ponudjaca' => $partnerName,
                'grupa_radova_id' => $plan?->grupa_radova_id,
                'grupa_radova' => $plan?->grupaRadova?->naziv,
                'vrednost_radova' => $pf['value'] ?? $plan?->vrednost_radova,
                'valuta_placanja' => $pf['currency'] ?? $plan?->valuta ?? 'EUR',
                'rad' => true,
                'materijal' => false,
                'radimaterijal' => false,
                'email_status' => ListaPonuda::EMAIL_STATUS_BEZ_MAILA,
            ];
            if ($plan?->id) {
                $listaData['plan_ugovaranja_id'] = $plan->id;
            }
            $lista = ListaPonuda::create($listaData);

            PonudaDokument::create([
                'user_id' => Auth::id(),
                'lista_ponuda_id' => $lista->id,
                'filename' => $pf['filename'] ?? 'ponuda',
                'google_file_id' => $pf['google_file_id'],
                'path' => $pf['google_file_id'],
                'poslovni_partner_id' => $partnerId,
                'poslovni_partner_name' => $partnerName,
                'tender_id' => $tender->id,
            ]);

            return $lista->id;
        });
    }

    /**
     * @param  array{google_file_id: string, filename: string, parent_folder: ?string, modified: ?int}  $driveFile
     */
    private function importFromDriveFile(Tender $tender, Project $project, array $driveFile): ?int
    {
        $partner = $this->resolvePartnerFromHints([
            $driveFile['parent_folder'] ?? null,
            $this->partnerHintFromFilename($driveFile['filename'] ?? ''),
        ]);

        if (!$partner) {
            return null;
        }

        return DB::transaction(function () use ($tender, $project, $driveFile, $partner) {
            $createdAt = !empty($driveFile['modified'])
                ? Carbon::createFromTimestamp((int) $driveFile['modified'])
                : now();

            $lista = ListaPonuda::create([
                'tender_id' => $tender->id,
                'project_id' => $project->id,
                'user_id' => Auth::id(),
                'poslovni_partner_id' => $partner->id,
                'naziv_ponudjaca' => $partner->naziv,
                'valuta_placanja' => 'EUR',
                'rad' => true,
                'materijal' => false,
                'radimaterijal' => false,
                'email_status' => ListaPonuda::EMAIL_STATUS_BEZ_MAILA,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            PonudaDokument::create([
                'user_id' => Auth::id(),
                'lista_ponuda_id' => $lista->id,
                'filename' => $driveFile['filename'],
                'google_file_id' => $driveFile['google_file_id'],
                'path' => $driveFile['google_file_id'],
                'poslovni_partner_id' => $partner->id,
                'poslovni_partner_name' => $partner->naziv,
                'tender_id' => $tender->id,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);

            return $lista->id;
        });
    }

    /**
     * @param  list<string|null>  $hints
     */
    private function resolvePartnerFromHints(array $hints): ?PoslovniPartner
    {
        foreach ($hints as $hint) {
            $partner = $this->resolvePartnerByName($hint);
            if ($partner) {
                return $partner;
            }
        }

        return null;
    }

    private function resolvePartnerByName(?string $name): ?PoslovniPartner
    {
        $name = trim((string) $name);
        if ($name === '' || mb_strlen($name) < 2) {
            return null;
        }

        $normalized = Str::lower($name);
        $partner = PoslovniPartner::query()
            ->visibleInLists()
            ->whereRaw('LOWER(naziv) = ?', [$normalized])
            ->first();

        if ($partner) {
            return $partner;
        }

        return PoslovniPartner::query()
            ->visibleInLists()
            ->where('naziv', 'like', '%' . $name . '%')
            ->orderByRaw('LENGTH(naziv) ASC')
            ->first();
    }

    private function partnerHintFromFilename(string $filename): ?string
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);
        $parts = preg_split('/[\s_\-–—]+/u', $base) ?: [];
        if (count($parts) >= 2) {
            return trim($parts[0] . ' ' . $parts[1]);
        }

        return $base !== '' ? $base : null;
    }
}
