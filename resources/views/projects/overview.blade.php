@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <!-- Project Header -->
    <div class="mb-4">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h2 class="fw-bold">{{ $project->name }}</h2>
                <p class="text-muted mb-1"><strong>Investitor:</strong> {{ $project->investitor }}</p>
                <p class="mb-0">
                    <span class="badge {{ $project->status === 'aktivan' ? 'bg-success' : 'bg-secondary' }}">
                        {{ ucfirst($project->status) ?? 'Nepoznat' }}
                    </span>
                    @if($project->google_refresh_token)
                    <span class="badge bg-success">Google Drive Autorizovan ✅</span>
                    @else
                    <span class="badge bg-danger">Google Drive Nije autorizovan ❌</span>
                    @endif
                </p>
            </div>
            <div>
                <a href="{{ route('projects.index') }}" class="btn btn-outline-secondary">
                    ← Nazad na listu
                </a>
            </div>
        </div>
    </div>

    <hr>

    <!-- Project Sections -->
    <div class="row g-3">
        @php
            $u = auth()->user();
            $canViewFotoDocs = $u && \App\Support\ProjectFotodokumentacijaAccess::canView($u, $project);
            $canAddFotoAlbum = $u && \App\Support\ProjectFotodokumentacijaAccess::canAdd($u, $project);
            $canFotoIzvestaj = $u && $u->hasAnyRole(array_merge(
                ['admin', 'superadmin'],
                \App\Support\PodizvodjacKontaktDirectoryAccess::AG_SITE_LEAD_ROLES
            ));
            $showFotoCard = $canViewFotoDocs || $canAddFotoAlbum || $canFotoIzvestaj;
        @endphp

        <!-- 1. Komunikacija -->
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title">💬 Komunikacija</h5>
                    <p class="card-text text-muted mb-2">Plan komunikacije, mail i imenik podizvođača</p>
                    <a href="{{ route('projects.communication-plan', $project->id) }}" class="btn btn-outline-dark btn-sm w-100">
                        Vidi plan komunikacije
                    </a>
                    <a href="{{ route('projects.communication.mail', $project->id) }}#liste-poslato" class="btn btn-outline-primary btn-sm w-100 mt-1">
                        Mail / sve liste
                    </a>
                    @if(auth()->user() && \App\Support\PodizvodjacKontaktDirectoryAccess::canView(auth()->user(), $project))
                    <a href="{{ route('projects.podizvodjac-kontakti', $project) }}" class="btn btn-outline-secondary btn-sm w-100 mt-1">
                        Imenik kontakata podizvođača
                    </a>
                    @endif
                    <div class="small text-muted mt-3 mb-1">Liste (poslato)</div>
                    @include('projects.communication.partials.list-shortcuts', ['project' => $project])
                </div>
            </div>
        </div>

        {{-- Asistent projekta — sakriveno sa kartica
        @if(auth()->user() && \App\Support\ProjectAssistantAccess::canOpen(auth()->user(), $project))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 border-primary">
                <div class="card-body">
                    <h5 class="card-title">Asistent projekta</h5>
                    <p class="card-text text-muted">Ollama chat + Qdrant kontekst (ugovori, dinamika, PU, nabavka, komunikacija…)</p>
                    <a href="{{ route('projects.assistant', $project) }}" class="btn btn-outline-primary btn-sm w-100">
                        Otvori asistenta projekta
                    </a>
                </div>
            </div>
        </div>
        @endif
        --}}

        <!-- 2. Zapisnik sastanka -->
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 border-dark">
                <div class="card-body">
                    <h5 class="card-title">Zapisnik Sastanka</h5>
                    <p class="card-text text-muted">Audio → transkript → format → označi spreman → obaveštenja</p>
                    <a href="{{ route('meeting.zapisnik.index', ['project_id' => $project->id]) }}"
                       class="btn btn-outline-dark btn-sm w-100">
                        Otvori
                    </a>
                    <a href="{{ route('uputstvo.zapisnik-sastanka-aplikacija') }}"
                       class="btn btn-link btn-sm w-100 mt-1">
                        Uputstvo
                    </a>
                    @if(filled(config('whisper.panel_url')))
                        <a href="{{ rtrim(config('whisper.panel_url'), '/') }}/panel"
                           class="btn btn-link btn-sm w-100 mt-1"
                           target="_blank" rel="noopener">
                            Whisper panel (Cloudflare)
                        </a>
                    @endif
                </div>
            </div>
        </div>

        <!-- 3. Dokumentacija -->
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title">📁 Dokumentacija</h5>
                    <p class="card-text text-muted">Projektna dokumentacija</p>
                    <a href="{{ route('projects.show', $project) }}" class="btn btn-outline-dark btn-sm w-100">
                        Otvori
                    </a>
                </div>
            </div>
        </div>

        <!-- 4. Fotodokumentacija -->
        @if($showFotoCard)
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title">Fotodokumentacija</h5>
                    <p class="card-text text-muted mb-2">Albumi, foto za izveštaj i pregled fotodokumentacije projekta</p>
                    @if($canViewFotoDocs)
                        <a href="{{ route('projects.fotodokumentacija', $project) }}" class="btn btn-outline-dark btn-sm w-100">
                            Fotodokumentacija
                        </a>
                    @endif
                    @if($canAddFotoAlbum)
                        <a href="{{ route('user-photos.index', ['project_id' => $project->id]) }}" class="btn btn-outline-primary btn-sm w-100 mt-1">
                            Album rukovodioca AG
                        </a>
                    @endif
                    @if($canFotoIzvestaj)
                        <a href="{{ route('projects.foto-izvestaj', $project) }}" class="btn btn-outline-secondary btn-sm w-100 mt-1">
                            Foto za izveštaj
                        </a>
                    @endif
                </div>
            </div>
        </div>
        @endif

        <!-- 5. Nedeljni izveštaj -->
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title">📋 Nedeljni izveštaj</h5>
                    <p class="card-text text-muted">Stavke iz dinamike po datumu, statusu i prioritetu (label)</p>
                    <a href="{{ route('projects.nedeljni-izvestaj', $project) }}" class="btn btn-outline-dark btn-sm w-100">
                        Pripremi
                    </a>
                </div>
            </div>
        </div>

        @if(!empty($canAccessLicnaKarta))
            <div class="col-md-6 col-lg-4">
                <div class="card h-100">
                    <div class="card-body">
                        <h5 class="card-title">🪪 Lična karta</h5>
                        <p class="card-text text-muted">Pregled ključnih informacija i sekcija projekta</p>
                        <a href="{{ route('projects.licna-karta', $project) }}" class="btn btn-outline-dark btn-sm w-100">
                            Otvori
                        </a>
                    </div>
                </div>
            </div>
        @endif

        <!-- Mesečno praćenje -->
        @if(auth()->user()?->hasAnyRole(array_merge(['Pravnik', 'Direktor', 'admin', 'superadmin', 'Rukovodilac službe tehnicke pripreme', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG'], \App\Support\UserRoleAccess::RESEARCH_DIRECTOR_ROLES)))
            <div class="col-md-6 col-lg-4">
                <div class="card h-100">
                    <div class="card-body">
                        <h5 class="card-title">📅 Mesečno praćenje</h5>
                        <p class="card-text text-muted">Mesečni pregled statusa projekta</p>
                        <a href="{{ route('projects.mesecno-pracenje', $project) }}" class="btn btn-outline-dark btn-sm w-100">
                            Otvori
                        </a>
                    </div>
                </div>
            </div>
        @endif

        {{-- Cash Flow (13 nedelja) — sakriveno; pregled je na Gantt strani
        @php
            $cashFlowRoles = array_values(array_unique(array_merge(
                (array) config('finance_sensitive_roles.roles', []),
                ['Koordinator projekta', 'Project Manager', 'PM', 'Menadžer projekta', 'Menadzer projekta']
            )));
        @endphp
        @if(auth()->user()?->hasAnyRole($cashFlowRoles))
            <div class="col-md-6 col-lg-4">
                <div class="card h-100 border-success">
                    <div class="card-body">
                        <h5 class="card-title">💶 Cash Flow (13 nedelja)</h5>
                        <p class="card-text text-muted">Ručni pregled priliva, odliva i neto cash flow-a po nedeljama</p>
                        <a href="{{ route('projects.cash-flow', $project) }}" class="btn btn-outline-success btn-sm w-100">
                            Otvori
                        </a>
                    </div>
                </div>
            </div>
        @endif
        --}}

        <!-- Ugovori -->
        @if(auth()->user()->canAccessUgovorInvestitor())
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title">📄 Ugovor (investitor)</h5>
                    <p class="card-text text-muted">Pregled ugovora sa investitorom</p>
                    <a href="{{ route('ugovor-investitor.lista', $project->id) }}" class="btn btn-outline-dark btn-sm w-100">
                        Otvori
                    </a>
                </div>
            </div>
        </div>
        @endif
        
        <!-- Gantt -->
        @if(\App\Support\UserRoleAccess::canOpenGantt(auth()->user()))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title"><i class="bi bi-bar-chart-steps"></i> Gantt diagram</h5>
                    <p class="card-text text-muted">Vremenski pregled plana ugovaranja</p>
                    <a href="{{ route('plan-ugovaranja.gantt-view', $project) }}" class="btn btn-outline-dark btn-sm w-100">
                        Otvori
                    </a>
                </div>
            </div>
        </div>
        @endif

        <!-- Plan ugovaranja -->
        @if(auth()->user()->hasAnyRole(['admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor', 'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG', 'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije', 'Rukovodilac pravne službe', 'Rukovodilac službe tehnicke pripreme']))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title">📋 Plan (pod)ugovaranja</h5>
                    <p class="card-text text-muted">Plan ugovaranja projekta</p>
                    <a href="{{ route('plan-ugovaranja-projekta', $project) }}" class="btn btn-outline-dark btn-sm w-100">
                        Otvori
                    </a>
                    @if(auth()->user()->hasAnyRole(['admin','superadmin', 'izvrsni direktor', 'tehnicki direktor', 'direktor', 'Project Manager', 'Rukovodilac pravne službe', 'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije'])
                        && !\App\Support\TenderTeamAccess::isDocumentationRestrictedUser(auth()->user()))
                        <a href="{{ route('plan.podugovaranja.index', $project->id) }}" class="btn btn-warning btn-outline-dark btn-sm w-100" style="float:left">
                            Ažuriranje ugovaranja
                        </a>
                        <a href="{{ route('plan.odobrena-ponuda.index', $project->id) }}" class="btn btn-outline-primary btn-sm w-100 mt-1">
                            Upari odobrene ponude (panel)
                        </a>
                    @endif
                    @if(auth()->user()->hasAnyRole(['admin','superadmin','Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG', 'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije']))
                        <a href="{{ route('plan.podugovaranja.plan', $project->id) }}" class="btn btn-outline-primary btn-sm w-100 mt-1">
                            Ažuriranje plana podugovaranja
                        </a>
                    @endif
                </div>
            </div>
        </div>
        @endif

        {{-- Ulazni / Izlazni računi — sakriveno sa kartica
        @if(auth()->user()->hasAnyRole(['admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor', 'Koordinator projekta', 'Rukovodilac pravne službe', 'Rukovodilac službe tehnicke pripreme']))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title">📄 Ulazni Računi</h5>
                    <p class="card-text text-muted">Pregled ulaznih računa</p>
                    <a href="{{ route('lista-faktura-ulazna', $project) }}" class="btn btn-outline-dark btn-sm w-100">
                        Otvori
                    </a>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title">📤 Izlazni Računi</h5>
                    <p class="card-text text-muted">Pregled izlaznih računa</p>
                    <a href="{{ route('lista-situacija-izlazna', $project) }}" class="btn btn-outline-dark btn-sm w-100">
                        Otvori
                    </a>
                </div>
            </div>
        </div>
        @endif
        --}}

        <!-- Plan nabavke -->
        @if(auth()->user()->hasAnyRole(['admin','superadmin', 'izvrsni direktor', 'tehnicki direktor', 'direktor', 'Project Manager', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG',
            'Rukovodilac službe nabavke', 'Rukovodilac sluzbe nabavke', 'Referent službe nabavke', 'Referent sluzbe nabavke']))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title">🛒 Plan nabavke</h5>
                    <p class="card-text text-muted">Plan nabavke za projekat</p>
                    <a href="{{ route('plan-nabavka.project.show', $project) }}" class="btn btn-outline-dark btn-sm w-100">
                        Otvori
                    </a>
                </div>
            </div>
        </div>
        @endif
        @if($project->tender_id)
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body d-flex flex-column">
                    <h5 class="card-title">Tenderska dokumentacija - Izvođenje</h5>
                    <p class="card-text text-muted small">Dokumenta koja je koordinator projekta označio na tenderu.</p>
                    @if(($tenderIzvodjenjeDokumenta ?? collect())->isEmpty())
                        <p class="small text-muted mb-2">Još nema označenih dokumenata.</p>
                    @else
                        <ul class="list-group list-group-flush small mb-2" style="max-height: 220px; overflow: auto;">
                            @foreach($tenderIzvodjenjeDokumenta as $doc)
                                <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-2">
                                    <span @if($doc->je_predmer) title="Cene neće biti prikazane." @endif>
                                        {{ $doc->name }}
                                        @if($doc->je_predmer)
                                            <span class="badge text-bg-primary" title="Cene neće biti prikazane.">Predmer</span>
                                        @endif
                                    </span>
                                    @if($doc->file_id)
                                        <a href="https://drive.google.com/file/d/{{ $doc->file_id }}/view" target="_blank" class="btn btn-sm btn-outline-primary" @if($doc->je_predmer) title="Cene neće biti prikazane." @endif>Otvori</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if(!empty($hideOutgoingPrices) && !empty($approvedOutgoing['verzija']))
                        <div class="border-top pt-2 mt-2">
                            <div class="fw-semibold small">Odobrena izlazna ponuda v{{ $approvedOutgoing['verzija'] }}</div>
                            <p class="small text-muted mb-2">Pregled za sektor Izvođenje, bez izlaznih cena.</p>
                            <a href="{{ route('projects.prikaz-predmera', $project) }}" class="btn btn-outline-primary btn-sm">Otvori bez cena</a>
                        </div>
                    @elseif(!empty($canSeePricedFinal) && !empty($approvedOutgoing['verzija']))
                        <div class="border-top pt-2 mt-2">
                            <a href="{{ route('projects.prikaz-predmera', $project) }}" class="btn btn-outline-dark btn-sm">Odobrena izlazna ponuda v{{ $approvedOutgoing['verzija'] }}</a>
                        </div>
                    @endif
                    @if(!empty($canDefineIzvodjenjeDocs) && $project->tender)
                        <a href="{{ route('tender.folder', ['tender' => $project->tender, 'path' => 'Tenderi/'.$project->tender->name]) }}" class="btn btn-outline-dark btn-sm mt-auto">
                            Označi dokumenta
                        </a>
                    @endif
                </div>
            </div>
        </div>
        @endif
        @if(!empty($canGenerateDinamika))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 border-primary">
                <div class="card-body d-flex flex-column">
                    <h5 class="card-title">Priprema predmera</h5>
                    <p class="card-text text-muted small flex-grow-1">
                        Dokumentacija tendera ili sačuvani predmer. Kategorije, jedna pozicija i veza sa dinamikom izvođenja. Analiza i priprema izlazne ponude ostaje na tenderu.
                    </p>
                    <div class="d-grid gap-2">
                        <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-primary btn-sm">
                            <i class="bi bi-diagram-3"></i> Otvori pripremu predmera
                        </a>
                        <a href="{{ route('projects.presek-podugovaranja', $project) }}" class="btn btn-outline-dark btn-sm">
                            <i class="bi bi-bar-chart"></i> Presek podugovaranja
                        </a>
                        <a href="{{ route('dinamika.manage', $project) }}" class="btn btn-link btn-sm text-muted">
                            Dinamika izvođenja →
                        </a>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if(empty($canGenerateDinamika) && auth()->user() && (auth()->user()->hasAnyRole(\App\Support\UserRoleAccess::DIRECTOR_ROLES)))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body d-flex flex-column">
                    <h5 class="card-title">Presek podugovaranja</h5>
                    <p class="card-text text-muted small flex-grow-1">Poslati upiti, pristigle ponude i ugovorene pozicije predmera.</p>
                    <a href="{{ route('projects.presek-podugovaranja', $project) }}" class="btn btn-outline-dark btn-sm">Otvori presek</a>
                </div>
            </div>
        </div>
        @endif

        @if($project->tender_id
            && (
                \App\Support\UserRoleAccess::canOpenAnalizaPonuda(auth()->user())
                || \App\Support\TenderTeamAccess::isDocumentationRestrictedUser(auth()->user())
            ))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body d-flex flex-column">
                    <h5 class="card-title">Analiza ponuda</h5>
                    @php
                        $analizaDocsOnly = \App\Support\TenderTeamAccess::isDocumentationRestrictedUser(auth()->user());
                    @endphp
                    <p class="card-text text-muted small flex-grow-1">
                        {{ $analizaDocsOnly
                            ? 'Evidencija postojanja ponuda i saglasnosti, bez pristupa dokumentima i cenama'
                            : 'Projektna analiza preuzima kolone ulaznog predmera i nultu kalkulaciju iz objavljene, odobrene izlazne ponude. Fajlovi se ne biraju.' }}
                    </p>
                    <div class="d-grid gap-2">
                        @if($analizaDocsOnly)
                            <a href="{{ route('analiza.ponuda', ['tender' => $project->tender_id]) }}" class="btn btn-outline-dark btn-sm">
                                Otvori analizu ponuda
                            </a>
                        @else
                            <a href="{{ route('offer-comparison.create', [
                                    'tender_id' => $project->tender_id,
                                    'project_id' => $project->id,
                                    'predmer_projekat' => 1,
                                ]) }}"
                               class="btn btn-primary btn-sm"
                               title="Otvori jedinstvenu analizu aktivnog projekta">
                                Otvori analizu projekta
                            </a>
                            <a href="{{ route('offer-comparison.index', ['tender_id' => $project->tender_id, 'project_id' => $project->id, 'project_analysis' => 1]) }}"
                               class="btn btn-outline-dark btn-sm">
                                Projektna analiza
                            </a>
                            <a href="{{ route('analiza.ponuda', ['tender' => $project->tender_id]) }}"
                               class="btn btn-outline-secondary btn-sm">
                                Status i odobrenja ponuda
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        @endif

        <!-- Dinamika izvođenja -->
        @if(auth()->user()->hasAnyRole(['admin', 'superadmin', 'Direktor', 'Izvršni direktor', 'Operativni direktor', 'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG', 'Rukovodilac pravne službe', 'Rukovodilac službe tehnicke pripreme']))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title">📊 Dinamika izvođenja</h5>
                    <p class="card-text text-muted">Dinamika izvođenja projekta</p>
                    <a href="{{ route('dinamika.manage', $project) }}" class="btn btn-outline-dark btn-sm w-100">
                        Otvori
                    </a>
                </div>
            </div>
        </div>
        @endif

        @if(!empty($canGeneratePlanNabavka))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 border-success">
                <div class="card-body d-flex flex-column">
                    <h5 class="card-title">⚡ Generiši plan nabavke</h5>
                    <p class="card-text text-muted small flex-grow-1">
                        Kreira DRAFT iz dinamike (Početak IR, količina).
                        Stavke bez plana podugovaranja dobijaju status
                        <strong>Nije još ubacena na plan ugovaranja</strong>.
                        @if(!empty($hasTender))
                            Opciono: predmer sa Drive ponude.
                        @else
                            Opciono: priložite Excel predmer (ako nema tendera).
                        @endif
                    </p>
                    <form method="POST" action="{{ route('plan-nabavka.generate-from-dinamika-predmer', $project) }}"
                          enctype="multipart/form-data"
                          class="js-generate-plan-nabavka-form">
                        @csrf
                        @include('nabavke.partials.generate-plan-nabavka-form-fields', [
                            'dinamikaGenerateContext' => $dinamikaGenerateContext ?? ['versions' => [], 'poslednja_potvrdjena' => null],
                            'hasTender' => !empty($hasTender),
                            'compact' => true,
                        ])
                        <button type="submit" class="btn btn-success btn-sm mt-2 js-generate-plan-trigger">
                            <i class="bi bi-lightning"></i> Generiši plan nabavke
                        </button>
                    </form>
                    <a href="{{ route('plan-nabavka.project.show', $project) }}" class="btn btn-link btn-sm text-muted mt-1">
                        Plan nabavke →
                    </a>
                </div>
            </div>
        </div>
        @elseif(auth()->user()?->hasAnyRole(['admin', 'superadmin', 'Rukovodilac službe nabavke', 'Rukovodilac sluzbe nabavke', 'Referent službe nabavke', 'Referent sluzbe nabavke']))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 border-secondary">
                <div class="card-body">
                    <h5 class="card-title text-muted">⚡ Generiši plan nabavke</h5>
                    <p class="card-text text-muted small mb-0">Potrebna je bar jedna verzija dinamike izvođenja na projektu (sa Početak IR i količinama).</p>
                </div>
            </div>
        </div>
        @endif

        {{-- Finansije — sakriveno; pregled je na Gantt strani
        @if(auth()->user()->hasAnyRole(['admin','superadmin', 'direktor', 'izvrsni direktor', 'tehnicki direktor', 'Direktor razvoja']))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100">
                <div class="card-body">
                    <h5 class="card-title">💰 Finansije</h5>
                    <p class="card-text text-muted">Finansijski presek projekta</p>
                    <a href="{{ route('finances.finansijskiPresek', $project->id) }}" class="btn btn-outline-dark btn-sm w-100">
                        Otvori
                    </a>
                </div>
            </div>
        </div>
        @endif
        --}}

        <!-- Admin Options -->
        @if(!empty($canManageProjectAdministration))
        <div class="col-md-6 col-lg-4">
            <div class="card h-100 border-primary">
                <div class="card-body">
                    <h5 class="card-title">⚙️ Administracija</h5>
                    <p class="card-text text-muted">Podešavanja projekta</p>
                    <div class="d-grid gap-2">
                        <button class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#editProjectModal">
                            Izmeni projekat
                        </button>
                        <button class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#googleSettingsModal">
                            Google Disk podešavanja
                        </button>
                        <a href="{{ route('projects.access', $project) }}" class="btn btn-outline-dark btn-sm">
                            🔐 Upravljanje pristupom
                        </a>
                        @if(!$project->google_refresh_token)
                        <a href="{{ route('google.project.authorize', $project) }}" class="btn btn-outline-dark btn-sm">
                            Autorizuj Google Drive
                        </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        @endif
    </div>

    <!-- Modal za izmenu projekta -->
    @if(!empty($canManageProjectAdministration))
    <div class="modal fade" id="editProjectModal" tabindex="-1" aria-labelledby="editProjectModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editProjectModalLabel">Izmeni projekat</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                </div>
                <form method="POST" action="{{ route('projects.update', $project->id) }}">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Naziv projekta</label>
                            <input type="text" name="name" class="form-control" value="{{ $project->name }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Status</label>
                            <input type="text" name="status" class="form-control" value="{{ $project->status }}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Investitor</label>
                            <input type="text" name="investitor" class="form-control" value="{{ $project->investitor }}" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                        <button type="submit" class="btn btn-primary">Sačuvaj izmene</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal za Google podešavanja -->
    <div class="modal fade" id="googleSettingsModal" tabindex="-1" aria-labelledby="googleSettingsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-light">
                    <h5 class="modal-title" id="googleSettingsModalLabel">Google podešavanja – {{ $project->name }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                </div>
                <a href="{{ route('google.project.authorize', $project) }}" class="btn btn-warning btn-sm m-3">
                    🔄 Osveži Refresh Token
                </a>

                <form method="POST" action="{{ route('projects.update', $project->id) }}">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Client ID</label>
                            <input type="text" name="google_client_id" class="form-control" value="{{ $project->google_client_id }}">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Client Secret</label>
                            <input type="text" name="google_client_secret" class="form-control" value="{{ $project->google_client_secret }}">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Refresh Token</label>
                            <input type="text" name="google_refresh_token" class="form-control" value="{{ $project->google_refresh_token }}">
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Folder ID</label>
                            <input type="text" name="google_folder_id" class="form-control" value="{{ $project->google_folder_id }}">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                        <button type="submit" class="btn btn-primary">Sačuvaj</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>

@include('nabavke.partials.generate-plan-nabavka-modal', ['project' => $project])

@endsection
