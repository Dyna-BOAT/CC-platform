@include('layouts.navigation')

<x-app-layout>
    <x-slot name="header">
        @if(Auth::check())

            {{-- SUPERADMIN dugmad --}}
            @if(Auth::user()->hasRole('superadmin'))
                <a href="{{ route('admin.users.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Upravljaj korisnicima
                </a><br />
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
            @endif

            {{-- ADMIN/SUPERADMIN: Upravljanje obaveštenjima --}}
            @if(Auth::user()->hasRole(['admin']) && !Auth::user()->hasRole('superadmin'))
                <a href="{{ route('admin.notifications.subscriptions') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Upravljaj obaveštenjima
                </a><br />
                <a href="{{ route('partners.import.form') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Uvezi poslovne partnere
                </a><br />
            @endif

            {{-- Lista tendera --}}
            @if(Auth::user()->hasRole([
                'superadmin', 'admin', 'Direktor', 
                'Rukovodilac službe tehnicke pripreme', 
                'Rukovodilac službe nabavke',
                'izvrsni', 'Koordinator projekta',
                'Referent tehnicke pripreme',
                'Pravnik', 'Direktor', 'direktor',
                'Rukovodilac sektora MEP',
                'Plan i anlaiza',
                'Istraživanje i razvoj',
                'Rukovodilac službe nabavke',
                'Rukovodilac projektnog biroa',
                'Pravnik'
            ]))
                <a href="{{ route('tenders.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Lista tendera
                </a><br />
            @endif

            {{-- Lista projekata --}}
            @if(Auth::user()->hasRole([
                'Pravnik','superadmin','admin', 'Direktor',
                'Rukovodilac službe tehnicke pripreme', 
                'Rukovodilac službe nabavke', 
                'izvrsni','Koordinator projekta', 
                'Referent tehnicke pripreme','tehnicki', 
                'Koordinator radova na gradilištu opremanje', 
                'Rukovodilac radova na gradilištu AG', 
                'Menadžer gradilišne dokumentacije', 
                'Plan i analiza','Rukovodilac sektora za MEP',
                'Koordinator radova za HVAC',
                'Koordinator radova za ViK',
                'Istraživanje i razvoj',
                'Rukovodilac projektnog biroa',
                'Pravnik'
            ]))
                <a href="{{ route('projects.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Lista projekata
                </a><br />
            @endif

            {{-- Kategorije radova --}}
            @if(Auth::user()->hasRole([
                'superadmin', 'admin', 'izvrsni', 
                'Rukovodilac službe tehnicke pripreme', 
                'Rukovodilac službe nabavke', 
                'Referent službe nabavke', 
                'Koordinator projekta', 
                'Referent tehnicke pripreme',
                'Rukovodilac radova na gradilištu AG',
                'Direktor', 
                'Rukovodilac sektora za MEP',
                'Plan i analiza',
                'Istraživanje i razvoj',
                'Menadžer gradilišne dokumentacije',
                'Koordinator radova za ViK',
                'Koordinator radova za HVAC',
                'Rukovodilac projektnog biroa',
                
            ]))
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
            @if(Auth::user()->hasRole([
                'Rukovodilac službe tehnicke pripreme', 
                'Rukovodilac radova na gradilištu AG',
                'superadmin', 'admin','izvrsni', 
                'Direktor', 'Izvršni direktor', 'Zamenik direktora',
                'Koordinator projekta','Referent službe nabavke',
                'Referent tehnicke pripreme', 'Menadžer gradilišne dokumentacije',
                'Istraživanje i razvoj',
                'Rukovodilac službe nabavke',
                'Rukovodilac projektnog biroa'
            ]))
                <a href="{{ route('nabavke.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Nabavke
                </a><br />
            @endif

            {{-- Poslovni partneri --}}
            @if(Auth::user()->hasRole([
                'superadmin','admin', 'Pravnik',
                'Rukovodilac službe tehnicke pripreme',
                'Rukovodilac službe nabavke',
                'Rukovodilac pravne službe',
                'Referent tehnicke pripreme',
                'Pravnik',
                'Rukovodilac sektora za MEP',
                'Koordinator radova za HVAC',
                'Koordinator radova za ViK',
                'Direktor', 'Izvršni direktor', 'Zamenik direktora',
                'Istraživanje i razvoj',
                'Rukovodilac projektnog biroa'
            ]))
                <a href="{{ route('partners.create') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Dodavanje Poslovnog Partnera
                </a><br />
                <a href="{{ route('partners.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Pretraga Poslovnog Partnera
                </a><br />
            @endif

            {{-- Meta opcije partnera --}}
            @if(Auth::user()->hasRole(['admin','Rukovodilac službe nabavke', 'Referent službe nabavke',
            'Rukovodilac sektora za MEP',
            'Rukovodilac službe nabavke',
            'Koordinator projekta',
            'Rukovodilac projektnog biroa',
            'Istraživanje i razvoj',]))
                <a href="{{ route('admin.partners.meta.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
                    Meta opcije partnera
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
</x-app-layout>
