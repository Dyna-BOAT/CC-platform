<?php

namespace App\Support;

use App\Models\PonudaDokument;
use App\Models\Project;

class IncomingPonudaDokumentNotify
{
    /**
     * Obaveštenje o pristiglom dokumentu ponude ide za projekat (uključujući završen), ne za sam tender.
     */
    public static function shouldNotify(PonudaDokument $document): bool
    {
        return self::resolveProject($document) !== null;
    }

    public static function isProjectInProgress(?string $status): bool
    {
        $s = self::normalizeStatus($status);

        return in_array($s, ['aktivan', 'u toku', 'u_toku', 'active', 'zavrsen', 'zavrseno'], true);
    }

    public static function resolveProject(PonudaDokument $document): ?Project
    {
        try {
            $document->loadMissing(['ponuda.project', 'tender.project']);
        } catch (\Throwable) {
            // Unit test / relacije već setovane.
        }

        if ($document->ponuda?->project) {
            return $document->ponuda->project;
        }

        if ($document->tender?->project) {
            return $document->tender->project;
        }

        $projectId = (int) ($document->ponuda?->project_id ?: 0);
        if ($projectId > 0) {
            return Project::query()->find($projectId);
        }

        $tenderId = (int) ($document->tender_id ?: $document->ponuda?->tender_id ?: 0);
        if ($tenderId > 0) {
            return Project::query()->where('tender_id', $tenderId)->first();
        }

        return null;
    }

    private static function normalizeStatus(?string $status): string
    {
        $s = mb_strtolower(trim((string) $status), 'UTF-8');
        if ($s === '') {
            return '';
        }

        return strtr($s, [
            'š' => 's', 'Š' => 's',
            'ć' => 'c', 'Ć' => 'c',
            'č' => 'c', 'Č' => 'c',
            'ž' => 'z', 'Ž' => 'z',
            'đ' => 'dj', 'Đ' => 'dj',
        ]);
    }
}
