            <tr>
                <td>
                    <a href="{{ route('projects.overview', $project) }}" class="d-block text-decoration-none fw-bold mb-1">
                        {{ $project->name }}
                    </a>
                    @if($project->google_refresh_token)
                    <span class="badge bg-success-subtle text-success-emphasis"><i class="bi bi-cloud-check"></i> Drive povezan</span>
                    @else
                    <span class="badge bg-danger-subtle text-danger-emphasis"><i class="bi bi-cloud-slash"></i> Drive nije povezan</span>
                    @endif
                    <!-- Dugme za autorizaciju - samo za admin -->
                    @if(auth()->user()->hasRole(['superadmin', 'admin']))
                    <a href="{{ route('google.project.authorize', $project) }}" class="d-block small mt-2 text-decoration-none">
                        @if($project->google_refresh_token)
                        <i class="bi bi-arrow-repeat"></i> Ponovo autorizuj
                        @else
                        <i class="bi bi-google"></i> Autorizuj Google Drive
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
                @php
                    $u = auth()->user();
                    $isAdmin = $u->hasAnyRole(['admin', 'superadmin']);
                    $canGantt = \App\Support\UserRoleAccess::canOpenGantt($u);
                    $canProcurementPlan = $u->hasAnyRole(array_merge($rolesTopExec, [
                        'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG',
                        'Referent tehnicke pripreme', 'Plan i analiza', 'Menadžer gradilišne dokumentacije',
                        'Rukovodilac službe nabavke', 'Rukovodilac sluzbe nabavke', 'Referent službe nabavke', 'Referent sluzbe nabavke',
                    ]));
                    $canSchedule = $u->hasAnyRole(array_merge($rolesTopExec, [
                        'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG',
                        'Rukovodilac pravne službe', 'Rukovodilac službe tehničke pripreme', 'Rukovodilac sektora za MEP',
                        'Plan i analiza', 'Referent tehnicke pripreme', 'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije',
                    ]));
                    $canImportSchedule = $u->hasAnyRole(['admin', 'superadmin', 'Koordinator projekta', 'Project Manager', 'Menadžer gradilišne dokumentacije']);
                    $onMatrix = (bool) ($project->communicationPlan ?? collect())->first(function ($cp) use ($u) {
                        return ((int) ($cp->user_id ?? 0) === (int) $u->id) || ((string) ($cp->email ?? '') === (string) $u->email);
                    });
                    $canModel = $isAdmin || $u->hasAnyRole(['Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG']) || $onMatrix;
                    $canUpdateContract = $u->hasAnyRole(array_merge($rolesTopExec, [
                        'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG',
                        'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije', 'Pravnik',
                        'Rukovodilac službe tehničke pripreme', 'Rukovodilac sektora za MEP', 'Referent tehnicke pripreme',
                    ]));
                    $canUpdatePhases = $u->hasAnyRole(['admin', 'superadmin', 'Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG', 'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije']);
                    $canFinance = $u->hasAnyRole((array) config('finance_sensitive_roles.roles', []));
                    $canInvoices = $u->hasAnyRole(array_merge($rolesTopExec, ['Koordinator projekta', 'Rukovodilac službe tehničke pripreme', 'Referent tehnicke pripreme']));
                    $isTenderDocumentationOnly = \App\Support\TenderTeamAccess::isDocumentationRestrictedUser($u);
                @endphp
                <td>
                    <div class="project-action-bar">
                        <a href="{{ route('projects.overview', $project) }}" class="btn btn-sm btn-primary">
                            <i class="bi bi-box-arrow-up-right"></i> Otvori projekat
                        </a>
                        @if(\App\Support\ProjectDeadlinesAccess::canViewProjectCalendar($u, $project))
                            <a href="{{ route('projects.deadlines', $project) }}" class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-calendar-event"></i> Kalendar rokova
                            </a>
                        @endif

                        @if($canGantt || $canProcurementPlan || $canSchedule || $canImportSchedule)
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" data-bs-boundary="viewport">
                                    <i class="bi bi-calendar3"></i> Planovi
                                </button>
                                <ul class="dropdown-menu shadow">
                                    @if($canGantt)
                                        <li><a class="dropdown-item" href="{{ route('plan-ugovaranja-projekta', $project) }}"><i class="bi bi-diagram-3"></i> Plan (pod)ugovaranja</a></li>
                                        <li><a class="dropdown-item" href="{{ route('plan-ugovaranja.gantt-view', $project) }}"><i class="bi bi-bar-chart-steps"></i> Gantt diagram</a></li>
                                    @endif
                                    @if($canProcurementPlan)<li><a class="dropdown-item" href="{{ route('plan-nabavka.project.show', $project) }}"><i class="bi bi-cart-check"></i> Plan nabavke</a></li>@endif
                                    @if($canSchedule)<li><a class="dropdown-item" href="{{ route('dinamika.manage', $project) }}"><i class="bi bi-calendar-check"></i> Dinamika izvođenja</a></li>@endif
                                    @if($canImportSchedule)
                                        <li><hr class="dropdown-divider"></li>
                                        <li><button class="dropdown-item js-open-dinamika-import" data-project-id="{{ $project->id }}" data-project-name="{{ e($project->name) }}" data-bs-toggle="modal" data-bs-target="#dinamikaImportModal"><i class="bi bi-upload"></i> Import dinamike</button></li>
                                    @endif
                                </ul>
                            </div>
                        @endif

                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" data-bs-boundary="viewport">
                                <i class="bi bi-folder2-open"></i> Radni prostor
                            </button>
                            <ul class="dropdown-menu shadow">
                                <li><a class="dropdown-item" href="{{ route('projects.communication-plan', $project->id) }}"><i class="bi bi-people"></i> Matrica komunikacije</a></li>
                                <li><a class="dropdown-item" href="{{ route('projects.communication.mail', $project->id) }}#liste-poslato"><i class="bi bi-chat-dots"></i> Mail komunikacija</a></li>
                                @if(\App\Support\ProjectFotodokumentacijaAccess::canView($u, $project))
                                    <li><a class="dropdown-item" href="{{ route('projects.fotodokumentacija', $project) }}"><i class="bi bi-images"></i> Fotodokumentacija</a></li>
                                @endif
                                <li><a class="dropdown-item" href="{{ route('projects.show', $project) }}"><i class="bi bi-folder"></i> Dokumentacija</a></li>
                                @if($canModel)<li><a class="dropdown-item" href="{{ route('model.ifc-models.index', $project->id) }}"><i class="bi bi-building"></i> 3D model</a></li>@endif
                                @unless($isTenderDocumentationOnly)
                                    <li><hr class="dropdown-divider"></li>
                                    <li><a class="dropdown-item" href="{{ route('projects.sendUpitPonuda', $project->id) }}"><i class="bi bi-envelope-plus"></i> Slanje upita za ponudu</a></li>
                                @endunless
                                @if($project->tender_id)
                                    @if($isTenderDocumentationOnly)
                                        <li><hr class="dropdown-divider"></li>
                                    @endif
                                    <li><a class="dropdown-item" href="{{ route('lista-upita-ponuda', $project->tender_id) }}"><i class="bi bi-list-check"></i> Lista upita za ponudu</a></li>
                                    @if(\App\Support\UserRoleAccess::canOpenAnalizaPonuda($u) || $isTenderDocumentationOnly)
                                        <li><a class="dropdown-item" href="{{ route('analiza.ponuda', ['tender' => $project->tender_id]) }}"><i class="bi bi-file-earmark-check"></i> Saglasnosti na ponude</a></li>
                                    @endif
                                @endif
                            </ul>
                        </div>

                        @if($u->canAccessUgovorInvestitor() || $canFinance || $canInvoices)
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-success dropdown-toggle" data-bs-toggle="dropdown" data-bs-boundary="viewport">
                                    <i class="bi bi-cash-stack"></i> Finansije
                                </button>
                                <ul class="dropdown-menu shadow">
                                    @if($u->canAccessUgovorInvestitor())<li><a class="dropdown-item" href="{{ route('ugovor-investitor.lista', $project->id) }}"><i class="bi bi-file-text"></i> Ugovor investitora</a></li>@endif
                                    @if($canFinance)<li><a class="dropdown-item" href="{{ route('finances.finansijskiPresek', $project->id) }}"><i class="bi bi-graph-up"></i> Finansijski presek</a></li>@endif
                                    @if($canInvoices)
                                        <li><a class="dropdown-item" href="{{ route('lista-faktura-ulazna', $project) }}"><i class="bi bi-file-earmark-arrow-down"></i> Ulazni računi</a></li>
                                        <li><a class="dropdown-item" href="{{ route('lista-situacija-izlazna', $project) }}"><i class="bi bi-file-earmark-arrow-up"></i> Izlazni računi</a></li>
                                    @endif
                                </ul>
                            </div>
                        @endif

                        @if($canUpdateContract || $isAdmin)
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-dark dropdown-toggle" data-bs-toggle="dropdown" data-bs-boundary="viewport">
                                    <i class="bi bi-gear"></i> Upravljanje
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow">
                                    @if($canUpdateContract)<li><a class="dropdown-item" href="{{ route('plan.podugovaranja.index', $project->id) }}"><i class="bi bi-pencil-square"></i> Ažuriranje podugovaranja</a></li>@endif
                                    @if($canUpdatePhases)<li><a class="dropdown-item" href="{{ route('plan.podugovaranja.plan', $project->id) }}"><i class="bi bi-list-ol"></i> Faze podugovaranja</a></li>@endif
                                    @if($isAdmin)
                                        <li><hr class="dropdown-divider"></li>
                                        <li><button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#editProjectModal{{ $project->id }}"><i class="bi bi-pencil"></i> Izmeni projekat</button></li>
                                        <li><button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#googleSettingsModal{{ $project->id }}"><i class="bi bi-google"></i> Google Disk</button></li>
                                        <li><a class="dropdown-item" href="{{ route('projects.access', $project) }}"><i class="bi bi-shield-lock"></i> Pristup</a></li>
                                    @endif
                                </ul>
                            </div>
                        @endif
                    </div>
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
