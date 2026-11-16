@if(false)
    @include('layouts.navigation-template1')
@endif

@if(false)
<nav x-data="{ open: false }" class="border-b border-gray-100 px-4" style="background-color:whitesmoke">

    <!-- Responsive Navigation Menu -->
    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden" style="padding-left:50px;">
        <div class="space-y-1 flex">
            <a class="navbar-brand" href="{{ url('/') }}">
                <img src="{{ asset('images/SC_logo_crna_slova.png') }}" alt="Logo" style="height: 95px;">
            </a>
            @if(Auth::user())
            <x-responsive-nav-link
                :href="route('dashboard')"
                :active="request()->routeIs('dashboard')"
                class="btn btn-sm btn-light btn-block">
                {{ __('ui.dashboard') }}
            </x-responsive-nav-link>

            <x-responsive-nav-link
                :href="route('profile.edit')"
                :active="request()->routeIs('profile.edit')"
                class="btn btn-sm btn-light btn-block">
                {{ __('ui.account') }}
            </x-responsive-nav-link>

            <!-- <div class="font-medium text-base text-gray-800 btn">{{ Auth::user()->name }}</div> -->
            <div class="font-medium text-sm text-gray-500 btn">{{ Auth::user()->email }}</div>
            <button id="themeToggle" onclick="toggleTheme()" class="btn btn-sm btn-outline-secondary" title="{{ __('nav.toggle_dark_mode') }}">
                🌙
            </button>
            <div class="font-medium text-sm text-gray-500 btn mt-3">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf

                    <x-responsive-nav-link :href="route('logout')"
                        onclick="event.preventDefault(); this.closest('form').submit();" class="btn btn-sm btn-light btn-outline-dark btn-block">
                        <small>{{ __('ui.logout') }}</small>
                    </x-responsive-nav-link>
                </form>
            </div>
            <!-- <div style="float: right; margin-right:60px; padding-top: 45px;"> -->
            <div class="btn btn-sm btn-light btn-block">
                @include('layouts.notification')
            </div>
            @endif
            <!-- Responsive Settings Options -->
            <!-- <div class="pb-1 border-gray-200">
                <a href="javascript:history.back()" class="btn btn-secondary btn-sm small">← Nazad</a><br />
            </div> -->
        </div>
        @if(isset($project))
        <div class="container" style="margin-top: -20px;">
            <h5 style="padding-right:5px;">{{ __('ui.project') }}: <b>{{ $project->name }}</b> </h5>
        </div>
        @endif
        <div id="navigacija">
            <div class="container">
                @php
                $segments = [];

                if(request()->segment(4)) $segments[] = ['name' => request()->segment(4), 'path' => request()->segment(4)];
                if(request()->segment(5)) $segments[] = ['name' => request()->segment(5), 'path' => request()->segment(4) . '/' . request()->segment(5)];
                if(request()->segment(6)) $segments[] = ['name' => request()->segment(6), 'path' => request()->segment(4) . '/' . request()->segment(5) . '/' . request()->segment(6)];
                @endphp
                @isset($project)
                @if(auth()->user()->hasAnyRole([
                    'admin','superadmin',
                    'Direktor','direktor','Direktor razvoja','Direktor istraživanje i razvoj','Direktor istrazivanje i razvoj',
                    'Izvrsni direktor','Izvršni direktor','izvrsni',
                    'Tehnicki direktor','Tehnički direktor',
                    'Zamenik direktora','Operativni',
                    'Project Manager','PM','Koordinator projekta',
                    'Rukovodilac službe tehnicke pripreme','Rukovodilac sluzbe tehnicke pripreme',
                    'Rukovodilac službe tehničke pripreme','Rukovodilac sluzbe tehničke pripreme',
                    'Referent tehnicke pripreme','Referent tehničke pripreme',
                    'Rukovodilac službe nabavke','Rukovodilac sluzbe nabavke',
                    'Menadžer službe nabavke','Menadzer sluzbe nabavke','Rukovodilac nabavke',
                    'Rukovodilac radova na gradilištu AG','Rukovodilac radova na gradilistu AG',
                    'Koordinator radova na gradilištu opremanje','Koordinator radova na gradilistu opremanje',
                    'Rukovodilac sektora opremanja',
                    'Koordinator radova za HVAC','Koordinator radova za ViK',
                    'Plan i analiza','Plan i anlaiza',
                    'Menadžer gradilišne dokumentacije','Menadzer gradilisne dokumentacije',
                    'Rukovodilac sektora za MEP','Rukovodilac sektora MEP',
                    'Rukovodilac projektnog biroa','Rukovodilac sektora projektovanja',
                    'Istraživanje i razvoj','Istrazivanje i razvoj',
                    'Pravnik','Rukovodilac pravne službe','Rukovodilac pravne sluzbe',
                ]))
                    @if($project)
                    <a href="{{ route('plan-ugovaranja-projekta', $project->id) }}" class="btn btn-outline-dark btn-sm"><small>{{ __('nav.contracting_plan') }}</small></a>
                    @php
                        $hasDinamika = \App\Models\DinamikaIzvodjenja::where('project_id', $project->id)->exists();
                    @endphp
                    <a href="{{ route('dinamika.manage', $project->id) }}" id="dinamikaLink" data-has-dinamika="{{ $hasDinamika ? '1' : '0' }}" class="btn btn-outline-dark btn-sm"><small>{{ __('nav.execution_schedule') }}</small></a>
                    @unless(\App\Support\TenderTeamAccess::isDocumentationRestrictedUser(auth()->user()))
                        <a href="{{ route('projects.ponude-izvestaj', $project->id) }}" class="btn btn-outline-dark btn-sm"><small>{{ __('nav.offer_reports') }}</small></a>
                    @endunless
                    @endif
                @endif
                <a href="{{ route('projects.communication-plan', $project->id) }}" class="btn btn-outline-dark btn-sm"><small>{{ __('nav.communication_matrix') }}</small></a>
                <a href="{{ route('projects.communication.mail', $project->id) }}#liste-poslato" class="btn btn-outline-primary btn-sm"><small>Komunikacija</small></a>
                @if(auth()->user()->hasAnyRole((array) config('finance_sensitive_roles.roles', [])))
                <a href="{{ route('finances.finansijskiPresek', $project->id) }}" class="btn btn-outline-success btn-sm"><small>{{ __('nav.finances') }}</small></a>
                @endif
                    @if($project->tender && auth()->user()->hasAnyRole(array_merge(['admin','superadmin', 'direktor', 'izvrsni direktor'], \App\Support\TechnicalDirectorRoles::NAMES, \App\Support\UserRoleAccess::RESEARCH_DIRECTOR_ROLES)))
                        @php
                        $approvedPonuda = $project->tender->ponuda->where('prihvacena', 'da')->first();
                        @endphp
                            @if($approvedPonuda)
                            <a href="{{ route('tender.folder', ['tender' => $project->tender, 'path' => 'Tenderi/'.$project->tender->name.'/Tenderske Ponude/Ponuda_' . $approvedPonuda->verzija_br ]) }}" class="btn btn-outline-dark btn-sm"><small>{{ __('nav.tender_documentation') }}</small></a>
                            @endif
                    @endif
               
                <a href="{{ route('projects.folder', ['project' => $project, 'path' => '' ]) }}" class="btn btn-sm btn-light btn-outline-dark"><small>{{ __('ui.documents') }}</small></a>
                @endif
                <a href="javascript:history.back()" class="btn btn-secondary btn-sm mr-10" style="float:right; margin-right:15px; margin-top:-60px;"><small>← {{ __('ui.back') }}</small></a><br />
                @isset($project)
                    @include('projects.communication.partials.list-shortcuts', ['project' => $project, 'compact' => true])
                @endisset
            </div>
            <div class="container">
                @foreach($segments as $index => $seg)
                    @if(!$loop->first)
                        <span class="text-muted mx-1">|</span>
                    @endif
                    @php
                        $segHref = '#';
                        if (isset($project)) {
                            $segHref = route('projects.folder', ['project' => $project, 'path' => $seg['path']]);
                        } elseif (isset($tender)) {
                            $segHref = route('tender.folder', ['tender' => $tender, 'path' => $seg['path']]);
                        }
                    @endphp
                    <a href="{{ $loop->last ? '#' : $segHref }}"
                       class="btn btn-sm @if($loop->last) btn-secondary disabled @endif">
                        <small>{{ $seg['name'] }}</small>
                    </a>
                @endforeach
            </div>
        </div>

    </div>

    @if(request()->routeIs('analiza.ponuda'))
        @php
            $tenderRouteValue = request()->route('tender');
            if ($tenderRouteValue instanceof \App\Models\Tender) {
                $tender = $tenderRouteValue->loadMissing('project');
                $tenderId = $tender->id;
            } else {
                $tenderId = is_numeric($tenderRouteValue) ? (int) $tenderRouteValue : null;
                $tender = $tenderId
                    ? \App\Models\Tender::with('project')->find($tenderId)
                    : null;
            }
            $linkedProject = $tender?->project;
            $tenderLabel = $tender?->name
                ?? $tender?->naziv
                ?? ($tenderId ? __('ui.tender').' '.$tenderId : __('nav.tender_not_found'));
        @endphp
        <div class="container bg-light border-bottom">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item active" aria-current="page">
                        <h5 class="mb-0">
                            {{ __('nav.offer_approvals_for_tender', ['tender' => $tenderLabel]) }}
                            @if($linkedProject)
                                <span class="text-muted">·</span>
                                {{ __('ui.project') }}: <strong>{{ $linkedProject->name }}</strong>
                            @endif
                        </h5>
                    </li>
                </ol>
            </nav>
        </div>
    @endif
</nav>
@endif

@if(false)
<script>
document.addEventListener('DOMContentLoaded', function () {
    var link = document.getElementById('dinamikaLink');
    if (!link) return;
    link.addEventListener('click', function (e) {
        if (link.dataset.hasDinamika === '0') {
            e.preventDefault();
            alert(@json(__('nav.no_execution_schedule')));
        }
    });
});
</script>

</nav>
@endif