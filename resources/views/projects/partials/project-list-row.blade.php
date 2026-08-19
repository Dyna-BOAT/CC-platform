            <tr>
                <td>
                    <a href="{{ route('projects.overview', $project) }}" class="text-decoration-none fw-bold">
                        {{ $project->name }}
                    </a>
                    @if($project->google_refresh_token)
                    <span class="text-success">Autorizovan ✅</span>
                    @else
                    <span class="text-danger">Nije autorizovan ❌</span>
                    @endif
                    </p>
                    <!-- Dugme za autorizaciju - samo za admin -->
                    @if(auth()->user()->hasRole(['superadmin', 'admin']))
                    <a href="{{ route('google.project.authorize', $project) }}" class="btn btn-outline-dark btn-sm">
                        @if($project->google_refresh_token)
                        Ponovo autorizuj
                        @else
                        Autorizuj Google Drive
                        @endif
                    </a>
                    @endif
                </td>
                <td>
                    @php
                        $stNorm = mb_strtolower(trim((string) ($project->status ?? '')), 'UTF-8');
                        $stNorm = strtr($stNorm, ['š' => 's', 'ć' => 'c', 'č' => 'c', 'ž' => 'z', 'đ' => 'dj']);
                        $isZavrsen = in_array($stNorm, ['zavrsen', 'zavrseno'], true);
                    @endphp
                    @if($isZavrsen)
                        <span class="badge text-bg-secondary">Zavrsen</span>
                    @else
                        <span class="badge text-bg-success">Aktivan</span>
                    @endif
                </td>
                <td class="d-flex flex-wrap gap-2">
                    @include('projects.partials.zapisnik-record-buttons', ['project' => $project])
                    @if(auth()->user()->canAccessUgovorInvestitor())
                    <a href="{{ route('ugovor-investitor.lista', $project->id) }}" class="btn btn-outline-dark btn-sm">
                        <small>Ugovor (investitor)</small></a>
                    @endif
                    <!-- Plan ugovaranja - za Admin, Direktor, Izvršni, Operativni, Rukovodioci i Koordinatori -->
                    @if(auth()->user()->hasAnyRole(array_merge($rolesTopExec, [
                    'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG',
                    'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije', 'Pravnik', 
                    'Rukovodilac službe tehničke pripreme', 'Rukovodilac sektora za MEP', 'Referent tehnicke pripreme'])))
                    <a href="{{ route('plan-ugovaranja-projekta', $project) }}" 
                    class="btn btn-outline-dark btn-sm">
                        <small>Plan (pod)ugovaranja</small></a>
                    <a href="{{ route('plan-ugovaranja.gantt-view', $project) }}" class="btn btn-outline-dark btn-sm">
                        <small>Gantt diagram</small>
                    </a>
                    @endif
                    @if(auth()->user()->hasAnyRole(array_merge($rolesTopExec, [
                    'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG', 'Referent tehnicke pripreme', 'Plan i analiza', 'Menadžer gradilišne dokumentacije',
                    'Rukovodilac službe nabavke', 'Rukovodilac sluzbe nabavke', 'Referent službe nabavke', 'Referent sluzbe nabavke'])))
                    <a href="{{ route('plan-nabavka.project.show', $project) }}" class="btn btn-outline-dark btn-sm">
                        <small>Plan nabavke</small>
                    </a>
                    @endif

                    <!-- Dinamika izvođenja -->
                    @if(auth()->user()->hasAnyRole(array_merge($rolesTopExec, [
                    'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG',
                    'Rukovodilac pravne službe',
                    'Rukovodilac službe tehničke pripreme', 'Rukovodilac sektora za MEP', 'Plan i analiza',  'Referent tehnicke pripreme',
                    'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije'
                    ])))
                    <a href="{{ route('dinamika.manage', $project) }}" class="btn btn-outline-dark btn-sm">
                        <small>📊 Dinamika izvođenja</small>
                    </a>
                    @endif
                    <!-- Matrica komunikacije i Finansije -->
                    <a href="{{ route('projects.communication-plan', $project->id) }}" class="btn btn-outline-dark btn-sm"><small>Matrica komunikacije</small></a>
                    <!-- Dokumentacija -->
                    <a href="{{ route('projects.show', $project) }}" class="btn btn-outline-dark btn-sm"><small>Dokumentacija</small></a>
                    {{-- Import dinamike (Excel) direktno sa liste projekata --}}
                    @if(auth()->user()->hasAnyRole(['admin', 'superadmin', 'Koordinator projekta', 'Project Manager', 'Menadžer gradilišne dokumentacije']))
                        <button
                            type="button"
                            class="btn btn-outline-dark btn-sm js-open-dinamika-import"
                            data-project-id="{{ $project->id }}"
                            data-project-name="{{ e($project->name) }}"
                            data-bs-toggle="modal"
                            data-bs-target="#dinamikaImportModal"
                        >
                            <small>📥 Import dinamike</small>
                        </button>
                    @endif
                    {{-- IFC modeli (upload + verzije) --}}
                    @php
                        $u = auth()->user();
                        $isAdmin = $u && $u->hasAnyRole(['admin', 'superadmin']);
                        $isKoordinator = $u && $u->hasAnyRole(['Koordinator projekta']);
                        $isGradilisteAG = $u && $u->hasAnyRole([
                            'Rukovodilac radova na gradilištu AG',
                            'Rukovodilac radova na gradilistu AG',
                        ]);
                        $onMatrix = $u && (bool) ($project->communicationPlan ?? collect())->first(function ($cp) use ($u) {
                            return ((int) ($cp->user_id ?? 0) === (int) $u->id) || ((string) ($cp->email ?? '') === (string) $u->email);
                        });
                    @endphp
                    @if($isAdmin || $isKoordinator || $isGradilisteAG || $onMatrix)
                        <a href="{{ route('model.ifc-models.index', $project->id) }}" class="btn btn-outline-dark btn-sm">
                            <small>🏗️ 3D model</small>
                        </a>
                    @endif
                    @if($project->tender_id)
                    <a href="{{ route('projects.sendUpitPonuda', $project->id) }}" class="btn btn-outline-dark btn-sm">
                        <small>Slanje upita za ponudu</small>
                    </a>
                    <a href="{{ route('lista-upita-ponuda', $project->tender_id) }}" class="btn btn-outline-dark btn-sm">
                        <small>📋 Lista upita za ponudu</small>
                    </a>
                    @endif
                    {{-- Lista poslatih ponuda investitoru — privremeno zakomentarisano --}}
                    {{--
                    @auth
                    <a href="{{ route('ponude-investitoru.index', $project->id) }}" class="btn btn-warning btn-outline-dark btn-sm">
                        <small>📤 Ponude investitoru (dopunski radovi)</small>
                    </a>
                    @endauth
                    --}}
                    @if(auth()->user()->hasAnyRole(array_merge($rolesTopExec, [
                    'Koordinator projekta', 'Rukovodilac radova na gradilistu AG', 'Rukovodilac radova na gradilištu AG',
                    'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije', 'Pravnik',
                    'Rukovodilac službe tehničke pripreme', 'Rukovodilac sektora za MEP', 'Referent tehnicke pripreme'])))
                    <a href="{{ route('analiza.ponuda', ['tender' => $project->tender_id]) }}" class="btn btn-outline-dark btn-sm">
                        <small>Saglasnosti na ponude</small>
                    </a>
                    @endif
                    @if(auth()->user()->hasAnyRole(array_merge($rolesTopExec, [
                    'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG',
                    'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije', 'Pravnik',
                    'Rukovodilac službe tehničke pripreme', 'Rukovodilac sektora za MEP', 'Referent tehnicke pripreme'])))
                    <a href="{{ route('plan.podugovaranja.index', $project->id) }}" class="btn btn-outline-dark btn-sm">
                        <small>Ažuriranje podugovaranja</small>
                    </a>
                    @if(auth()->user()->hasAnyRole(['admin','superadmin','Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG', 'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije']))
                    <a href="{{ route('plan.podugovaranja.plan', $project->id) }}" class="btn btn-outline-dark btn-sm">
                        <small>Ažuriraj plan podugovaranja (faze)</small>
                    </a>
                    @endif
                    @endif
                    @if(auth()->user()->hasAnyRole(array_merge($rolesTopExec, ['Direktor razvoja', 'Istraživanje i razvoj'])))
                    <a href="{{ route('finances.finansijskiPresek', $project->id) }}" class="btn btn-outline-dark btn-sm"><small>Finansije</small></a>
                    @endif
                    <!-- Ulazne i Izlazne Situacije — bez Rukovodioca radova AG (finansije) -->
                    @if(auth()->user()->hasAnyRole(array_merge($rolesTopExec, [
                    'Koordinator projekta',
                    'Rukovodilac službe tehničke pripreme', 'Referent tehnicke pripreme'])))
                    <a href="{{ route('lista-faktura-ulazna', $project) }}"
                        class="btn btn-outline-dark btn-sm">
                        <small>📄 Ulazni računi</small>
                    </a>
                    <a href="{{ route('lista-situacija-izlazna', $project) }}"
                        class="btn btn-outline-dark btn-sm">
                        <small>📤 Izlazni računi</small>
                    </a>
                    @endif

                    <!-- Admin dugmići -->
                    @if(auth()->user()->hasAnyRole(['admin','superadmin']))
                    <button class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#editProjectModal{{ $project->id }}">
                        Izmeni
                    </button>
                    <button class="btn btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#googleSettingsModal{{ $project->id }}">
                        Google Disk
                    </button>
                    <a href="{{ route('projects.access', $project) }}" class="btn btn-outline-dark btn-sm">
                        🔐 Pristup
                    </a>
                    @endif
                </td>
            </tr>

            <!-- Modal za izmenu projekta -->
            <div class="modal fade" id="editProjectModal{{ $project->id }}" tabindex="-1" aria-labelledby="editProjectModalLabel{{ $project->id }}" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title" id="editProjectModalLabel{{ $project->id }}">Izmeni projekat</h5>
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
                                    <select name="status" class="form-select" required>
                                        @php
                                            $stEdit = mb_strtolower(trim((string) ($project->status ?? '')), 'UTF-8');
                                            $stEdit = strtr($stEdit, ['š' => 's', 'ć' => 'c', 'č' => 'c', 'ž' => 'z', 'đ' => 'dj']);
                                            $editIsZavrsen = in_array($stEdit, ['zavrsen', 'zavrseno'], true);
                                        @endphp
                                        <option value="aktivan" @selected(! $editIsZavrsen)>Aktivan</option>
                                        <option value="zavrsen" @selected($editIsZavrsen)>Zavrsen</option>
                                    </select>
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
            <div class="modal fade" id="googleSettingsModal{{ $project->id }}" tabindex="-1" aria-labelledby="googleSettingsModalLabel{{ $project->id }}" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content">
                        <div class="modal-header bg-light">
                            <h5 class="modal-title" id="googleSettingsModalLabel{{ $project->id }}">Google podešavanja – {{ $project->name }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                        </div>
                        <a href="{{ route('google.project.authorize', $project) }}" class="btn btn-warning btn-sm mb-2">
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
