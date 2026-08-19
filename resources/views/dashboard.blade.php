@include('layouts.navigation')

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
                    Upravljaj korisnicima
                </a><br />
            @elseif(Auth::user()->hasAnyRole(\App\Support\UserRoleAccess::DIRECTOR_ROLES))
                <a href="{{ route('admin.users.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Pregled korisnika i rola
                </a><br />
            @endif

            @if(Auth::user()->hasRole('superadmin'))
                <a href="{{ route('admin.notifications.subscriptions') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Upravljaj obaveštenjima
                </a><br />
                <a href="{{ route('partners.import.form') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Uvezi poslovne partnere
                </a><br />
                <a href="{{ route('structure') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Sistemska obavestenja
                </a><br />
                <a href="{{ route('panel.folders') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-shield-lock"></i> Dozvole pristupa folderama
                </a><br />
                <a href="{{ route('ai.dashboard') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-robot"></i> AI
                </a><br />
            @endif

            @if(\App\Support\UserRoleAccess::canManageFolderPermissions(Auth::user()) && !Auth::user()->hasRole('superadmin'))
                <a href="{{ route('panel.folders') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-shield-lock"></i> Dozvole pristupa folderama
                </a><br />
            @endif

            {{-- ADMIN/SUPERADMIN: Upravljanje obaveštenjima --}}
            @if(Auth::user()->hasRole(['admin']) && !Auth::user()->hasRole('superadmin'))
                <a href="{{ route('admin.notifications.subscriptions') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Upravljaj obaveštenjima
                </a><br />
                <a href="{{ route('partners.import.form') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Uvezi poslovne partnere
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
                    <button type="submit" class="btn mb-2 col-md-6 text-white"
                            style="background-color:#0b2545;border-color:#0b2545;">
                        <i class="bi bi-mic"></i> Snimi sastanak
                    </button>
                </form><br />
                <form method="POST" action="{{ route('meeting.zapisnik.create') }}" class="d-inline">
                    @csrf
                    <input type="hidden" name="meeting_type" value="koordinacioni">
                    <input type="hidden" name="record_mode" value="tab">
                    <button type="submit" class="btn btn-primary mb-2 col-md-6">
                        <i class="bi bi-camera-video"></i> Snimi online sastanak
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
                    <i class="bi bi-file-earmark-check"></i> Saglasnosti na ponude
                </a><br />
                <a href="{{ route('tenders.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Lista tendera
                </a><br />
            @endif

            {{-- Lista projekata --}}
            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_top, $roles_tp, $roles_nabavka,
                $roles_pravna, $roles_proj_biro, $roles_mep, $roles_koord,
                $roles_projektant, $roles_pa, $roles_iir, $roles_gradiliste
            )))
                <a href="{{ route('projects.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Lista projekata
                </a><br />
                <a href="{{ route('meeting.zapisnik.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-mic"></i> Zapisnik Sastanka
                </a><br />
            @endif

            @if(\App\Support\UpitPonudaAccess::canSendGlobal(Auth::user()))
                <a href="{{ route('upit-ponuda.global') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-envelope-plus"></i> Slanje upita za ponudu
                </a><br />
            @endif

            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_top, $roles_tp, $roles_nabavka,
                $roles_koord, $roles_pa
            )))
                <a href="{{ route('offer-comparison.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-table"></i> Analiza / poređenje ponuda
                </a><br />
            @endif

            {{-- Kategorije radova --}}
            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_top, $roles_tp, $roles_nabavka,
                $roles_proj_biro, $roles_mep, $roles_koord,
                $roles_pa, $roles_iir, $roles_gradiliste
            )))
                <a href="{{ route('kategorije.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-folder-gear"></i> Kategorije radova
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
                    Nabavke
                </a><br />
                <a href="{{ route('nabavke.placeni-materijali') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-table"></i> Lista plaćenih materijala
                </a><br />
                <a href="{{ route('nabavke.placeni-materijali') }}#placeni-materijali-filter-form" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-search"></i> Pretraga i analitika materijala
                </a><br />
                <button type="button"
                        class="btn btn-outline-primary mb-2 col-md-6"
                        data-bs-toggle="modal"
                        data-bs-target="#placeniMaterijaliImportModal">
                    <i class="bi bi-upload"></i> Uvezi u bazu materijala
                </button><br />
            @endif

            {{-- Poslovni partneri --}}
            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_top, $roles_tp, $roles_nabavka,
                $roles_pravna, $roles_proj_biro, $roles_mep, $roles_iir,
                $roles_gradiliste
            )))
                <a href="{{ route('partners.create') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Dodavanje Poslovnog Partnera
                </a><br />
                <a href="{{ route('partners.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Pretraga Poslovnog Partnera
                </a><br />
            @endif

            {{-- Meta opcije partnera --}}
            @if(Auth::user()->hasAnyRole(array_merge(
                $roles_admins, $roles_nabavka, $roles_mep, $roles_proj_biro,
                $roles_koord, $roles_iir
            )))
                <a href="{{ route('admin.partners.meta.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Meta opcije partnera
                </a><br />
            @endif

            {{-- Sabloni potpisa za mejlove (Dizajner / admin / Direktor) --}}
            @if(Auth::user()->hasAnyRole([
                'superadmin','admin',
                'Direktor','direktor',
                'Dizajner'
            ]))
                <a href="{{ route('admin.email-signatures.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    <i class="bi bi-envelope-paper"></i> Šabloni potpisa za mejlove
                </a><br />
            @endif

            {{-- Finansije i konta --}}
            @if(Auth::user()->hasAnyRole([
                'superadmin','admin',
                'Direktor','Izvršni direktor','Zamenik direktora',
                'Operativni', 'Direktor razvoja'

            ]))
                <a href="{{ route('finances.finansije') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Finansijski pregled
                </a><br />
                <a href="{{ route('finances.bilans-uspeha') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Bilans uspeha (mapiranje AOP)
                </a><br />
                <a href="{{ route('finances.kontoStavke') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Finansije – po kontu
                </a><br />
                <a href="{{ route('kontos.import') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Import konta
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
