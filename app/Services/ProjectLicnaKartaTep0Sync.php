<?php

namespace App\Services;

use App\Models\Project;
use App\Models\ProjectLicnaKarta;
use App\Models\Tender;
use App\Support\TenderTep0Access;

class ProjectLicnaKartaTep0Sync
{
    /**
     * @return array<string, string>
     */
    public static function tep0PayloadFromTender(Tender $tender): array
    {
        $payload = [];
        foreach (TenderTep0Access::TEP0_FIELDS as $field) {
            $value = $tender->{$field};
            if ($value !== null && trim((string) $value) !== '') {
                $payload[$field] = (string) $value;
            }
        }

        return $payload;
    }

    public static function syncTep0ToProject(Project $project, ?int $updatedBy = null): ProjectLicnaKarta
    {
        $project->loadMissing('tender');
        $tender = $project->tender;
        // Always ensure a row exists so the lična karta view never gets null.
        $licnaKarta = ProjectLicnaKarta::firstOrCreate(['project_id' => $project->id]);

        if (! $tender) {
            return $licnaKarta;
        }

        $payload = self::tep0PayloadFromTender($tender);
        if ($payload === []) {
            return $licnaKarta;
        }

        if ($updatedBy !== null) {
            $payload['updated_by'] = $updatedBy;
        }

        $licnaKarta->fill($payload);
        $licnaKarta->save();

        return $licnaKarta->refresh();
    }

    public static function syncTep0ToLinkedProject(Tender $tender, ?int $updatedBy = null): void
    {
        $project = Project::where('tender_id', $tender->id)->first();
        if ($project) {
            self::syncTep0ToProject($project, $updatedBy);
        }
    }
}
