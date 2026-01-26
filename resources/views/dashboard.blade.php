@include('layouts.navigation')
<x-app-layout>
    <x-slot name="header">
        <!-- <p class="text-muted">Uspešno ste prijavljeni.</p> -->
        @if (Auth::user()->hasRole('superadmin'))
        <a href="{{ route('admin.users.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Upravljaj korisnicima
        </a><br />
        <a href="{{ route('structure') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Sistemska obavestenja
        </a><br />
        <a href="{{ route('panel.folders') }}" class="btn btn-outline-dark mb-2 col-md-6">
            <i class="bi bi-shield-lock"></i> Dozvole pristupa folderama
        </a>
        @endif
        @if(Auth::check())
        @if (Auth::user()->hasRole(['superadmin', 'admin', 'Rukovodilac službe tehnicke pripreme', 'Rukovodilac službe nabavke', 'izvrsni', 'Koordinator projekta', 'Referent tehnicke pripreme', 'tehnicki', 'Pravnik', 'Rukovodilac sektora MEP]))
        <a href="{{ route('tenders.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Lista tendera
        </a><br />
        @endif
        @if (Auth::user()->hasRole(['Pravnik','superadmin', 'admin', 'Rukovodilac službe tehnicke pripreme', 'Rukovodilac službe nabavke', 'izvrsni', 'Koordinator projekta', 'Referent tehnicke pripreme', 'tehnicki', 'Koordinator radova na gradilištu opremanje', 'Rukovodilac radova na gradilištu AG', 'Menadžer gradilišne dokumentacije', 'Plan i analiza', 'Rukovodilac sektora za MEP']))
        <a href="{{ route('projects.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Lista projekata
        </a>
        @endif
        
        @if (Auth::user()->hasRole(['superadmin', 'admin', 'izvrsni', 'Rukovodilac službe tehnicke pripreme', 'Rukovodilac službe nabavke', 'Referent službe nabavke', 'Koordinator projekta', 'Referent tehnicke pripreme', 'tehnicki', 'Rukovodilac radova na gradilištu AG', 'direktor', 'Direktor', 'izvrsni direktor', 'Izvršni direktor', 'tehnicki direktor', 'Tehnički direktor', 'Rukovodilac sektora za MEP']))
        <a href="{{ route('kategorije.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
            <i class="bi bi-folder-gear"></i> Kategorije radova
        </a><br />
        @endif
        
        @php
            // Provera za pristup dinamici izvođenja
            $canAccessDinamika = false;
            
            // Uvek mogu: direktor, admin, planer
            if (Auth::user()->hasRole(['superadmin', 'admin', 'direktor', 'Direktor', 'izvrsni direktor', 'Izvršni direktor', 'tehnicki direktor', 'Tehnički direktor'])) {
                $canAccessDinamika = true;
            }
            // Koordinator projekta samo ako je u matrici komunikacije nekog projekta
            elseif (Auth::user()->hasRole(['Koordinator projekta', 'Plan i analiza'])) {
                $canAccessDinamika = \App\Models\CommunicationPlan::where('user_id', Auth::id())->exists();
            }
        @endphp
        
        @if($canAccessDinamika)
        <a href="{{ route('dinamika.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
            <i class="bi bi-calendar-check"></i> Dinamika izvođenja
        </a><br />
        @endif
        @if (Auth::user()->hasRole(['Rukovodilac službe tehnicke pripreme', 'Rukovodilac radova na gradilištu AG','superadmin', 'admin', 'izvrsni', 'Koordinator projekta', 'Referent službe nabavke', 'Referent tehnicke pripreme']))
        <a href="{{ route('nabavke.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Nabavke
        </a><br />
        @endif
        @if (Auth::user()->hasRole(['superadmin', 'admin', 'Rukovodilac službe tehnicke pripreme', 'Rukovodilac službe nabavke', 'Rukovodilac pravne službe', 'Pravni službenik', 'Referent tehnicke pripreme', 'Pravnik', 'Rukovodilac sektora za MEP']))
        <a href="{{ route('partners.create') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Dodavanje Poslovnog Partnera
        </a><br />
        <a href="{{ route('partners.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Pretraga Poslovnog Partnera
        </a><br />
        @endif
        @if (Auth::user()->hasRole(['admin', 'Rukovodilac službe nabavke', 'Rukovodilac sektora za MEP']))
        <a href="{{ route('admin.partners.meta.index') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Meta opcije partnera
        </a><br />
        @endif
        @if (Auth::user()->hasRole(['superadmin', 'admin', 'izvrsni']))
        <a href="{{ route('finances.finansije') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Finansijski pregled
        </a><br />
        <a href="{{ route('kontos.import') }}" class="btn btn-outline-dark mb-2 col-md-6">
            Import konta
        </a><br />
        @endif
        @endif
    </x-slot>
</x-app-layout>