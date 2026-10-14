<?php

namespace App\Services;

use App\Models\Project;
use App\Models\User;
use App\Support\CommunicationMatrixAccess;
use App\Support\DirectorVoiceAssistantAccess;
use App\Support\PaidMaterialsAccess;
use App\Support\PodizvodjacKontaktDirectoryAccess;
use App\Support\ProjectAccess;
use App\Support\UpitPonudaAccess;
use App\Support\UserRoleAccess;

class RoleAwareMenuService
{
    /**
     * @return list<array{key:string,label:string,icon:string,items:list<array<string,mixed>>}>
     */
    public function sections(User $user, ?Project $project = null): array
    {
        $sections = [
            $this->section('home', 'menu.group.home', 'bi-house', [
                $this->link('dashboard', 'ui.dashboard', 'bi-speedometer2', route('dashboard'), 'dashboard'),
                $this->link('notifications', 'ui.notifications', 'bi-bell', route('notifications.index'), 'notifications.*'),
            ]),
            $this->section('projects', 'menu.group.projects', 'bi-buildings', $this->projectAndTenderItems($user)),
            $this->section('offers', 'menu.group.offers', 'bi-file-earmark-text', $this->offerItems($user)),
            $this->section('work_categories', 'menu.group.work_categories', 'bi-diagram-3', $this->workCategoryItems($user), true),
            $this->section('procurement', 'menu.group.procurement', 'bi-cart3', $this->procurementItems($user)),
            $this->section('meetings', 'menu.group.meetings', 'bi-mic', $this->meetingItems($user)),
            $this->section('partners', 'menu.group.partners', 'bi-people', $this->partnerItems($user)),
            $this->section('finance', 'menu.group.finance', 'bi-graph-up', $this->financeItems($user)),
            $this->section('administration', 'menu.group.administration', 'bi-gear', $this->adminItems($user)),
        ];

        if ($project) {
            array_splice($sections, 1, 0, [
                $this->section('project_context', 'menu.group.current_project', 'bi-briefcase', $this->projectItems($user, $project)),
            ]);
        }

        return array_values(array_filter($sections, fn (array $section) => $section['items'] !== []));
    }

    private function projectAndTenderItems(User $user): array
    {
        if (! $this->isBroad($user)) {
            return [];
        }

        $items = [
            $this->link('projects', 'dashboard.project_list', 'bi-buildings', route('projects.index'), 'projects.*'),
            $this->link('tenders', 'dashboard.tender_list', 'bi-folder2-open', route('tenders.index'), 'tenders.*'),
        ];
        if ($user->hasAnyRole(['admin', 'superadmin']) || $user->hasAnyRole(UserRoleAccess::DIRECTOR_ROLES)) {
            array_unshift($items, $this->link('director_deadlines', 'Rokovi projekata', 'bi-calendar-event', route('director.deadlines'), 'director.deadlines', true));
        }

        return $items;
    }

    private function offerItems(User $user): array
    {
        $items = [];
        if (DirectorVoiceAssistantAccess::canOpen($user)) {
            $items[] = $this->link('director_assistant', 'dashboard.director_assistant', 'bi-mic-fill', route('asistent-direktora'), 'asistent-direktora*');
        }
        if ($this->isBroad($user)) {
            $items[] = $this->link('offer_approvals', 'dashboard.offer_approvals', 'bi-file-earmark-check', route('saglasnosti.ponude.index'), 'saglasnosti.ponude.*');
        }
        if ($this->isBroad($user) || UpitPonudaAccess::canSendGlobal($user)) {
            $items[] = $this->link(
                'rfq_list',
                'dashboard.rfq_list',
                'bi-list-check',
                route('lista-upita-ponuda.global'),
                'lista-upita-ponuda*'
            );
        }
        if (UpitPonudaAccess::canSendGlobal($user)) {
            $items[] = $this->link('send_rfq', 'dashboard.send_rfq', 'bi-envelope-plus', route('upit-ponuda.global'), 'upit-ponuda.*');
        }
        if (UserRoleAccess::canOpenAnalizaPonuda($user) || $this->hasAny($user, array_merge($this->procurementRoles(), $this->planAnalysisRoles()))) {
            $items[] = $this->link('offer_comparison', 'dashboard.offer_comparison', 'bi-table', route('offer-comparison.index'), 'offer-comparison.*');
        }

        return $items;
    }

    private function procurementItems(User $user): array
    {
        $items = [];
        if ($this->canSeeProcurement($user)) {
            $items[] = $this->link('procurement', 'dashboard.procurement', 'bi-cart3', route('nabavke.index'), 'nabavke.index');
        }
        if (PaidMaterialsAccess::canAccess($user)) {
            $items[] = $this->link('paid_materials', 'dashboard.paid_materials', 'bi-receipt', route('nabavke.placeni-materijali'), 'nabavke.placeni-materijali');
            $items[] = $this->link('material_analytics', 'dashboard.material_analytics', 'bi-search', route('nabavke.placeni-materijali').'#placeni-materijali-filter-form');
            $items[] = [
                'key' => 'import_materials',
                'label' => 'dashboard.import_materials',
                'icon' => 'bi-upload',
                'modal' => '#placeniMaterijaliImportModal',
            ];
        }

        return $items;
    }

    private function workCategoryItems(User $user): array
    {
        if (! $this->canSeeProcurement($user)) {
            return [];
        }

        return [
            $this->link('work_categories', 'dashboard.work_categories', 'bi-diagram-3', route('kategorije.index'), 'kategorije.*'),
        ];
    }

    private function meetingItems(User $user): array
    {
        if (! $this->isBroad($user)) {
            return [];
        }

        return [
            $this->post('record_meeting', 'dashboard.record_meeting', 'bi-mic', route('meeting.zapisnik.create'), [
                'meeting_type' => 'koordinacioni',
                'record_mode' => 'mic',
            ]),
            $this->post('record_online_meeting', 'dashboard.record_online_meeting', 'bi-camera-video', route('meeting.zapisnik.create'), [
                'meeting_type' => 'koordinacioni',
                'record_mode' => 'tab',
            ]),
            $this->link('meeting_minutes', 'dashboard.meeting_minutes', 'bi-journal-text', route('meeting.zapisnik.index'), 'meeting.zapisnik.*'),
        ];
    }

    private function partnerItems(User $user): array
    {
        $items = [];
        if ($this->canSeePartners($user)) {
            $items[] = $this->link('search_partner', 'dashboard.search_partner', 'bi-search', route('partners.index'), 'partners.index');
            $items[] = $this->link('add_partner', 'dashboard.add_partner', 'bi-person-plus', route('partners.create'), 'partners.create');
        }
        if ($this->hasAny($user, array_merge($this->adminRoles(), $this->procurementRoles(), $this->mepRoles(), $this->projectBureauRoles(), $this->coordinatorRoles(), $this->researchRoles()))) {
            $items[] = $this->link('partner_meta', 'dashboard.partner_meta', 'bi-sliders', route('admin.partners.meta.index'), 'admin.partners.meta.*');
        }

        return $items;
    }

    private function financeItems(User $user): array
    {
        if (! $this->hasAny($user, config('finance_sensitive_roles.roles', []))) {
            return [];
        }

        return [
            $this->link('financial_overview', 'dashboard.financial_overview', 'bi-graph-up', route('finances.finansije'), 'finances.finansije'),
            $this->link('income_statement', 'dashboard.income_statement', 'bi-bar-chart', route('finances.bilans-uspeha'), 'finances.bilans-uspeha'),
            $this->link('finances_by_account', 'dashboard.finances_by_account', 'bi-calculator', route('finances.kontoStavke'), 'finances.kontoStavke'),
            $this->link('import_accounts', 'dashboard.import_accounts', 'bi-upload', route('kontos.importForm'), 'kontos.importForm'),
        ];
    }

    private function adminItems(User $user): array
    {
        $items = [];
        if ($user->hasRole('superadmin')) {
            $items[] = $this->link('manage_users', 'dashboard.manage_users', 'bi-people-fill', route('admin.users.index'), 'admin.users.*');
            $items[] = $this->link('system_notifications', 'dashboard.system_notifications', 'bi-diagram-3', route('structure'), 'structure');
        } elseif (UserRoleAccess::canView($user)) {
            $items[] = $this->link('review_users', 'dashboard.review_users_roles', 'bi-people', route('admin.users.index'), 'admin.users.*');
        }
        if ($user->hasAnyRole($this->adminRoles())) {
            $items[] = $this->link('languages', 'language.admin_title', 'bi-translate', route('admin.languages.index'), 'admin.languages.*');
            $items[] = $this->link('notifications_admin', 'dashboard.manage_notifications', 'bi-bell-fill', route('admin.notifications.subscriptions'), 'admin.notifications.subscriptions*');
            $items[] = $this->link('notifications_others', 'Obaveštenja drugih', 'bi-bell', route('admin.notifications.overview'), 'admin.notifications.overview', true);
            $items[] = $this->link('photo_storage', 'Čuvanje slika albuma', 'bi-images', route('uputstvo.cuvanje-slika-albuma'), 'uputstvo.cuvanje-slika-albuma', true);
            $items[] = $this->link('import_partners', 'dashboard.import_partners', 'bi-person-down', route('partners.import.form'), 'partners.import.*');
            $items[] = $this->link('ai', 'AI', 'bi-robot', route('ai.dashboard'), 'ai.*', true);
        }
        if (UserRoleAccess::canManageFolderPermissions($user)) {
            $items[] = $this->link('folder_permissions', 'dashboard.folder_permissions', 'bi-shield-lock', route('panel.folders'), 'panel.folders');
        }
        if ($user->hasAnyRole(['superadmin', 'admin', 'Direktor', 'direktor', 'Dizajner', 'dizajner', 'Dizajner kontakt strane'])) {
            $items[] = $this->link('email_signatures', 'dashboard.email_signature_templates', 'bi-envelope-paper', route('admin.email-signatures.index'), 'admin.email-signatures.*');
        }
        if ($user->hasAnyRole($this->adminRoles())) {
            $items[] = $this->link('ui_templates', 'menu.templates', 'bi-layout-sidebar', route('admin.menu-templates.index'), 'admin.menu-templates.*');
        }

        return $items;
    }

    private function projectItems(User $user, Project $project): array
    {
        $items = [];
        if (\App\Support\ProjectFotodokumentacijaAccess::canView($user, $project)) {
            $items[] = $this->link(
                'photo_docs',
                'Fotodokumentacija',
                'bi-images',
                route('projects.fotodokumentacija', $project),
                'projects.fotodokumentacija',
                true
            );
        }
        if (\App\Support\ProjectFotodokumentacijaAccess::canAdd($user, $project)) {
            $items[] = $this->link(
                'my_albums_project',
                'Album rukovodioca AG',
                'bi-images',
                route('user-photos.index', ['project_id' => $project->id]),
                'user-photos.*',
                true
            );
        }
        if ($user->hasAnyRole(array_merge(['admin', 'superadmin'], \App\Support\PodizvodjacKontaktDirectoryAccess::AG_SITE_LEAD_ROLES))) {
            $items[] = $this->link(
                'site_photos',
                'Foto za izveštaj',
                'bi-images',
                route('projects.foto-izvestaj', $project),
                'projects.foto-izvestaj',
                true
            );
        }
        if ($user->hasAnyRole(['admin', 'superadmin'])) {
            $items[] = $this->link(
                'construction_diary',
                'Građevinska knjiga',
                'bi-journal-text',
                route('projects.gradevinska-knjiga', $project),
                'projects.gradevinska-knjiga',
                true
            );
        }
        $canSeePodugovaranje = UserRoleAccess::canPreparePredmer($user)
            || $user->hasAnyRole(UserRoleAccess::DIRECTOR_ROLES);
        if ($this->canSeeProjectPlanning($user)) {
            $items[] = $this->link('contracting_plan', 'nav.contracting_plan', 'bi-calendar2-week', route('plan-ugovaranja-projekta', $project), 'plan-ugovaranja-projekta');
            $items[] = $this->link('execution_schedule', 'nav.execution_schedule', 'bi-calendar-check', route('dinamika.manage', $project), 'dinamika.*');
            if ($canSeePodugovaranje) {
                $items[] = $this->link(
                    'subcontracting_snapshot',
                    'Presek podugovaranja',
                    'bi-bar-chart',
                    route('projects.presek-podugovaranja', $project),
                    'projects.presek-podugovaranja',
                    true
                );
            }
            $items[] = $this->link('offer_reports', 'nav.offer_reports', 'bi-file-bar-graph', route('projects.ponude-izvestaj', $project), 'projects.ponude-izvestaj');
            if ($project->tender_id) {
                $items[] = $this->link(
                    'rfq_offer_list',
                    'nav.rfq_offer_list',
                    'bi-list-check',
                    route('lista-upita-ponuda', $project->tender_id),
                    'lista-upita-ponuda'
                );
            }
            $items[] = $this->link(
                'offer_approvals_project',
                'dashboard.offer_approvals',
                'bi-file-earmark-check',
                route('saglasnosti.ponude.index', ['project_id' => $project->id]),
                'saglasnosti.ponude.*'
            );
        } elseif ($canSeePodugovaranje) {
            $items[] = $this->link(
                'subcontracting_snapshot',
                'Presek podugovaranja',
                'bi-bar-chart',
                route('projects.presek-podugovaranja', $project),
                'projects.presek-podugovaranja',
                true
            );
        }
        if (CommunicationMatrixAccess::canManage($user) || CommunicationMatrixAccess::canAccessProjectMatrix($user, $project)) {
            $items[] = $this->link('communication_matrix', 'nav.communication_matrix', 'bi-people', route('projects.communication-plan', $project), 'projects.communication-plan');
        }
        if (PodizvodjacKontaktDirectoryAccess::canView($user, $project)) {
            $items[] = $this->link(
                'subcontractor_contacts',
                'nav.subcontractor_contacts',
                'bi-person-lines-fill',
                route('projects.podizvodjac-kontakti', $project),
                'projects.podizvodjac-kontakti'
            );
        }
        if ($this->canSeeProjectProcurementPlan($user)) {
            $items[] = $this->link('procurement_plan', 'nav.procurement_plan', 'bi-cart-check', route('plan-nabavka.project.show', $project), 'plan-nabavka.project.*');
        }
        if (ProjectAccess::canAccess($user, $project)) {
            $items[] = $this->link('documents', 'ui.documents', 'bi-folder2-open', route('projects.folder', ['project' => $project, 'path' => '']), 'projects.folder');
        }

        return $items;
    }

    private function section(string $key, string $label, string $icon, array $items, bool $flat = false): array
    {
        return compact('key', 'label', 'icon', 'items', 'flat');
    }

    private function link(string $key, string $label, string $icon, string $url, ?string $active = null, bool $literal = false): array
    {
        return compact('key', 'label', 'icon', 'url', 'active', 'literal');
    }

    private function post(string $key, string $label, string $icon, string $url, array $fields): array
    {
        return compact('key', 'label', 'icon', 'url', 'fields') + ['method' => 'post'];
    }

    private function hasAny(User $user, array $roles): bool
    {
        return $roles !== [] && $user->hasAnyRole($roles);
    }

    private function isBroad(User $user): bool
    {
        return $this->hasAny($user, array_merge(
            $this->adminRoles(), UserRoleAccess::DIRECTOR_ROLES, $this->technicalPreparationRoles(),
            $this->procurementRoles(), $this->legalRoles(), $this->projectBureauRoles(),
            $this->mepRoles(), $this->siteRoles(), $this->coordinatorRoles(),
            $this->designerRoles(), $this->planAnalysisRoles(), $this->researchRoles()
        ));
    }

    private function canSeeProcurement(User $user): bool
    {
        return $this->hasAny($user, array_merge(
            $this->adminRoles(), UserRoleAccess::DIRECTOR_ROLES, $this->technicalPreparationRoles(),
            $this->procurementRoles(), $this->projectBureauRoles(), $this->coordinatorRoles(),
            $this->researchRoles(), $this->siteRoles()
        ));
    }

    private function canSeePartners(User $user): bool
    {
        return $this->hasAny($user, array_merge(
            $this->adminRoles(), UserRoleAccess::DIRECTOR_ROLES, $this->technicalPreparationRoles(),
            $this->procurementRoles(), $this->legalRoles(), $this->projectBureauRoles(),
            $this->mepRoles(), $this->researchRoles(), $this->siteRoles()
        ));
    }

    private function canSeeProjectPlanning(User $user): bool
    {
        return $this->isBroad($user);
    }

    private function canSeeProjectProcurementPlan(User $user): bool
    {
        return $this->canSeeProcurement($user);
    }

    private function adminRoles(): array { return ['admin', 'superadmin']; }
    private function coordinatorRoles(): array { return ['Koordinator projekta', 'Project Manager', 'PM']; }
    private function designerRoles(): array { return ['Projektant', 'Projektant saradnik']; }
    private function planAnalysisRoles(): array { return ['Plan i analiza', 'Plan i anlaiza']; }
    private function researchRoles(): array { return ['Istraživanje i razvoj', 'Istrazivanje i razvoj']; }
    private function legalRoles(): array { return ['Rukovodilac pravne službe', 'Rukovodilac pravne sluzbe', 'Pravnik']; }
    private function projectBureauRoles(): array { return ['Rukovodilac projektnog biroa', 'Rukovodilac sektora projektovanja']; }
    private function mepRoles(): array { return ['Rukovodilac sektora za MEP', 'Rukovodilac sektora MEP']; }
    private function technicalPreparationRoles(): array { return ['Rukovodilac službe tehnicke pripreme', 'Rukovodilac sluzbe tehnicke pripreme', 'Rukovodilac službe tehničke pripreme', 'Rukovodilac sluzbe tehničke pripreme', 'Referent tehnicke pripreme', 'Referent tehničke pripreme']; }
    private function procurementRoles(): array { return ['Rukovodilac službe nabavke', 'Rukovodilac sluzbe nabavke', 'Menadžer službe nabavke', 'Menadzer sluzbe nabavke', 'Menadžer sluzbe nabavke', 'Referent službe nabavke', 'Referent sluzbe nabavke', 'Rukovodilac nabavke']; }
    private function siteRoles(): array { return ['Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG', 'Rukovodilac gradilišta za AG radove', 'Rukovodilac gradilista za AG radove', 'Koordinator radova na gradilištu opremanje', 'Koordinator radova na gradilistu opremanje', 'Rukovodilac sektora opremanja', 'Koordinator radova za HVAC', 'Koordinator radova za ViK', 'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije']; }
}
