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

        $existing = $this->existing($email, $project, $tender, $kontakt);
        if ($existing) {
            if ($project && (string) $existing->project_id !== (string) $project->id) {
                $existing->project_id = $project->id;
            }
            if ($tender && (int) $existing->tender_id !== (int) $tender->id) {
                $existing->tender_id = $tender->id;
            }
            $this->copyKontakt($existing, $partner, $kontakt);
            $existing->email = trim((string) $kontakt->email);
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
        if (Schema::hasColumn('communication_plans', 'poslovni_partner_id')) {
            $payload['poslovni_partner_id'] = $partner->id;
            $payload['kontakt_osoba_id'] = $kontakt->id;
        }

        return CommunicationPlan::query()->create($payload);
    }

    /**
     * Izmena kontakta na kartici partnera osvežava već vezane redove matrice.
     */
    public function refreshFromKontakt(KontaktOsoba $kontakt): void
    {
        if (! Schema::hasColumn('communication_plans', 'kontakt_osoba_id')) {
            return;
        }

        $kontakt->loadMissing('partner');
        $partner = $kontakt->partner;
        if (! $partner) {
            return;
        }

        $email = trim((string) $kontakt->email);
        $validEmail = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL);

        CommunicationPlan::query()
            ->where('kontakt_osoba_id', $kontakt->id)
            ->each(function (CommunicationPlan $row) use ($kontakt, $partner, $email, $validEmail) {
                $this->copyKontakt($row, $partner, $kontakt);
                if ($validEmail) {
                    $row->email = $email;
                }
                $row->inactive = (bool) $kontakt->inactive || ! $validEmail;
                $row->save();
            });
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

    private function existing(string $email, ?Project $project, ?Tender $tender, KontaktOsoba $kontakt): ?CommunicationPlan
    {
        if (Schema::hasColumn('communication_plans', 'kontakt_osoba_id')) {
            $linked = $this->onMatrix(
                CommunicationPlan::query()->where('kontakt_osoba_id', $kontakt->id),
                $project,
                $tender
            );
            if ($linked) {
                return $linked;
            }
        }

        $byEmail = $this->onMatrix(
            CommunicationPlan::query()->whereRaw('LOWER(email) = ?', [$email]),
            $project,
            $tender
        );
        if ($byEmail && $byEmail->kontakt_osoba_id && (int) $byEmail->kontakt_osoba_id !== (int) $kontakt->id) {
            return null;
        }

        return $byEmail;
    }

    private function onMatrix($query, ?Project $project, ?Tender $tender): ?CommunicationPlan
    {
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

    private function copyKontakt(CommunicationPlan $row, PoslovniPartner $partner, KontaktOsoba $kontakt): void
    {
        $row->company_name = (string) $partner->naziv;
        $row->name = $kontakt->punoIme();
        $row->phone = trim((string) $kontakt->telefon) !== '' ? (string) $kontakt->telefon : null;
        $row->position = trim((string) $kontakt->pozicija) !== '' ? (string) $kontakt->pozicija : null;
        if (Schema::hasColumn('communication_plans', 'poslovni_partner_id')) {
            $row->poslovni_partner_id = $partner->id;
            $row->kontakt_osoba_id = $kontakt->id;
        }
    }
}
