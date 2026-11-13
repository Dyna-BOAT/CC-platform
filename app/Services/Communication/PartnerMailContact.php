<?php

namespace App\Services\Communication;

use App\Models\CommunicationPlan;
use App\Models\KontaktOsoba;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\Tender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PartnerMailContact
{
    /**
     * Stavi kontakt osobu partnera na matricu (projekat i/ili tender) da može da bude primalac maila.
     */
    public function add(PoslovniPartner $partner, KontaktOsoba $kontakt, ?Project $project, ?Tender $tender): ?CommunicationPlan
    {
        if ((int) $kontakt->partner_id !== (int) $partner->id) {
            return null;
        }
        if ($kontakt->inactive) {
            return null;
        }

        $email = mb_strtolower(trim((string) $kontakt->email));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $existing = $this->existing($email, $project, $tender);
        if ($existing) {
            if ($project && (string) $existing->project_id !== (string) $project->id) {
                $existing->project_id = $project->id;
            }
            if ($tender && (int) $existing->tender_id !== (int) $tender->id) {
                $existing->tender_id = $tender->id;
            }
            $existing->inactive = false;
            $existing->save();

            return $existing;
        }

        $payload = [
            'company_name' => (string) $partner->naziv,
            'contributor_role' => 'Poslovni partner',
            'position' => trim((string) $kontakt->pozicija) !== '' ? (string) $kontakt->pozicija : null,
            'name' => $kontakt->punoIme(),
            'phone' => trim((string) $kontakt->telefon) !== '' ? (string) $kontakt->telefon : null,
            'email' => trim((string) $kontakt->email),
            'inactive' => false,
        ];
        if ($project) {
            $payload['project_id'] = $project->id;
        }
        if ($tender) {
            $payload['tender_id'] = $tender->id;
        }

        return CommunicationPlan::query()->create($payload);
    }

    /**
     * Kontakti dodati na tender pre projekta prelaze na matricu projekta, da mail ima iste primaoce.
     */
    public function attachTenderContactsToProject(Tender $tender, Project $project): void
    {
        CommunicationPlan::query()
            ->where('tender_id', $tender->id)
            ->whereNull('user_id')
            ->where(function ($query) {
                $query->whereNull('project_id')
                    ->orWhere('project_id', '')
                    ->orWhere('project_id', '0');
            })
            ->update(['project_id' => $project->id]);

        $this->attachTenderMailsToProject($tender, $project);
    }

    /**
     * Poruke poslate sa tendera pre projekta ulaze u evidenciju tog projekta.
     */
    public function attachTenderMailsToProject(Tender $tender, Project $project): void
    {
        foreach ([
            'project_comm_mail_rfi',
            'project_comm_mail_rfc',
            'project_comm_mail_ms',
            'project_comm_mail_mts',
            'project_comm_mail_trm',
            'project_comm_mail_obavestenja',
            'project_comm_mail_dopisi',
            'project_comm_mail_td',
            'project_comm_mail_dopunske_ponude',
        ] as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'tender_id')) {
                continue;
            }

            DB::table($table)
                ->where('tender_id', $tender->id)
                ->whereNull('project_id')
                ->update(['project_id' => $project->id]);
        }
    }

    private function existing(string $email, ?Project $project, ?Tender $tender): ?CommunicationPlan
    {
        $query = CommunicationPlan::query()->whereRaw('LOWER(email) = ?', [$email]);
        if ($project) {
            $onProject = (clone $query)->where('project_id', $project->id)->first();
            if ($onProject) {
                return $onProject;
            }
        }
        if ($tender) {
            return (clone $query)->where('tender_id', $tender->id)->first();
        }

        return null;
    }
}
