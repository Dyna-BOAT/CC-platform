@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3><i class="bi bi-calendar-check"></i> Dinamika izvođenja</h3>
            <p class="text-muted mb-0">
                Projekat: <strong>{{ $project->name }}</strong>
                @if($project->zavodni_broj)
                | Zavodni broj: {{ $project->zavodni_broj }}
                @endif
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('uputstvo.import-dinamike') }}"
                class="btn btn-sm btn-warning btn-outline-dark"
                target="_blank"
                data-bs-toggle="tooltip"
                title="Uputstvo za importovanje dinamike kroz Excel">
                <span style="font-size: 1.5em; text-shadow: 0 0 2px rgba(0,0,0,0.8);">📖</span> Uputstvo<span style="font-size: 1em;"> ↗</span>
            </a>
        </div>
    </div>

    @if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">
        {{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    @if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show">
        {{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    @endif

    @if(!$canEdit)
    <div class="alert alert-warning">
        <i class="bi bi-eye"></i> <strong>Režim pregleda:</strong> Imate dozvolu samo za pregled dinamike. Izmene mogu vršiti samo Admin i Koordinator projekta.
    </div>
    @endif

    @if($isDraft && $canEdit && $verzija > 0)
    <div class="alert alert-info border-primary">
        <div class="d-flex justify-content-between align-items-start">
            <div class="flex-grow-1">
                <i class="bi bi-pencil-square"></i> <strong>DRAFT Režim - Verzija {{ $verzija }}</strong>
                <p class="mb-0 mt-1">Ova verzija je u draft režimu. Možete dodavati i menjati stavke. Kliknite "Potvrdi verziju" kada završite izmene.</p>
            </div>
            <button type="button" class="btn btn-warning btn-outline-dark ms-3"
                data-bs-toggle="modal" data-bs-target="#confirmVersionModal">
                Potvrdi verziju
            </button>
        </div>
    </div>

    <!-- Confirm Version Modal -->
    <div class="modal fade" id="confirmVersionModal" tabindex="-1">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('dinamika.confirmVersion', [$project->id, $verzija]) }}">
                @csrf
                <div class="modal-content">
                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title">Potvrdi verziju {{ $verzija }}</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <p>Da li ste sigurni da želite da potvrdite verziju <strong>{{ $verzija }}</strong>?</p>
                        <p class="text-muted">Nakon potvrde, verzija postaje finalna i ne može se više menjati.</p>
                        <div class="alert alert-info mt-3">
                            <i class="bi bi-info-circle"></i> <strong>Obaveštenja će biti poslata:</strong>
                            <ul class="mb-0 mt-2">
                                <li>Koordinatoru projekta</li>
                                <li>Planeru</li>
                                <li>Admin/Superadmin korisnicima</li>
                            </ul>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Odustani</button>
                        <button type="submit" class="btn btn-success">Potvrdi verziju</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    @elseif(!$isDraft && $verzija > 0)
    <div class="alert alert-success">
        <i class="bi bi-check-circle-fill"></i> <strong>Potvrđena verzija {{ $verzija }}</strong>
        @if($dinamikaStavke->first() && $dinamikaStavke->first()->potvrdjena_verzija_at)
        - Potvrđena {{ $dinamikaStavke->first()->potvrdjena_verzija_at->format('d.m.Y H:i') }}
        @if($dinamikaStavke->first()->potvrdioUser)
        od strane {{ $dinamikaStavke->first()->potvrdioUser->name }}
        @endif
        @endif
    </div>
    @endif

    <!-- Version Management -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-light">
            <div class="row align-items-center">
                <div class="col-md-4">
                    <label class="mb-0"><strong>Verzija dinamike:</strong></label>
                    <select class="form-select form-select-sm mt-1" id="verzijaSelect">
                        @forelse($versions as $v)
                        <option value="{{ $v }}" {{ $v == $verzija ? 'selected' : '' }}>
                            Verzija {{ $v }} {{ $v == $latestVersion ? '(Poslednja)' : '' }}
                        </option>
                        @empty
                        <option value="1">Verzija 1 (Nova)</option>
                        @endforelse
                    </select>

                    @if($versionInfo && ($versionInfo->import_date || $versionInfo->import_file_name))
                    <div class="mt-2 small text-muted">
                        @if($versionInfo->import_date)
                        <div><i class="bi bi-calendar3"></i> {{ $versionInfo->import_date->format('d.m.Y H:i') }}</div>
                        @endif
                        @if($versionInfo->import_file_name)
                        <div class="d-flex align-items-center gap-1">
                            <i class="bi bi-file-earmark-excel"></i>
                            <span>{{ Str::limit($versionInfo->import_file_name, 40) }}</span>
                            @if($versionInfo->import_file_google_id)
                            <a href="https://drive.google.com/file/d/{{ $versionInfo->import_file_google_id }}/view"
                                target="_blank"
                                class="btn btn-sm btn-link p-0"
                                title="Pogledaj fajl na Google Drive">
                                <i class="bi bi-box-arrow-up-right"></i>
                            </a>
                            @endif
                        </div>
                        @endif
                    </div>
                    @endif
                </div>
                <div class="col-md-8 text-end">
                    @if($canEdit && $verzija > 0 && !$isDraft)
                    @if($dinamikaStavke->count() > 0)
                    <button id="openNewVersionModalBtn" type="button" class="btn btn-sm btn-warning btn-outline-dark" data-bs-toggle="modal" data-bs-target="#newVersionModal">
                        <i class="bi bi-files"></i> Kreiraj novu verziju
                    </button>
                    @endif
                    @endif
                    @if($dinamikaStavke->count() > 0)
                    <a href="{{ route('dinamika.export', [$project->id, $verzija]) }}"
                        class="btn btn-sm btn-success">
                        <i class="bi bi-file-earmark-excel"></i> Preuzmi Excel
                    </a>
                    @endif
                    @if($canEdit && $isDraft && $verzija > 0)
                    <button type="button" class="btn btn-sm btn-warning btn-outline-dark" data-bs-toggle="modal" data-bs-target="#addStavkaModal">
                        Dodaj stavku
                    </button>
                    @elseif($canEdit && $verzija == 0)
                    <button type="button" class="btn btn-sm btn-warning btn-outline-dark" onclick="createFirstVersion()">
                        Kreiraj prvu verziju
                    </button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Dinamika Table -->
    <div class="card shadow-sm">
        <div class="card-body">
            @if($dinamikaStavke->count() > 0)
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-hover">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 100px;">Šifra ugov.</th>
                            <th>Grupa radova</th>
                            <th>Vrsta radova</th>
                            <th>Pozicija radova</th>
                            <th>Podpozicija</th>
                            <th>Opis radova</th>
                            <th>Početak IR</th>
                            <th>Kraj IR</th>
                            <th>Status</th>
                            <!-- <th>Vrednost</th> -->
                            <th style="width: 100px;">Akcije</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($dinamikaStavke as $stavka)
                        <tr>
                            <td>
                                @if($stavka->sifra_ugovaranja)
                                <a href="{{ route('plan-ugovaranja-projekta', $project->id) }}?sifra={{ $stavka->sifra_ugovaranja }}"
                                    class="text-decoration-none fw-bold">
                                    {{ $stavka->sifra_ugovaranja }}
                                </a>
                                @else
                                <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>
                                @if($stavka->grupaRadova)
                                <small class="text-muted">{{ $stavka->grupaRadova->sifra }}</small><br>
                                {{ $stavka->grupaRadova->naziv }}
                                @else
                                <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>
                                @if($stavka->vrstaRadova)
                                <small class="text-muted">{{ $stavka->vrstaRadova->sifra }}</small><br>
                                {{ $stavka->vrstaRadova->naziv }}
                                @else
                                <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>
                                @if($stavka->pozicijaRadova)
                                <small class="text-muted">{{ $stavka->pozicijaRadova->sifra }}</small><br>
                                {{ Str::limit($stavka->pozicijaRadova->naziv, 50) }}
                                @else
                                <span class="text-muted">-</span>
                                @endif
                            </td>
                            <td>{{ $stavka->podpozicijaRadova->naziv ?? '-' }}</td>
                            <td>{{ Str::limit($stavka->opis_radova, 60) }}</td>
                            <td>{{ $stavka->pocetak_ir ? \Carbon\Carbon::parse($stavka->pocetak_ir)->format('d.m.Y') : '-' }}</td>
                            <td>{{ $stavka->kraj_ir ? \Carbon\Carbon::parse($stavka->kraj_ir)->format('d.m.Y') : '-' }}</td>
                            <td>
                                <span class="badge bg-{{ $stavka->status_aktivnosti === 'zavrseno' ? 'success' : ($stavka->status_aktivnosti === 'u_toku' ? 'warning' : 'secondary') }}">
                                    {{ $stavka->status_aktivnosti ?? 'planirano' }}
                                </span>
                            </td>
                            <!-- <td class="text-end">
                                        @if($stavka->planirana_vrednost_radova)
                                            {{ number_format($stavka->planirana_vrednost_radova, 2, ',', '.') }}
                                        @else
                                            -
                                        @endif
                                    </td> -->
                            <td class="text-center">{{ $stavka->status_aktivnosti }}-{{ $stavka->pocetak_ir }}
                                @if($canEdit && $isDraft)
                                <button type="button" class="btn btn-sm btn-warning  btn-large"
                                    data-id="{{ $stavka->id }}"
                                    data-item='@json($stavka->toArray())'
                                    data-opis="{{ e($stavka->opis_radova) }}"
                                    data-pocetak="{{ $stavka->pocetak_ir ? $stavka->pocetak_ir->format('Y-m-d') : '' }}"
                                    data-kraj="{{ $stavka->kraj_ir ? $stavka->kraj_ir->format('Y-m-d') : '' }}"
                                    data-status="{{ $stavka->status_aktivnosti }}"
                                    data-sifra-ugovaranja="{{ $stavka->sifra_ugovaranja }}"
                                    data-grupa-id="{{ $stavka->grupa_radova_id }}"
                                    data-grupa-sifra="{{ $stavka->grupaRadova->sifra ?? '' }}"
                                    data-grupa-naziv="{{ $stavka->grupaRadova->naziv ?? '' }}"
                                    data-vrsta-id="{{ $stavka->vrsta_radova_id }}"
                                    data-vrsta-sifra="{{ $stavka->vrstaRadova->sifra ?? '' }}"
                                    data-vrsta-naziv="{{ $stavka->vrstaRadova->naziv ?? '' }}"
                                    data-jedinica_mere="{{ $stavka->jedinica_mere ?? '' }}"
                                    data-kolicina="{{ $stavka->kolicina ?? '' }}"
                                    data-bs-toggle="modal"
                                    data-bs-target="#editStavkaModal-{{ $stavka->id }}">
                                    <i class="bi bi-pencil"></i>IZMENI
                                </button>
                                <form method="POST" action="{{ route('dinamika.destroy', [$project->id, $stavka->id]) }}"
                                    style="display:inline;"
                                    onsubmit="return confirm('Da li ste sigurni da želite da obrišete ovu stavku?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger btn-large">
                                        <i class="bi bi-trash"></i>OBRIŠI
                                    </button>
                                </form>
                                @elseif(!$isDraft)
                                <span class="badge bg-success">Potvrđeno</span>
                                @else
                                <span class="text-muted small">Samo pregled</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                    <!-- <tfoot class="table-light">
                            <tr>
                                <td colspan="9" class="text-end"><strong>Ukupno:</strong></td>
                                <td class="text-end"><strong>{{ number_format($dinamikaStavke->sum('planirana_vrednost_radova'), 2, ',', '.') }}</strong></td>
                                <td></td>
                            </tr>
                        </tfoot> -->
                </table>
            </div>

            <!-- Per-row edit modals (server-side prefill) -->
            @foreach($dinamikaStavke as $stavka)
            <div class="modal fade" id="editStavkaModal-{{ $stavka->id }}" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <form method="POST" action="{{ route('dinamika.update', [$project->id, $stavka->id]) }}" class="edit-stavka-form">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="verzija_br" value="{{ $stavka->verzija_br }}">
                        <div class="modal-content">
                            <div class="modal-header bg-warning">
                                <h5 class="modal-title">Izmeni stavku dinamike</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <!-- @include('dinamika.panel.form', ['edit' => true, 'stavka_id' => $stavka->id . '_', 'stavka' => $stavka]) -->
                                @php
                                $prefix = isset($edit) && $edit ? 'edit_' : '';
                                // per-row unique prefix (e.g. edit_123_)
                                $stavka_id = $prefix . $stavka->id . '_';
                                @endphp

                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="{{ $stavka_id }}sifra_ugovaranja" class="form-label">Šifra ugovaranja</label>
                                        <input type="text"
                                            class="form-control"
                                            id="{{ $stavka_id }}sifra_ugovaranja"
                                            name="sifra_ugovaranja">
                                    </div>

                                    <div class="col-md-6">
                                        <label for="{{ $stavka_id }}status_aktivnosti" class="form-label">Status aktivnosti</label>
                                        <select class="form-select" id="{{ $stavka_id }}status_aktivnosti" name="status_aktivnosti">
                                            <option value="">Izaberi...</option>
                                            <option value="planirano">Planirano</option>
                                            <option value="u_toku">U toku</option>
                                            <option value="zavrseno">Završeno</option>
                                            <option value="odlozeno">Odloženo</option>
                                        </select>
                                    </div>

                                    <div class="col-md-6">
                                        <label for="{{ $stavka_id }}grupa_radova_id" class="form-label">Grupa radova <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control"
                                            id="{{ $stavka_id }}grupa_radova_id" name="grupa_radova_id" readonly
                                            value="{{ $stavka->grupaRadova ? $stavka->grupaRadova->sifra . ' - ' . $stavka->grupaRadova->naziv : '' }}">
                                    </div>

                                    <div class="col-md-6">
                                        <label for="{{ $stavka_id }}vrsta_radova_id" class="form-label">Vrsta radova <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control"
                                            id="{{ $stavka_id }}vrsta_radova_id" name="vrsta_radova_id" readonly
                                            value="{{ $stavka->vrstaRadova ? $stavka->vrstaRadova->sifra . ' - ' . $stavka->vrstaRadova->naziv : '' }}">    
                                    </div>

                                    <div class="col-md-6">
                                        <label for="{{ $stavka_id }}pozicija_radova_id" class="form-label">Pozicija radova</label>
                                        <input type="text" class="form-control"
                                            id="{{ $stavka_id }}pozicija_radova_id" name="pozicija_radova_id" readonly
                                            value="{{ $stavka->pozicijaRadova ? $stavka->pozicijaRadova->sifra . ' - ' . $stavka->pozicijaRadova->naziv : '' }}">
                                    </div>

                                    <div class="col-md-6">
                                        <label for="{{ $stavka_id }}podpozicija_radova_id" class="form-label">Podpozicija radova</label>
                                            <select class="form-select" id="{{ $stavka_id }}podpozicija_radova_id" name="podpozicija_radova_id" readonly>
                                                <option value="">Izaberi podpoziciju...</option>
                                                @foreach($podpozicije as $podpozicija)
                                                <option value="{{ $podpozicija->id }}">{{ $podpozicija->naziv }}</option>
                                                @endforeach
                                            </select>
                                    </div>

                                    <div class="col-12">
                                        <label for="{{ $stavka_id }}opis_radova" class="form-label">Opis radova</label>
                                        <textarea class="form-control"
                                            id="{{ $stavka_id }}opis_radova"
                                            name="opis_radova"
                                            rows="3"></textarea>
                                    </div>

                                    <div class="col-12">
                                        <label for="{{ $stavka_id }}napomene" class="form-label">Napomene</label>
                                        <textarea class="form-control"
                                            id="{{ $stavka_id }}napomene"
                                            name="napomene"
                                            rows="2"></textarea>
                                    </div>

                                    <div class="col-md-6">
                                        <label for="{{ $stavka_id }}pocetak_ir" class="form-label">Početak IR</label>
                                        <input type="date"
                                            class="form-control"
                                            id="{{ $stavka_id }}pocetak_ir"
                                            name="pocetak_ir"
                                            value="{{ $stavka->pocetak_ir ? $stavka->pocetak_ir->format('Y-m-d') : '' }}">
                                    </div>

                                    <div class="col-md-6">
                                        <label for="{{ $stavka_id }}kraj_ir" class="form-label">Kraj IR</label>
                                        <input type="date"
                                            class="form-control"
                                            id="{{ $stavka_id }}kraj_ir"
                                            name="kraj_ir"
                                            value="{{ $stavka->kraj_ir ? $stavka->kraj_ir->format('Y-m-d') : '' }}">
                                    </div>

                                    <div class="col-md-6">
                                        <label for="{{ $stavka_id }}realni_pocetak" class="form-label">Realni početak</label>
                                        <input type="date"
                                            class="form-control"
                                            id="{{ $stavka_id }}realni_pocetak"
                                            name="realni_pocetak"
                                            value="{{ $stavka->realni_pocetak ? $stavka->realni_pocetak->format('Y-m-d') : '' }}">
                                    </div>

                                    <div class="col-md-6">
                                        <label for="{{ $stavka_id }}realni_kraj" class="form-label">Realni kraj</label>
                                        <input type="date"
                                            class="form-control"
                                            id="{{ $stavka_id }}realni_kraj"
                                            name="realni_kraj"
                                            value="{{ $stavka->realni_kraj ? $stavka->realni_kraj->format('Y-m-d') : '' }}">
                                    </div>

                                    <!-- <div class="col-md-12">
        <label for="{{ $stavka_id }}planirana_vrednost_radova" class="form-label">Planirana vrednost radova</label>
        <input type="text"
               inputmode="decimal"
               class="form-control localized-number"
               id="{{ $stavka_id }}planirana_vrednost_radova"
               name="planirana_vrednost_radova">
    </div> -->
                                </div>

                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                <button type="submit" class="btn btn-warning">Ažuriraj</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            @endforeach

            @else
            <div class="alert alert-info">
                <i class="bi bi-info-circle"></i> Nema stavki dinamike za verziju {{ $verzija }}.
                @if($canEdit && $verzija > 0)
                Kliknite "Dodaj stavku" da započnete.
                @elseif($canEdit && $verzija == 0)
                Kliknite "Kreiraj prvu verziju" da započnete.
                @endif
            </div>
            @endif
        </div>
    </div>
</div>

<!-- Add Stavka Modal -->
<div class="modal fade" id="addStavkaModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('dinamika.store', $project->id) }}">
            @csrf
            <input type="hidden" name="verzija_br" value="{{ $verzija }}">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title">Dodaj stavku dinamike</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    @include('dinamika.panel.form')
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                    <button type="submit" class="btn btn-primary">Sačuvaj</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- shared edit modal removed: using per-row server-rendered edit modals -->

<!-- New Version Modal -->
<div class="modal fade" id="newVersionModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('dinamika.createVersion', $project->id) }}">
            @csrf
            <input type="hidden" name="current_version" value="{{ $verzija }}">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title">Kreiraj novu verziju</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Da li želite da kreirate novu verziju dinamike na osnovu trenutne verzije <strong>{{ $verzija }}</strong>?</p>
                    <p class="text-muted">Nova verzija će sadržati sve stavke iz trenutne verzije koje možete dalje uređivati.</p>
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i> Nova verzija će biti kreirana kao <strong>DRAFT</strong>. Moći ćete da vršite izmene i dodajete nove stavke. Kada završite, kliknite "Potvrdi verziju" da finalizujete izmene.
                    </div>
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="update_plan_ugovaranja" id="updatePlanCheck" value="1">
                        <label class="form-check-label" for="updatePlanCheck">
                            <strong>Ažuriraj Plan Ugovaranja</strong> sa datumima i napomenama iz dinamike
                        </label>
                        <small class="d-block text-muted mt-1">Automatski će ažurirati pocetak_ir, kraj_ir i napomene u povezanim stavkama plana ugovaranja.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Odustani</button>
                    <button type="submit" class="btn btn-info">Kreiraj novu verziju</button>
                </div>
            </div>
        </form>
    </div>
</div>

<style>
    /* Safety: ensure modal is above backdrop (some pages override stacking contexts) */
    #newVersionModal { z-index: 1055; }
    #newVersionModal .modal-dialog { z-index: 1056; }
    .modal-backdrop { z-index: 1050; }
</style>

@push('scripts')
<script>
    // Ensure modal is attached to <body> to avoid stacking-context issues
    document.addEventListener('DOMContentLoaded', function() {
        const mv = document.getElementById('newVersionModal');
        if (!mv) return;
        mv.addEventListener('show.bs.modal', function() {
            if (mv.parentElement !== document.body) {
                document.body.appendChild(mv);
            }
        });

        // Hard open fallback (when backdrop appears but modal doesn't)
        const btn = document.getElementById('openNewVersionModalBtn');
        if (btn) {
            btn.addEventListener('click', function() {
                try {
                    bootstrap.Modal.getOrCreateInstance(mv, { backdrop: true, focus: true }).show();
                } catch (e) {
                    console.error('newVersionModal show failed', e);
                }
            });
        }
    });

    // Localized number helpers: format for display (thousands '.' and decimal ',')
    function parseLocalizedToPlain(val) {
        if (val === null || val === undefined) return '';
        val = String(val).trim();
        if (val === '') return '';
        // remove non-breaking spaces and regular spaces
        val = val.replace(/\u00A0/g, '').replace(/\s/g, '');
        // If value contains both '.' and ',' assume '.' is thousands and ',' is decimal
        // Replace thousands separators and convert decimal comma to dot
        val = val.replace(/\./g, '').replace(/,/g, '.');
        // Remove any non-digit except dot and minus
        val = val.replace(/[^0-9\.\-]/g, '');
        return val;
    }

    function formatPlainToLocalized(val) {
        if (val === null || val === undefined || val === '') return '';
        let n = Number(parseLocalizedToPlain(val));
        if (isNaN(n)) return val;
        // Use de-DE style which uses '.' thousands and ',' decimal
        return n.toLocaleString('de-DE', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    // Global data for dynamic selects (available to functions outside DOMContentLoaded)
    const VRSTE_DATA = {!! json_encode($vrste->map(function($v) { return ['id' => $v->id, 'grupa_radova_id' => $v->grupa_radova_id, 'sifra' => $v->sifra, 'naziv' => $v->naziv]; })) !!};
    const POZICIJE_DATA = {!! json_encode($pozicije->map(function($p) { return ['id' => $p->id, 'vrsta_radova_id' => $p->vrsta_radova_id, 'sifra' => $p->sifra, 'naziv' => $p->naziv]; })) !!};

    document.addEventListener('DOMContentLoaded', function() {
        // format any localized-number inputs that have initial numeric values
        document.querySelectorAll('.localized-number').forEach(function(el) {
            if (el.value && el.value !== '') {
                el.value = formatPlainToLocalized(el.value);
            }

            // on focus - remove formatting for easier editing
            el.addEventListener('focus', function() {
                const plain = parseLocalizedToPlain(el.value);
                el.value = plain;
            });

            // on blur - format nicely
            el.addEventListener('blur', function() {
                el.value = formatPlainToLocalized(el.value);
            });
        });

        // Kategorije data for dynamic selects
        const vrsteData = { !!json_encode($vrste->map(function($v) {
                return ['id' => $v->id, 'grupa_radova_id' => $v->grupa_radova_id, 'sifra' => $v-> sifra, 'naziv' => $v-> naziv];
            })) !! };
        const pozicijeData = { !!json_encode($pozicije-> map(function($p) {
                return ['id' => $p->id, 'vrsta_radova_id' => $p->vrsta_radova_id, 'sifra' => $p-> sifra, 'naziv' => $p-> naziv];
            })) !! };

        function populateVrste(prefix, selectedId) {
            const sel = document.getElementById(prefix + 'vrsta_radova_id');
            const grupaId = document.getElementById(prefix + 'grupa_radova_id').value || '';
            if (!sel) return;
            sel.innerHTML = '<option value="">Izaberi vrstu...</option>';
            vrsteData.forEach(function(v) {
                if (!grupaId || String(v.grupa_radova_id) === String(grupaId)) {
                    const opt = document.createElement('option');
                    opt.value = v.id;
                    opt.text = v.sifra + ' - ' + v.naziv;
                    if (selectedId && String(selectedId) === String(v.id)) opt.selected = true;
                    sel.appendChild(opt);
                }
            });
            // trigger change to populate pozicije
            const evt = new Event('change');
            sel.dispatchEvent(evt);
        }

        function populatePozicije(prefix, selectedId) {
            const sel = document.getElementById(prefix + 'pozicija_radova_id');
            const vrstaId = document.getElementById(prefix + 'vrsta_radova_id').value || '';
            if (!sel) return;
            sel.innerHTML = '<option value="">Izaberi poziciju...</option>';
            pozicijeData.forEach(function(p) {
                if (!vrstaId || String(p.vrsta_radova_id) === String(vrstaId)) {
                    const opt = document.createElement('option');
                    opt.value = p.id;
                    opt.text = p.sifra + ' - ' + p.naziv;
                    if (selectedId && String(selectedId) === String(p.id)) opt.selected = true;
                    sel.appendChild(opt);
                }
            });
        }

        // Attach change handlers for add form (no prefix)
        const addGrupa = document.getElementById('grupa_radova_id');
        if (addGrupa) {
            addGrupa.addEventListener('change', function() {
                populateVrste('', null);
            });
        }
        const addVrsta = document.getElementById('vrsta_radova_id');
        if (addVrsta) {
            addVrsta.addEventListener('change', function() {
                populatePozicije('', null);
            });
        }

        // Attach change handlers for any edit-prefixed forms (prefix like 'edit_{id}_')
        document.querySelectorAll('select[id$="_grupa_radova_id"]').forEach(function(el) {
            if (!el.id.startsWith('edit_')) return;
            const prefix = el.id.replace('_grupa_radova_id', '');
            el.addEventListener('change', function() {
                populateVrste(prefix, null);
            });
            // initialize vrste and pozicije for this prefix using existing selected values
            const selectedVrsta = document.getElementById(prefix + 'vrsta_radova_id') ? document.getElementById(prefix + 'vrsta_radova_id').value : null;
            populateVrste(prefix, selectedVrsta || null);
            const selectedPozicija = document.getElementById(prefix + 'pozicija_radova_id') ? document.getElementById(prefix + 'pozicija_radova_id').value : null;
            populatePozicije(prefix, selectedPozicija || null);
        });

        document.querySelectorAll('select[id$="_vrsta_radova_id"]').forEach(function(el) {
            if (!el.id.startsWith('edit_')) return;
            const prefix = el.id.replace('_vrsta_radova_id', '');
            el.addEventListener('change', function() {
                populatePozicije(prefix, null);
            });
        });

        // Initialize add form lists
        if (document.getElementById('grupa_radova_id')) populateVrste('', null);
        if (document.getElementById('vrsta_radova_id')) populatePozicije('', null);

        // Ensure forms normalize localized inputs before submit
        // Add form inside add modal
        const addForm = document.querySelector('#addStavkaModal form');
        if (addForm) {
            addForm.addEventListener('submit', function() {
                addForm.querySelectorAll('.localized-number').forEach(function(i) {
                    i.value = parseLocalizedToPlain(i.value);
                });
            });
        }

        // Normalize localized inputs for all per-row edit forms
        document.querySelectorAll('.edit-stavka-form').forEach(function(form) {
            form.addEventListener('submit', function() {
                form.querySelectorAll('.localized-number').forEach(function(i) {
                    i.value = parseLocalizedToPlain(i.value);
                });
            });
        });

        // Bind per-row edit buttons to populate modal before showing
        document.querySelectorAll('button[data-bs-target^="#editStavkaModal-"]').forEach(function(btn) {
            btn.addEventListener('click', function() {
                try { editStavkaFromDataset(btn); } catch (e) { console.error('editStavkaFromDataset bind error', e); }
            });
        });
    });

    document.getElementById('verzijaSelect').addEventListener('change', function() {
        window.location.href = '{{ route("dinamika.manage", $project->id) }}?verzija=' + this.value;
    });

    function createFirstVersion() {
        if (confirm('Da li želite da kreirate verziju 1 dinamike izvođenja?')) {
            window.location.href = '{{ route("dinamika.manage", $project->id) }}?verzija=1&create=true';
        }
    }

    function editStavkaFromDataset(el) {
        try {
            const id = el.getAttribute('data-id');
            const raw = el.getAttribute('data-item');
            let data = {};
            if (raw) {
                try {
                    data = JSON.parse(raw);
                } catch (e) {
                    console.error('parse data-item', e);
                }
            }
            // Fallback to individual data-* attributes if JSON is missing or incomplete
            try {
                const ensure = (key) => (data && data[key] !== undefined && data[key] !== null && data[key] !== '') || false;
                if (!data || Object.keys(data).length === 0) {
                    data = {};
                }
                if (!ensure('opis_radova')) data.opis_radova = el.getAttribute('data-opis') || data.opis_radova || '';
                if (!ensure('pocetak_ir')) data.pocetak_ir = el.getAttribute('data-pocetak') || data.pocetak_ir || null;
                if (!ensure('kraj_ir')) data.kraj_ir = el.getAttribute('data-kraj') || data.kraj_ir || null;
                if (!ensure('vrsta_radova_id')) data.vrsta_radova_id = el.getAttribute('data-vrsta-id') || data.vrsta_radova_id || null;
                if (!ensure('vrstaRadova') && el.getAttribute('data-vrsta-id')) {
                    data.vrstaRadova = data.vrstaRadova || {
                        id: el.getAttribute('data-vrsta-id') || null,
                        sifra: el.getAttribute('data-vrsta-sifra') || '',
                        naziv: el.getAttribute('data-vrsta-naziv') || ''
                    };
                }
            } catch (e) {
                console.error('fallback data-item attributes error', e);
            }

            return editStavka(id, data);
        } catch (e) {
            console.error('editStavkaFromDataset error', e);
        }
    }

    function editStavka(id, data) {
        try {
            const form = document.getElementById('editForm');
            if (form) form.action = '{{ route("dinamika.update", [$project->id, "ID"]) }}'.replace('ID', id);

            // Helper function to format date for input[type="date"]
            function formatDate(dateString) {
                if (!dateString) return '';
                // If input is an object (e.g., serialized Carbon) try to extract 'date'
                if (typeof dateString === 'object' && dateString !== null) {
                    if (dateString.date) dateString = dateString.date;
                    else if (dateString.original) dateString = dateString.original;
                    else dateString = String(dateString);
                }

                dateString = String(dateString).trim();
                if (!dateString) return '';

                // If already YYYY-MM-DD
                const isoDateMatch = dateString.match(/^\d{4}-\d{2}-\d{2}/);
                if (isoDateMatch) return isoDateMatch[0];

                // If contains space (e.g. '2024-08-01 00:00:00') take first token
                if (dateString.indexOf(' ') !== -1) {
                    const parts = dateString.split(' ');
                    if (/^\d{4}-\d{2}-\d{2}$/.test(parts[0])) return parts[0];
                }

                // If contains 'T' (ISO datetime)
                if (dateString.indexOf('T') !== -1) {
                    const parts = dateString.split('T');
                    if (/^\d{4}-\d{2}-\d{2}$/.test(parts[0])) return parts[0];
                }

                // Handle dd.mm.yyyy or d.m.Y formats
                const dm = dateString.match(/^(\d{1,2})\.(\d{1,2})\.(\d{4})/);
                if (dm) {
                    const d = dm[1].padStart(2, '0');
                    const m = dm[2].padStart(2, '0');
                    return `${dm[3]}-${m}-${d}`;
                }

                // Fallback to Date parsing
                const date = new Date(dateString);
                if (isNaN(date.getTime())) return '';
                return date.toISOString().split('T')[0];
            }

            // Ensure data is an object
            if (typeof data === 'string') {
                try {
                    data = JSON.parse(data);
                } catch (e) {
                    data = {};
                }
            }

            // Find modal and form for this specific row
            const modalEl = document.getElementById('editStavkaModal-' + id);
            const formEl = modalEl ? modalEl.querySelector('form') : null;

            // Helper to find input/select within this modal form by name or id suffix
            const findField = (name) => {
                if (!formEl) return null;
                let f = formEl.querySelector('[name="' + name + '"]');
                if (f) return f;
                // fallback to id ending with name (e.g., '123_grupa_radova_id')
                f = formEl.querySelector('[id$="_' + name + '"]');
                return f;
            };

            // Set simple fields
            const sifraEl = findField('sifra_ugovaranja'); if (sifraEl) sifraEl.value = data?.sifra_ugovaranja ?? '';
            const statusEl = findField('status_aktivnosti');
            if (statusEl) {
                const desired = data?.status_aktivnosti ?? '';
                let matched = false;
                Array.from(statusEl.options).forEach(function(opt) {
                    if (String(opt.value) === String(desired)) {
                        opt.selected = true; matched = true;
                    } else {
                        opt.selected = false;
                    }
                });
                if (!matched && desired) {
                    // if no exact match, attempt case-insensitive match
                    Array.from(statusEl.options).forEach(function(opt) {
                        if (String(opt.value).toLowerCase() === String(desired).toLowerCase()) opt.selected = true;
                    });
                }
                // trigger change
                try { statusEl.dispatchEvent(new Event('change')); } catch (e) {}
            }
            const opisEl = findField('opis_radova'); if (opisEl) opisEl.value = data?.opis_radova ?? '';
            const napomeneEl = findField('napomene'); if (napomeneEl) napomeneEl.value = data?.napomene ?? '';
            const realniPocEl = findField('realni_pocetak'); if (realniPocEl) realniPocEl.value = formatDate(data?.realni_pocetak);
            const realniKrajEl = findField('realni_kraj'); if (realniKrajEl) realniKrajEl.value = formatDate(data?.realni_kraj);
            const pocEl = findField('pocetak_ir'); if (pocEl) pocEl.value = formatDate(data?.pocetak_ir);
            const krajEl = findField('kraj_ir'); if (krajEl) krajEl.value = formatDate(data?.kraj_ir);

            // Grupa select (options are server-rendered but ensure value set)
            const grupaSel = findField('grupa_radova_id');
            if (grupaSel) {
                grupaSel.value = data?.grupa_radova_id ?? '';
            }

            // Populate vrsta select using global VRSTE_DATA filtered by grupa
            const vrstaSel = findField('vrsta_radova_id');
            if (vrstaSel) {
                // rebuild options
                vrstaSel.innerHTML = '<option value="">Izaberi vrstu...</option>';
                VRSTE_DATA.forEach(function(v) {
                    if (!grupaSel || !grupaSel.value || String(v.grupa_radova_id) === String(grupaSel.value)) {
                        const opt = document.createElement('option');
                        opt.value = v.id;
                        opt.text = v.sifra + ' - ' + v.naziv;
                        if (data?.vrsta_radova_id && String(data.vrsta_radova_id) === String(v.id)) opt.selected = true;
                        vrstaSel.appendChild(opt);
                    }
                });
            }

            // Populate pozicija select using POZICIJE_DATA filtered by vrsta
            const pozicijaSel = findField('pozicija_radova_id');
            if (pozicijaSel) {
                pozicijaSel.innerHTML = '<option value="">Izaberi poziciju...</option>';
                POZICIJE_DATA.forEach(function(p) {
                    // determine vrsta filter value
                    const vrVal = (vrstaSel && vrstaSel.value) ? vrstaSel.value : (data?.vrsta_radova_id || '');
                    if (!vrVal || String(p.vrsta_radova_id) === String(vrVal)) {
                        const opt = document.createElement('option');
                        opt.value = p.id;
                        opt.text = p.sifra + ' - ' + p.naziv;
                        if (data?.pozicija_radova_id && String(data.pozicija_radova_id) === String(p.id)) opt.selected = true;
                        pozicijaSel.appendChild(opt);
                    }
                });
            }

            // Podpozicija select
            const podSel = findField('podpozicija_radova_id');
            if (podSel) podSel.value = data?.podpozicija_radova_id ?? '';

            // Numeric fields
            const planVEl = findField('planirana_vrednost_radova'); if (planVEl) planVEl.value = formatPlainToLocalized(data?.planirana_vrednost_radova ?? '');
            const jedinicaEl = findField('jedinica_mere'); if (jedinicaEl) jedinicaEl.value = data?.jedinica_mere ?? '';
            const kolicinaEl = findField('kolicina'); if (kolicinaEl) kolicinaEl.value = formatPlainToLocalized(data?.kolicina ?? '');
        } catch (err) {
            console.error('editStavka error:', err);
        } finally {
            // Make specified fields readonly/disabled and mirror disabled values for form submit
            try {
                const prefix = 'edit_' + id + '_';
                const readOnlyIds = ['grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id', 'podpozicija_radova_id', 'sifra_ugovaranja'];
                // remove previous mirror inputs inside this modal's form
                if (formEl) {
                    formEl.querySelectorAll('.readonly-mirror').forEach(el => el.remove());
                }

                readOnlyIds.forEach(function(localId) {
                    const fid = prefix + localId;
                    const el = document.getElementById(fid);
                    if (!el) return;
                    if (el.tagName === 'SELECT' || (el.tagName === 'INPUT' && el.type === 'file')) {
                        // disable selects (cannot be readonly). create mirror hidden input so value is submitted
                        el.disabled = true;
                        if (formEl) {
                            const hidden = document.createElement('input');
                            hidden.type = 'hidden';
                            hidden.name = el.name || ('mirror_' + fid);
                            hidden.value = el.value || '';
                            hidden.className = 'readonly-mirror';
                            formEl.appendChild(hidden);
                        }
                    } else {
                        // set readonly for normal inputs/textarea
                        try {
                            el.readOnly = true;
                        } catch (e) {}
                    }
                });

                // Ensure when modal closes we re-enable and remove mirrors for this modal
                if (modalEl) {
                    modalEl.addEventListener('hidden.bs.modal', function() {
                        if (!formEl) return;
                        readOnlyIds.forEach(function(localId) {
                            const fid = prefix + localId;
                            const el = document.getElementById(fid);
                            if (!el) return;
                            if (el.tagName === 'SELECT' || (el.tagName === 'INPUT' && el.type === 'file')) {
                                el.disabled = false;
                            } else {
                                try {
                                    el.readOnly = false;
                                } catch (e) {}
                            }
                        });
                        formEl.querySelectorAll('.readonly-mirror').forEach(el => el.remove());
                    }, { once: true });
                }

            } catch (e) {
                console.error('readOnly setup error', e);
            }

            // Show the specific modal for this row (if exists)
            try {
                if (modalEl) new bootstrap.Modal(modalEl).show();
            } catch (e) {
                console.error(e);
            }
        }
    }
</script>
@endpush

@endsection