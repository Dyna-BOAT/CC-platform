@include('layouts.navigation')

<x-app-layout>
    @if(($uiMenuTemplateCode ?? 'level_2') === 'template_1')
        <x-slot name="header">
            <div class="container py-2">
                <div class="row g-3">
                    @foreach(($uiMenuSections ?? []) as $section)
                        @php
                            $dashboardItems = collect($section['items'])
                                ->reject(fn ($item) => in_array($item['key'], ['dashboard', 'notifications'], true));
                        @endphp
                        @continue($dashboardItems->isEmpty())
                        <div class="col-lg-6">
                            <div class="card h-100 shadow-sm">
                                <div class="card-header fw-semibold">
                                    <i class="bi {{ $section['icon'] }} me-1"></i> {{ __($section['label']) }}
                                </div>
                                <div class="card-body d-grid gap-2">
                                    @foreach($dashboardItems as $item)
                                        @if(isset($item['modal']))
                                            <button type="button" class="btn btn-outline-primary text-start" data-bs-toggle="modal" data-bs-target="{{ $item['modal'] }}">
                                                <i class="bi {{ $item['icon'] }} me-2"></i>{{ __($item['label']) }}
                                            </button>
                                        @elseif(($item['method'] ?? 'get') === 'post')
                                            <form method="POST" action="{{ $item['url'] }}">
                                                @csrf
                                                @foreach($item['fields'] as $name => $value)
                                                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                                @endforeach
                                                <button class="btn btn-outline-dark text-start w-100">
                                                    <i class="bi {{ $item['icon'] }} me-2"></i>{{ ($item['literal'] ?? false) ? $item['label'] : __($item['label']) }}
                                                </button>
                                            </form>
                                        @else
                                            <a href="{{ $item['url'] }}" class="btn btn-outline-dark text-start">
                                                <i class="bi {{ $item['icon'] }} me-2"></i>{{ ($item['literal'] ?? false) ? $item['label'] : __($item['label']) }}
                                            </a>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </x-slot>
    @else
        <div class="container-fluid px-3 px-lg-4 py-4 ui-level2-dashboard">
            <div class="mb-4">
                <h2 class="mb-1">{{ __('auth.welcome') }}, {{ auth()->user()->name }}</h2>
                <p class="text-muted mb-0">{{ __('menu.dashboard_help') }}</p>
            </div>
            <div class="row g-3">
                @foreach(($uiMenuSections ?? []) as $section)
                    @php
                        $dashboardItems = collect($section['items'])
                            ->reject(fn ($item) => in_array($item['key'], ['dashboard', 'notifications'], true));
                    @endphp
                    @continue($dashboardItems->isEmpty())
                    <div class="col-md-6 col-xl-4">
                        <section class="card h-100 border-0 shadow-sm ui-level2-dashboard-card">
                            <div class="card-header border-0">
                                <i class="bi {{ $section['icon'] }} me-2"></i>{{ __($section['label']) }}
                            </div>
                            <div class="list-group list-group-flush">
                                @foreach($dashboardItems as $item)
                                    @if(isset($item['modal']))
                                        <button class="list-group-item list-group-item-action" data-bs-toggle="modal" data-bs-target="{{ $item['modal'] }}">
                                            <i class="bi {{ $item['icon'] }} me-2"></i>{{ __($item['label']) }}
                                        </button>
                                    @elseif(($item['method'] ?? 'get') === 'post')
                                        <form method="POST" action="{{ $item['url'] }}">
                                            @csrf
                                            @foreach($item['fields'] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                                            <button class="list-group-item list-group-item-action w-100">
                                                <i class="bi {{ $item['icon'] }} me-2"></i>{{ ($item['literal'] ?? false) ? $item['label'] : __($item['label']) }}
                                            </button>
                                        </form>
                                    @else
                                        <a href="{{ $item['url'] }}" class="list-group-item list-group-item-action">
                                            <i class="bi {{ $item['icon'] }} me-2"></i>{{ ($item['literal'] ?? false) ? $item['label'] : __($item['label']) }}
                                        </a>
                                    @endif
                                @endforeach
                            </div>
                        </section>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    @php
        $canImportMaterials = collect($uiMenuSections ?? [])
            ->pluck('items')
            ->flatten(1)
            ->contains(fn ($item) => ($item['key'] ?? '') === 'import_materials');
    @endphp
    @if($canImportMaterials)
        @include('nabavke.partials.placeni-materijali-import-modal', ['showProjectSelect' => true])
    @endif
</x-app-layout>

@if(false)
@php
    $roles_admins = ['superadmin','admin'];
    $roles_top = [
        'Direktor','direktor','Direktor razvoja',
        'Izvršni direktor','Izvrsni direktor','izvrsni',
        'Tehnički direktor','Tehnicki direktor','tehnicki',
        'Zamenik direktora','Operativni',
    ];
    $roles_tp = [
        'Rukovodilac službe tehnicke pripreme','Rukovodilac sluzbe tehnicke pripreme',
        'Rukovodilac službe tehničke pripreme','Rukovodilac sluzbe tehničke pripreme',
        'Referent tehnicke pripreme','Referent tehničke pripreme',
    ];
    $roles_nabavka = [
        'Rukovodilac službe nabavke','Rukovodilac sluzbe nabavke',
        'Menadžer službe nabavke','Menadžer sluzbe nabavke','Menadzer sluzbe nabavke',
        'Referent službe nabavke','Referent sluzbe nabavke',
        'Rukovodilac nabavke',
    ];
    $roles_pravna = ['Rukovodilac pravne službe','Rukovodilac pravne sluzbe','Pravnik'];
    $roles_proj_biro = ['Rukovodilac projektnog biroa','Rukovodilac sektora projektovanja'];
    $roles_mep = ['Rukovodilac sektora za MEP','Rukovodilac sektora MEP'];
    $roles_gradiliste = [
        'Rukovodilac radova na gradilištu AG','Rukovodilac radova na gradilistu AG',
        'Koordinator radova na gradilištu opremanje','Koordinator radova na gradilistu opremanje',
        'Rukovodilac sektora opremanja',
        'Koordinator radova za HVAC','Koordinator radova za ViK',
        'Menadžer gradilišne dokumentacije','Menadzer gradilisne dokumentacije',
    ];
    $roles_koord = ['Koordinator projekta','Project Manager','PM'];
    $roles_projektant = ['Projektant','Projektant saradnik'];
    $roles_pa = ['Plan i analiza','Plan i anlaiza'];
    $roles_iir = ['Istraživanje i razvoj','Istrazivanje i razvoj'];
@endphp

<x-app-layout>
    <x-slot name="header">
        @if(Auth::check())

            {{-- SUPERADMIN dugmad --}}
            @if(Auth::user()->hasRole('superadmin'))
                <a href="{{ route('admin.users.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.manage_users') }}
                </a><br />
            @elseif(Auth::user()->hasAnyRole(\App\Support\UserRoleAccess::DIRECTOR_ROLES))
                <a href="{{ route('admin.users.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.review_users_roles') }}
                </a><br />
            @endif

            @if(Auth::user()->hasRole('superadmin'))
                <a href="{{ route('admin.languages.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-translate"></i> {{ __('language.admin_title') }}
                </a><br />
                <a href="{{ route('admin.notifications.subscriptions') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.manage_notifications') }}
                </a><br />
                <a href="{{ route('admin.notifications.overview') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-bell"></i> Obaveštenja drugih
                </a><br />
                <a href="{{ route('uputstvo.cuvanje-slika-albuma') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-images"></i> Čuvanje slika albuma
                </a><br />
                <a href="{{ route('partners.import.form') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.import_partners') }}
                </a><br />
                <a href="{{ route('structure') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.system_notifications') }}
                </a><br />
                <a href="{{ route('panel.folders') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-shield-lock"></i> {{ __('dashboard.folder_permissions') }}
                </a><br />
                <a href="{{ route('ai.dashboard') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-robot"></i> AI
                </a><br />
            @endif

            @if(\App\Support\UserRoleAccess::canManageFolderPermissions(Auth::user()) && !Auth::user()->hasRole('superadmin'))
                <a href="{{ route('panel.folders') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-shield-lock"></i> {{ __('dashboard.folder_permissions') }}
                </a><br />
            @endif

            {{-- ADMIN/SUPERADMIN: Upravljanje obaveštenjima --}}
            @if(Auth::user()->hasRole(['admin']) && !Auth::user()->hasRole('superadmin'))
                <a href="{{ route('admin.languages.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-translate"></i> {{ __('language.admin_title') }}
                </a><br />
                <a href="{{ route('admin.notifications.subscriptions') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.manage_notifications') }}
                </a><br />
                <a href="{{ route('admin.notifications.overview') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-bell"></i> Obaveštenja drugih
                </a><br />
                <a href="{{ route('uputstvo.cuvanje-slika-albuma') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-images"></i> Čuvanje slika albuma
                </a><br />
                <a href="{{ route('partners.import.form') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.import_partners') }}
                </a><br />
                <a href="{{ route('ai.dashboard') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-robot"></i> AI
                </a><br />
            @endif

            {{-- Snimanje sastanka --}}
            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_top, $roles_tp, $roles_nabavka,
                $roles_pravna, $roles_proj_biro, $roles_mep, $roles_koord,
                $roles_projektant, $roles_pa, $roles_iir, $roles_gradiliste
            )))
                <form method="POST" action="{{ route('meeting.zapisnik.create') }}" class="d-inline">
                    @csrf
                    <input type="hidden" name="meeting_type" value="koordinacioni">
                    <input type="hidden" name="record_mode" value="mic">
                    <button type="submit" class="btn btn-outline-dark mb-2 col-md-6">
                        <i class="bi bi-mic"></i> {{ __('dashboard.record_meeting') }}
                    </button>
                </form><br />
                <form method="POST" action="{{ route('meeting.zapisnik.create') }}" class="d-inline">
                    @csrf
                    <input type="hidden" name="meeting_type" value="koordinacioni">
                    <input type="hidden" name="record_mode" value="tab">
                    <button type="submit" class="btn btn-outline-dark mb-2 col-md-6">
                        <i class="bi bi-camera-video"></i> {{ __('dashboard.record_online_meeting') }}
                    </button>
                </form><br />
            @endif

            {{-- Lista tendera --}}
            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_top, $roles_tp, $roles_nabavka,
                $roles_pravna, $roles_proj_biro, $roles_mep, $roles_koord,
                $roles_projektant, $roles_pa, $roles_iir, $roles_gradiliste
            )))
                <a href="{{ route('saglasnosti.ponude.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-file-earmark-check"></i> {{ __('dashboard.offer_approvals') }}
                </a><br />
                <a href="{{ route('tenders.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.tender_list') }}
                </a><br />
            @endif

            {{-- Lista projekata --}}
            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_top, $roles_tp, $roles_nabavka,
                $roles_pravna, $roles_proj_biro, $roles_mep, $roles_koord,
                $roles_projektant, $roles_pa, $roles_iir, $roles_gradiliste
            )))
                <a href="{{ route('projects.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.project_list') }}
                </a><br />
                <a href="{{ route('meeting.zapisnik.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-mic"></i> {{ __('dashboard.meeting_minutes') }}
                </a><br />
            @endif

            @if(\App\Support\UpitPonudaAccess::canSendGlobal(Auth::user()))
                <a href="{{ route('upit-ponuda.global') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-envelope-plus"></i> {{ __('dashboard.send_rfq') }}
                </a><br />
            @endif

            @if(\App\Support\UserRoleAccess::canOpenAnalizaPonuda(Auth::user())
                || Auth::user()->hasAnyRole(array_merge($roles_nabavka, $roles_pa)))
                <a href="{{ route('offer-comparison.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-table"></i> {{ __('dashboard.offer_comparison') }}
                </a><br />
            @endif

            {{-- Kategorije radova --}}
            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_top, $roles_tp, $roles_nabavka,
                $roles_proj_biro, $roles_mep, $roles_koord,
                $roles_pa, $roles_iir, $roles_gradiliste
            )))
                <a href="{{ route('kategorije.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-folder-gear"></i> {{ __('dashboard.work_categories') }}
                </a><br />
            @endif

            {{-- Dinamika izvođenja --}}
            {{--
            @php
                $canAccessDinamika = false;

                // Direktori i admini uvek mogu
                if(Auth::user()->hasRole([
                    'superadmin','admin',
                    'Direktor',
                    'Izvršni direktor',
                    'Zamenik direktora',
                    'Rukovodilac sektora za MEP',
                    'Koordinator projekta'
                ])) {
                    $canAccessDinamika = true;
                }
                // Koordinator projekta i Plan i analiza mogu samo ako imaju zapis u komunikaciji
                elseif(Auth::user()->hasRole(['Koordinator projekta','Plan i analiza'])) {
                    $canAccessDinamika = \App\Models\CommunicationPlan::where('user_id', Auth::id())->exists();
                }
            @endphp

            @if($canAccessDinamika)
                <a href="{{ route('dinamika.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-calendar-check"></i> Dinamika izvođenja
                </a><br />
            @endif
            --}}

            {{-- Nabavke --}}
            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_top, $roles_tp, $roles_nabavka,
                $roles_proj_biro, $roles_koord, $roles_iir, $roles_gradiliste
            )))
                <a href="{{ route('nabavke.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.procurement') }}
                </a><br />
                <a href="{{ route('nabavke.placeni-materijali') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-table"></i> {{ __('dashboard.paid_materials') }}
                </a><br />
                <a href="{{ route('nabavke.placeni-materijali') }}#placeni-materijali-filter-form" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-search"></i> {{ __('dashboard.material_analytics') }}
                </a><br />
                <button type="button"
                        class="btn btn-outline-primary mb-2 col-md-6"
                        data-bs-toggle="modal"
                        data-bs-target="#placeniMaterijaliImportModal">
                    <i class="bi bi-upload"></i> {{ __('dashboard.import_materials') }}
                </button><br />
            @endif

            {{-- Poslovni partneri --}}
            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_top, $roles_tp, $roles_nabavka,
                $roles_pravna, $roles_proj_biro, $roles_mep, $roles_iir,
                $roles_gradiliste
            )))
                <a href="{{ route('partners.create') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.add_partner') }}
                </a><br />
                <a href="{{ route('partners.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.search_partner') }}
                </a><br />
            @endif

            {{-- Meta opcije partnera --}}
            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_nabavka, $roles_mep, $roles_proj_biro,
                $roles_koord, $roles_iir
            )))
                <a href="{{ route('admin.partners.meta.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.partner_meta') }}
                </a><br />
            @endif

            {{-- Sabloni potpisa za mejlove (Dizajner / admin / Direktor) --}}
            @if(Auth::user()->hasAnyRole([
                'superadmin','admin',
                'Direktor','direktor',
                'Dizajner'
            ]))
                <a href="{{ route('admin.email-signatures.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-envelope-paper"></i> {{ __('dashboard.email_signature_templates') }}
                </a><br />
            @endif

            {{-- Finansije i konta --}}
            @if(Auth::user()->hasAnyRole([
                'superadmin','admin',
                'Direktor','Izvršni direktor','Zamenik direktora',
                'Operativni', 'Direktor razvoja'

            ]))
                <a href="{{ route('finances.finansije') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.financial_overview') }}
                </a><br />
                <a href="{{ route('finances.bilans-uspeha') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.income_statement') }}
                </a><br />
                <a href="{{ route('finances.kontoStavke') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.finances_by_account') }}
                </a><br />
                <a href="{{ route('kontos.import') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    {{ __('dashboard.import_accounts') }}
                </a><br />
            @endif

        @endif {{-- Zatvaramo Auth::check() --}}
    </x-slot>

    @if(Auth::check() && Auth::user()->hasAnyRole(array_merge(
        $roles_admins, $roles_top, $roles_tp, $roles_nabavka,
        $roles_proj_biro, $roles_koord, $roles_iir, $roles_gradiliste
    )))
        @include('nabavke.partials.placeni-materijali-import-modal', ['showProjectSelect' => true])
    @endif
</x-app-layout>
@endif
