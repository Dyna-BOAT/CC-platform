@extends('layouts.app')
@include('layouts.navigation')

@section('title', 'Lista upita — '.$tender->name.(!empty($project) ? ' · '.$project->name : ''))

@section('content')

<div class="container">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-3 mb-3">
        <div>
            <h2 class="h3 fw-bold mb-1">Lista poslatih upita za ponudu</h2>
            <p class="text-muted mb-0">
                Tender: <strong>{{ $tender->name }}</strong>
                @if(!empty($project))
                    · Projekat: <strong>{{ $project->name }}</strong>
                @endif
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            <a href="{{ route('uputstvo.pracenje-ponuda') }}" class="btn btn-sm btn-outline-info" target="_blank" rel="noopener" title="Uputstvo za praćenje ponuda">
                Uputstvo
            </a>
            <a href="{{ route('tenders.index', $tender->id) }}" class="btn btn-sm btn-outline-secondary">
                Nazad na tendere
            </a>
            <a class="btn btn-sm btn-outline-dark" href="{{ route('analiza.ponuda', ['tender' => $tender->id]) }}">
                Status i odobrenja ponuda
            </a>
            @if($tender->projects?->first()?->planStavke?->isNotEmpty())
            <a class="btn btn-sm btn-outline-dark" href="{{ route('odobrena.ponuda', $tender->id) }}">
                Dodaj odobrenje
            </a>
            @endif
            <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#createPonudaModal">
                + Dodaj ponudu na listu
            </button>
            <a class="btn btn-sm btn-success" href="{{ route('sendUpitPage', $tender->id) }}">
                + Novi upit
            </a>
            @auth
            <form method="POST" action="{{ route('lista-upita-ponuda.import-ulazne', $tender->id) }}" class="d-inline"
                  onsubmit="return confirm('Uvesti ponude podizvođača sa Drive foldera (1.10.2 Ulazne ponude) i sa plana ugovaranja koje još nisu na listi?');">
                @csrf
                <button type="submit" class="btn btn-sm btn-primary" title="Skenira Drive na svim projektima tendera">
                    <i class="bi bi-cloud-download"></i> Uvezi ulazne ponude
                </button>
            </form>
            @endauth
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <strong>Izmena nije sačuvana:</strong>
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
@if(!empty($failedEmailCount) && $failedEmailCount > 0)
<div class="container">
    <div class="alert alert-warning py-2 small mb-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>
            <strong>{{ $failedEmailCount }}</strong> upit(a) bez uspešno poslatog emaila
            (status: nije poslat / delimično).
        </span>
        <a href="{{ route('pretraga.ponuda', ['tender' => $tender->id, 'email_status' => 'nije_poslato']) }}"
           class="btn btn-sm btn-outline-dark">
            Prikaži „Email nije poslat”
        </a>
    </div>
</div>
@endif
@if(!empty($importPreview) && (($importPreview['drive_files'] ?? 0) + ($importPreview['plan_files'] ?? 0)) > 0)
<div class="container">
    <div class="alert alert-info py-2 small mb-2">
        Na Drive-u / planu ima još <strong>{{ ($importPreview['drive_files'] ?? 0) + ($importPreview['plan_files'] ?? 0) }}</strong>
        ponuda koje nisu na listi
        (Drive: {{ $importPreview['drive_files'] ?? 0 }}, plan: {{ $importPreview['plan_files'] ?? 0 }}).
        Kliknite <strong>Uvezi ulazne ponude</strong> da ih dodate (partner se prepoznaje po folderu ili nazivu fajla).
    </div>
</div>
@endif
<div class="container mt-3">
    <form method="GET" action="{{ route('pretraga.ponuda', $tender->id) }}" class="d-flex gap-2 align-items-center mb-3 flex-wrap">
        <div class="position-relative">
            <input type="text" name="partner" class="form-control form-control-sm ponudjacSearch" placeholder="Pretraži po kooperantu" value="{{ request('partner') }}" autocomplete="off">
        </div>
        <div class="position-relative">
            <input type="text" id="grupaRadovaSearchLista" class="form-control form-control-sm" placeholder="Grupa radova" autocomplete="off" value="{{ request('grupa') }}">
            <ul id="grupaRadovaResultsLista" class="list-group position-absolute mt-1 w-100"></ul>
            <input type="hidden" name="grupa_radova_id" id="grupaRadovaIdLista" value="{{ request('grupa_radova_id') }}">
        </div>
        <div class="position-relative">
            <input type="text" id="vrstaRadovaSearchLista" class="form-control form-control-sm" placeholder="Vrsta radova" autocomplete="off" value="{{ request('vrsta') }}" disabled>
            <ul id="vrstaRadovaResultsLista" class="list-group position-absolute mt-1 w-100"></ul>
            <input type="hidden" name="vrsta_radova_id" id="vrstaRadovaIdLista" value="{{ request('vrsta_radova_id') }}">
        </div>
        <div class="position-relative">
            <input type="text" id="pozicijaRadovaSearchLista" class="form-control form-control-sm" placeholder="Pozicija radova" autocomplete="off" value="{{ request('pozicija') }}" disabled>
            <ul id="pozicijaRadovaResultsLista" class="list-group position-absolute mt-1 w-100"></ul>
            <input type="hidden" name="pozicija_radova_id" id="pozicijaRadovaIdLista" value="{{ request('pozicija_radova_id') }}">
        </div>
        <select name="status" class="form-control form-control-sm">
            <option value="">Svi statusi</option>
            <option value="prihvacen" {{ request('status') == 'prihvacen' ? 'selected' : '' }}>Prihvaćen</option>
            <option value="odbijen" {{ request('status') == 'odbijen' ? 'selected' : '' }}>Odbijen</option>
        </select>
        <select name="email_status" class="form-control form-control-sm" title="Status slanja emaila">
            <option value="">Svi email statusi</option>
            <option value="nije_poslato" {{ request('email_status') === 'nije_poslato' ? 'selected' : '' }}>Email nije poslat</option>
            <option value="delimicno" {{ request('email_status') === 'delimicno' ? 'selected' : '' }}>Delimično poslat</option>
            <option value="poslato" {{ request('email_status') === 'poslato' ? 'selected' : '' }}>Email poslat</option>
            <option value="bez_maila" {{ request('email_status') === 'bez_maila' ? 'selected' : '' }}>Bez maila</option>
            <option value="nepoznato" {{ request('email_status') === 'nepoznato' ? 'selected' : '' }}>Nepoznato (stari)</option>
        </select>
        <select name="filter_type" class="form-control form-control-sm">
            <option value="">Sve vrste</option>
            <option value="materijal" {{ request('filter_type') == 'materijal' ? 'selected' : '' }}>Materijal</option>
            <option value="radimaterijal" {{ request('filter_type') == 'radimaterijal' ? 'selected' : '' }}>Rad i Materijal</option>
            <option value="rad" {{ request('filter_type') == 'rad' ? 'selected' : '' }}>Rad/Usluge</option>
        </select>
        @if(!empty($posiljaoci) && $posiljaoci->count())
        <select name="user_id" class="form-control form-control-sm" title="Filter po korisniku koji je poslao upit">
            <option value="">Svi pošiljaoci</option>
            @foreach($posiljaoci as $u)
                <option value="{{ $u->id }}" {{ (string) request('user_id') === (string) $u->id ? 'selected' : '' }}>
                    {{ $u->name }}
                </option>
            @endforeach
        </select>
        @endif
        <input type="date" name="date_from" class="form-control form-control-sm" placeholder="Datum od" value="{{ request('date_from') }}">
        <input type="date" name="date_to" class="form-control form-control-sm" placeholder="Datum do" value="{{ request('date_to') }}">
        <button type="submit" class="btn btn-sm btn-outline-dark">Filtriraj</button>
        <a href="{{ route('lista-upita-ponuda', $tender->id) }}" class="btn btn-sm btn-outline-secondary">Očisti filtere</a>
    </form>
</div>
<div class="container-fluid mt-4 px-3">
    <div class="ponuda-lista-scroll">
    <table class="table table-striped table-bordered align-middle mb-0">
        <thead class="table-dark">
            <tr>
                <th>Naziv ponuđača</th>
                <th>Datum slanja</th>
                <th>Poslao upit</th>
                <th>Status</th>
                <th>Email</th>
                <th>Odgovori</th>
                <th>Tip angažovanja</th>
                <th>Kategorija radova</th>
                <th>Vidi ponudu</th>
                <th>Akcije</th>
            </tr>
        </thead>
        <tbody>
            @foreach($ponude as $ponuda)
            <tr id="ponuda-red-{{ $ponuda->id }}">
                <!-- <td>{{ $ponuda->id }}</td> -->
                <td>{{ $ponuda->poslovniPartner->naziv ?? '-' }}</td>
                <td>{{ optional($ponuda->created_at)->format('d.m.Y') ?? '-' }}</td>
                <td>
                    @if($ponuda->user)
                        @if($ponuda->email_status === \App\Models\ListaPonuda::EMAIL_STATUS_BEZ_MAILA && ! $ponuda->email_sent_at)
                            <span class="d-block small text-muted">Dodao ponudu</span>
                        @else
                            <span class="d-block small text-muted">Poslao upit</span>
                        @endif
                        <span class="d-block fw-semibold">{{ $ponuda->user->name }}</span>
                        @if($ponuda->user->email)
                            <small class="text-muted d-block" style="font-size: 0.7rem;">{{ $ponuda->user->email }}</small>
                        @endif
                    @else
                        <span class="text-muted">-</span>
                    @endif
                </td>
                <td>
                    @if($ponuda->finalna == 'yes')
                    <span class="badge bg-success">Prihvaćen</span>
                    @elseif($ponuda->ponuda_odbijena == 'da')
                    <span class="badge bg-danger">Odbijen</span>
                    @elseif($ponuda->ponuda_odbijena == 'ne')
                    <span class="badge bg-success">Prihvaćen</span>
                    @else
                    <span class="badge bg-secondary">N/A</span>
                    @endif
                    @if(!empty($ponuda->poruceno_at))
                        <span class="badge bg-primary mt-1 d-inline-block" title="{{ $ponuda->poruceno_at->format('d.m.Y H:i') }}">Poručeno</span>
                    @endif
                </td>
                <td>
                    @include('ponuda.partials.email-delivery-cell', ['ponuda' => $ponuda])
                </td>
                <td>
                    @include('ponuda.partials.gmail-replies-button', ['ponuda' => $ponuda, 'tender' => $tender])
                </td>
                <td>
                    @php
                        $trenutniTip = 'rad';
                        if($ponuda->radimaterijal) $trenutniTip = 'radimaterijal';
                        elseif($ponuda->materijal) $trenutniTip = 'materijal';
                    @endphp
                    <form method="POST" action="{{ route('ponude.update-tip-angazovanja', $ponuda->id) }}" class="d-flex gap-1 align-items-center">
                        @csrf
                        <select name="tip_angazovanja" class="form-select form-select-sm">
                            <option value="rad" {{ $trenutniTip === 'rad' ? 'selected' : '' }}>Rad</option>
                            <option value="materijal" {{ $trenutniTip === 'materijal' ? 'selected' : '' }}>Materijal</option>
                            <option value="radimaterijal" {{ $trenutniTip === 'radimaterijal' ? 'selected' : '' }}>Rad i Materijal</option>
                        </select>
                        <button type="submit" class="btn btn-outline-dark btn-sm">Izmeni</button>
                    </form>
                </td>
                <!-- <td>{{ $ponuda->razlog_odbijanja ?? '-' }}</td> -->
                <td>
                    <div class="d-flex flex-wrap gap-1">
                        @if($ponuda->materijali?->count())
                            @foreach($ponuda->materijali as $mat)
                                <span class="badge bg-info text-dark small">{{ $mat->naziv }}</span>
                            @endforeach
                        @endif

                        {{-- Grupa radova --}}
                        @if($ponuda->grupeRadova?->count())
                            @foreach($ponuda->grupeRadova as $grupa)
                                <span class="badge bg-secondary text-white small">
                                    {{ $grupa?->sifra }} {{ $grupa?->naziv }}
                                </span>
                            @endforeach
                        @elseif($ponuda->grupaRadova)
                            <span class="badge bg-secondary text-white small">
                                {{ $ponuda->grupaRadova?->sifra }} {{ $ponuda->grupaRadova?->naziv }}
                            </span>
                        @endif

                        {{-- Vrste radova --}}
                        @if($ponuda->vrstaRadova->count())
                        @foreach($ponuda->vrstaRadova as $vrsta)
                        <span class="badge bg-success text-white small">
                            {{ $vrsta->sifra }} {{ $vrsta->naziv }}
                        </span>
                        @endforeach
                        @endif
                        <br>
                        {{-- Pozicije radova --}}
                        @if($ponuda->pozicijaRadova?->count())
                        @foreach($ponuda->pozicijaRadova as $pozicija)
                        <span class="badge bg-warning text-dark small">
                            {{ $pozicija->sifra }} {{ $pozicija->naziv }}
                        </span>
                        @endforeach
                        @endif
                        <br>
                    </div>

                </td>
                <td>
                    @php
                        $canManagePonuda = auth()->check() && $ponuda->userCanManageDocuments(auth()->user());
                        $revealOffer = empty($maskForeignOffers) || $canManagePonuda;
                    @endphp
                    @if($revealOffer && $ponuda->documents && $ponuda->documents->count())
                    <button class="btn btn-outline-dark btn-sm"
                        data-bs-toggle="modal"
                        data-bs-target="#finalnaPonudaModal"
                        data-ponuda-id="{{ $ponuda->id }}"
                        data-partner-name="{{ $ponuda->poslovniPartner?->naziv ?? $ponuda->poslovni_partner_name }}"
                        data-can-manage="{{ $canManagePonuda ? '1' : '0' }}"
                        data-current-user-id="{{ auth()->id() }}"
                        data-documents='@json($ponuda->documents)'>
                        Vidi dokumente
                    </button>
                    @elseif($ponuda->documents && $ponuda->documents->count())
                    <span class="badge bg-primary">Postoji</span>
                    <span class="small text-muted">{{ $ponuda->documents->count() }} dokument(a)</span>
                    @else
                    Nema dokumenata
                    @endif
                </td>
                <td>
                    @if($revealOffer)
                    <a href="#" class="btn btn-outline-dark btn-sm js-upload-ponuda-btn" data-bs-toggle="modal" data-bs-target="#uploadModal"
                       data-id="{{ $ponuda->id }}"
                       data-project-id="{{ $ponuda->project_id ?? ($project->id ?? '') }}"
                       data-partner-id="{{ $ponuda->poslovni_partner_id }}"
                       data-partner-name="{{ $ponuda->poslovniPartner?->naziv }}"
                       data-vrednost="{{ $ponuda->vrednost_radova }}">Dodaj ponudu</a>
                    <a href="#" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#editPonudaModal{{ $ponuda->id }}">Izmeni</a>
                    @php
                        $canResendPonuda = $canManagePonuda && in_array($ponuda->email_status, ['nije_poslato', 'delimicno'], true);
                    @endphp
                    @if($canResendPonuda)
                        <a href="{{ route('upit.resend', [$tender, $ponuda]) }}"
                           class="btn btn-warning btn-sm"
                           title="{{ $ponuda->email_error ? 'Ispravite grešku i pošaljite ponovo' : 'Pošalji email ponovo' }}">
                            Pošalji ponovo
                        </a>
                    @endif
                    @php
                        $isOdobrenaPonuda = in_array(strtolower(trim((string) ($ponuda->finalna ?? ''))), ['da', 'yes', '1'], true)
                            || ($ponuda->documents && $ponuda->documents->contains(fn ($d) => (bool) $d->approved));
                        $canMarkPoruceno = empty($ponuda->poruceno_at)
                            && $isOdobrenaPonuda
                            && (
                                $canManagePonuda
                                || (auth()->user() && auth()->user()->hasAnyRole(['admin', 'superadmin', 'nabavka']))
                            );
                    @endphp
                    @if($canMarkPoruceno)
                        <button type="button"
                                class="btn btn-outline-primary btn-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#porucenoModal{{ $ponuda->id }}"
                                title="Označi poručeno + napomena na planu nabavke">
                            Poručeno
                        </button>
                    @endif
                    @if($canManagePonuda)
                        <form action="{{ route('ponude.delete', $ponuda) }}" method="POST" class="d-inline"
                              onsubmit="return confirm('Obrisati ovaj upit / ponudu sa liste?');">
                            @csrf
                            <button type="submit" class="btn btn-outline-danger btn-sm">Obriši</button>
                        </form>
                    @endif
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    </div>
    {!! $ponude->links('pagination.custom') !!}
</div>

@if($ponude->isEmpty())
<div class="alert alert-info mt-3">
    Trenutno nema unetih ponuda.
</div>
@endif

@foreach($ponude as $ponuda)
    @php
        $canManagePonudaModal = auth()->check() && $ponuda->userCanManageDocuments(auth()->user());
        $isOdobrenaPonudaModal = in_array(strtolower(trim((string) ($ponuda->finalna ?? ''))), ['da', 'yes', '1'], true)
            || ($ponuda->documents && $ponuda->documents->contains(fn ($d) => (bool) $d->approved));
        $canMarkPorucenoModal = empty($ponuda->poruceno_at)
            && $isOdobrenaPonudaModal
            && (
                $canManagePonudaModal
                || (auth()->user() && auth()->user()->hasAnyRole(['admin', 'superadmin', 'nabavka']))
            );
    @endphp
    @if($canMarkPorucenoModal)
        <div class="modal fade" id="porucenoModal{{ $ponuda->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST" action="{{ route('ponude.oznaci-poruceno', $ponuda) }}" class="modal-content">
                    @csrf
                    <input type="hidden" name="source" value="poruceno">
                    <div class="modal-header">
                        <h5 class="modal-title">Označi kao poručeno</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted mb-2">
                            Partner: <strong>{{ $ponuda->poslovniPartner?->naziv ?? $ponuda->poslovni_partner_name ?? '—' }}</strong>
                        </p>
                        <label class="form-label" for="porucenoNapomena{{ $ponuda->id }}">Napomena (opciono)</label>
                        <textarea name="napomena" id="porucenoNapomena{{ $ponuda->id }}" class="form-control" rows="4"
                                  maxlength="5000"
                                  placeholder="Npr. broj porudžbenice, rok isporuke, napomena za plan nabavke…"></textarea>
                        <div class="form-text">Čuva se na vezanim stavkama plana nabavke i u istoriji napomena.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Otkaži</button>
                        <button type="submit" class="btn btn-primary btn-sm"
                                onclick="return confirm('Označiti da je ponuda poručena i ažurirati vezane stavke plana nabavke?');">
                            Sačuvaj i označi poručeno
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endforeach

<!-- Modal za upload fajlova (jedan za sve redove; partner se puni iz klika na red) -->
<div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('ponude.upload') }}" enctype="multipart/form-data" class="modal-content">
            @csrf
            <input type="text" name="tender_name" value="{{ $tender->naziv }}" hidden />
            <div class="modal-header">
                <h5 class="modal-title" id="uploadModalLabel">Dodaj dokument ponude</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <label class="form-label">Poslovni partner</label>
                <div class="form-control bg-light" id="uploadPartnerName">—</div>
                <input type="hidden" name="poslovni_partner_id" id="uploadPartnerId" value="">
                <input type="hidden" name="poslovni_partner_name" id="uploadPartnerNameHidden" value="">
                <input type="hidden" name="lista_ponuda_id" id="listaPonudaId" value="">
                <input type="hidden" name="project_id" id="uploadProjectId" value="{{ $project->id ?? '' }}">
                <input type="hidden" name="tender_id" value="{{ $tender->id }}">
                <div class="mb-3 mt-3">
                    <label for="uploadVrednost" class="form-label">Vrednost ponude</label>
                    <input type="text" name="vrednost_radova" id="uploadVrednost" class="form-control" placeholder="npr. 1.250.000,00">
                </div>
                <div class="mb-3">
                    <label for="uploadValuta" class="form-label">Valuta</label>
                    <select name="valuta_placanja" id="uploadValuta" class="form-select">
                        <option value="EUR">EUR</option>
                        <option value="RSD">RSD</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="uploadFiles" class="form-label">Izaberi dokumente</label>
                    <input type="file" name="files[]" id="uploadFiles" class="form-control files-input" multiple required>
                    <small class="text-muted">Možeš izabrati više fajlova odjednom.</small>
                    <div class="selected-files-preview mt-2 small text-muted"></div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="submit" class="btn btn-outline-dark btn-sm">Upload</button>
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkaži</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal za izmenu dokumenta ponude -->
<div class="modal fade" id="editDokumentModal" tabindex="-1" aria-labelledby="editDokumentModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="" enctype="multipart/form-data" class="modal-content" id="editDokumentForm">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title" id="editDokumentModalLabel">Izmeni dokument ponude</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Trenutni fajl</label>
                    <div class="form-control bg-light" id="editDokumentFilename">—</div>
                </div>
                <div class="mb-3">
                    <label for="editDokumentPartnerId" class="form-label">Poslovni partner</label>
                    <select name="poslovni_partner_id" id="editDokumentPartnerId" class="form-select" required>
                        @foreach($poslovniPartneri as $partner)
                            <option value="{{ $partner->id }}">{{ $partner->naziv }}</option>
                        @endforeach
                    </select>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" name="sync_lista_ponuda" value="1" id="editDokumentSyncLista">
                        <label class="form-check-label small" for="editDokumentSyncLista">
                            Ispravi partnera i na stavci liste ponuda
                        </label>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="editDokumentFile" class="form-label">Zameni fajl (opciono)</label>
                    <input type="file" name="file" id="editDokumentFile" class="form-control">
                    <small class="text-muted">Ako izabereš novi fajl, stari ostaje na Drive-u; u bazi se vezuje novi.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-outline-dark btn-sm">Sačuvaj</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Otkaži</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal za izmenu ponude -->
@if($ponude->count())
    @include('ponuda.modals.izmenaPonude')
@endif
<!-- Modal za kreiranje nove ponude -->
@include('ponuda.modals.addPonuda')

<!-- Modal za pregled ponuda -->
@if($ponude->count())
    @include('ponuda.modals.pregledPonuda')
@endif

{{-- Modal: sačuvani tekst emaila (kompaktan prikaz na listi) --}}
@include('ponuda.partials.email-delivery-modal')

<div class="modal fade" id="emailTextModal" tabindex="-1" aria-labelledby="emailTextModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="emailTextModalLabel">Tekst emaila</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <div class="small text-muted">Partner</div>
                    <div id="emailTextPartner" class="fw-semibold">—</div>
                </div>
                <div class="mb-3">
                    <div class="small text-muted">Predmet</div>
                    <div id="emailTextSubject" class="fw-semibold">—</div>
                </div>
                <div class="small text-muted mb-1">Tekst</div>
                <div id="emailTextBody" class="border rounded p-3 bg-light" style="min-height: 80px; max-height: 55vh; overflow:auto; font-family: 'Segoe UI', Tahoma, Arial, sans-serif; font-size: 14px; line-height: 1.5;">
                    <span class="text-muted">Nema sačuvanog teksta.</span>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>

@include('ponuda.partials.manual-reply-modal')

<div class="modal fade" id="gmailRepliesModal" tabindex="-1" aria-labelledby="gmailRepliesModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" id="gmailRepliesModalLabel">Odgovori iz Gmail inboxa</h5>
                    <div class="small text-muted" id="gmailRepliesContext"></div>
                </div>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="gmailRepliesSort"
                            title="Promeni redosled odgovora">
                        <i class="bi bi-arrow-down"></i> Najstariji prvo
                    </button>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                </div>
            </div>
            <div class="modal-body" id="gmailRepliesBody">
                <div class="text-muted">Učitavanje…</div>
            </div>
            <div class="modal-footer">
                <a href="{{ route('google.user') }}" class="btn btn-outline-primary btn-sm d-none" id="gmailRepliesReconnect">
                    Ponovo poveži Gmail
                </a>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal za izbor finalne ponude -->

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const addBtn = document.getElementById('addDocBtn');
        const wrapper = document.getElementById('newDocsWrapper');
        const existingContainer = document.getElementById('dokumentiContainer');

        if (addBtn) {
            addBtn.addEventListener('click', function() {
                const div = document.createElement('div');
                div.className = 'input-group mb-2';
                div.innerHTML = `
                <input type="file" name="dokumenti_upit[]" class="form-control form-control-sm">
                <button type="button" class="btn btn-danger btn-sm removeDocBtn">-</button>
            `;
                wrapper.appendChild(div);
            });
        }

        // uklanjanje novododatih inputa
        wrapper.addEventListener('click', function(e) {
            if (e.target.classList.contains('removeDocBtn')) {
                e.target.closest('.input-group').remove();
            }
        });

        // uklanjanje existing dokumenata
        existingContainer.addEventListener('click', function(e) {
            if (e.target.classList.contains('removeExistingDoc')) {
                e.target.closest('.existing-doc').remove();
            }
        });
    });

    document.addEventListener('DOMContentLoaded', function() {
        const uploadModal = document.getElementById('uploadModal');
        if (!uploadModal) return;

        uploadModal.addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            if (!button) return;

            const partnerId = button.getAttribute('data-partner-id') || '';
            const partnerName = button.getAttribute('data-partner-name') || '—';

            document.getElementById('listaPonudaId').value = button.getAttribute('data-id') || '';
            document.getElementById('uploadProjectId').value = button.getAttribute('data-project-id') || '';
            document.getElementById('uploadPartnerId').value = partnerId;
            document.getElementById('uploadPartnerName').textContent = partnerName;
            document.getElementById('uploadPartnerNameHidden').value = partnerName !== '—' ? partnerName : '';

            const vr = button.getAttribute('data-vrednost') || '';
            document.getElementById('uploadVrednost').value = (vr && vr !== '0.00') ? vr : '';

            const filesInput = document.getElementById('uploadFiles');
            if (filesInput) filesInput.value = '';
            const preview = uploadModal.querySelector('.selected-files-preview');
            if (preview) preview.textContent = '';
        });
    });

    document.addEventListener('DOMContentLoaded', function() {
        const emailModal = document.getElementById('emailTextModal');
        if (!emailModal) return;

        emailModal.addEventListener('show.bs.modal', function (event) {
            const button = event.relatedTarget;
            if (!button) return;

            const partner = button.getAttribute('data-partner') || '—';
            const subject = button.getAttribute('data-subject') || '—';
            const bodyId = button.getAttribute('data-body-id');
            const store = bodyId ? document.getElementById(bodyId) : null;
            const bodyHtml = store ? store.innerHTML.trim() : '';

            const partnerEl = document.getElementById('emailTextPartner');
            const subjectEl = document.getElementById('emailTextSubject');
            const bodyEl = document.getElementById('emailTextBody');
            const titleEl = document.getElementById('emailTextModalLabel');

            if (partnerEl) partnerEl.textContent = partner;
            if (subjectEl) subjectEl.textContent = subject;
            if (titleEl) titleEl.textContent = 'Tekst emaila — ' + partner;
            if (bodyEl) {
                bodyEl.innerHTML = bodyHtml
                    ? bodyHtml
                    : '<span class="text-muted">Nema sačuvanog teksta.</span>';
            }
        });
    });

    document.addEventListener('DOMContentLoaded', function() {
        const modal = document.getElementById('finalnaPonudaModal');
        const modalBody = document.getElementById('finalnaPonudaBody');
        const modalTitle = document.getElementById('finalnaPonudaModalLabel');
        const inputPonudaId = document.getElementById('finalnaPonudaId');
        const editDokumentModal = document.getElementById('editDokumentModal');
        const editDokumentForm = document.getElementById('editDokumentForm');
        const editDokumentFilename = document.getElementById('editDokumentFilename');
        const editDokumentPartnerId = document.getElementById('editDokumentPartnerId');
        const editDokumentFile = document.getElementById('editDokumentFile');
        const editDokumentSyncLista = document.getElementById('editDokumentSyncLista');
        const updateDokumentUrlBase = @json(url('/ponude/dokumenti'));
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        if (!modal || !modalBody) return;

        function escHtml(value) {
            return String(value ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        modal.addEventListener('show.bs.modal', function(event) {
            const button = event.relatedTarget;
            if (!button) return;

            const ponudaId = button.getAttribute('data-ponuda-id');
            const partnerName = button.getAttribute('data-partner-name') || '—';
            const canManage = button.getAttribute('data-can-manage') === '1';
            const currentUserId = button.getAttribute('data-current-user-id') || '';
            let documents = [];

            try {
                documents = JSON.parse(button.getAttribute('data-documents') || '[]');
            } catch (e) {
                documents = [];
            }

            if (inputPonudaId) inputPonudaId.value = ponudaId || '';
            if (modalTitle) modalTitle.textContent = 'Dokumenti ponude — ' + partnerName;

            if (!documents.length) {
                modalBody.innerHTML = '<p class="text-muted">Nema dokumenata za ovu ponudu.</p>';
                return;
            }

            let html = `
            <table class="table table-bordered align-middle table-sm">
                <thead class="table-dark">
                    <tr>
                        <th>Naziv fajla</th>
                        <th>Poslovni partner</th>
                        <th class="text-nowrap">Pregled</th>
                        <th class="text-nowrap">Akcije</th>
                    </tr>
                </thead>
                <tbody>
            `;

            const hasMultipleDocs = documents.length > 1;

            documents.forEach(function (doc) {
                const fileId = doc.google_file_id || doc.path || '';
                const openHref = String(fileId).indexOf('local:') === 0
                    ? ('/analiza-ponuda/anotacija/' + encodeURIComponent(doc.id) + '/preview')
                    : ('https://drive.google.com/file/d/' + encodeURIComponent(fileId) + '/view');
                const partnerLabel = (doc.poslovni_partner && doc.poslovni_partner.naziv)
                    ? doc.poslovni_partner.naziv
                    : (doc.poslovni_partner_name || '—');
                const partnerId = doc.poslovni_partner_id || '';
                const safeName = String(doc.filename || 'dokument').replace(/\\/g, '\\\\').replace(/'/g, "\\'");
                const canDeleteThis = hasMultipleDocs && (canManage || String(doc.user_id || '') === String(currentUserId));

                html += `
                <tr>
                    <td>${escHtml(doc.filename)}</td>
                    <td>${escHtml(partnerLabel)}</td>
                    <td><a href="${escHtml(openHref)}" target="_blank" class="btn btn-sm btn-outline-secondary">Otvori</a></td>
                    <td>
                        <div class="d-flex flex-wrap gap-1">
                            <button type="button"
                                    class="btn btn-sm btn-outline-primary js-edit-dokument-btn"
                                    data-doc-id="${escHtml(doc.id)}"
                                    data-doc-filename="${escHtml(doc.filename)}"
                                    data-partner-id="${escHtml(partnerId)}">
                                Izmeni
                            </button>
                            ${canDeleteThis ? `
                            <form method="POST" action="${updateDokumentUrlBase}/${escHtml(doc.id)}/delete" class="d-inline"
                                  onsubmit="return confirm('Obrisati dokument \\'${safeName}\\'? Ostali dokumenti ove ponude ostaju, svaki sa svojom saglasnošću.');">
                                <input type="hidden" name="_token" value="${escHtml(csrfToken)}">
                                <button type="submit" class="btn btn-sm btn-outline-danger">Obriši</button>
                            </form>` : ''}
                        </div>
                    </td>
                </tr>
                `;
            });

            html += '</tbody></table>';
            modalBody.innerHTML = html;
        });

        modalBody.addEventListener('click', function (event) {
            const btn = event.target.closest('.js-edit-dokument-btn');
            if (!btn || !editDokumentModal || !editDokumentForm) return;

            const docId = btn.getAttribute('data-doc-id');
            const filename = btn.getAttribute('data-doc-filename') || '—';
            const partnerId = btn.getAttribute('data-partner-id') || '';

            editDokumentForm.action = updateDokumentUrlBase + '/' + docId;
            if (editDokumentFilename) editDokumentFilename.textContent = filename;
            if (editDokumentPartnerId) editDokumentPartnerId.value = partnerId;
            if (editDokumentFile) editDokumentFile.value = '';
            if (editDokumentSyncLista) editDokumentSyncLista.checked = true;

            bootstrap.Modal.getOrCreateInstance(editDokumentModal).show();
        });
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Selektujemo sve modal-dialog elemente
        document.querySelectorAll('.modal-dialog').forEach(function(modal) {
            let isDragging = false;
            let pendingDrag = false;
            let offsetX = 0, offsetY = 0;
            let startX = 0, startY = 0;

            const header = modal.querySelector('.modal-header');
            if (!header) return;

            header.style.cursor = 'move';

            header.addEventListener('mousedown', function(e) {
                // Ne startuj drag ako je klik na interaktivni element (npr. X dugme)
                if (e.target.closest('button, a, input, select, textarea, .btn-close')) return;

                pendingDrag = true;
                startX = e.clientX;
                startY = e.clientY;

                const rect = modal.getBoundingClientRect();
                offsetX = e.clientX - rect.left;
                offsetY = e.clientY - rect.top;
            });

            document.addEventListener('mousemove', function(e) {
                if (pendingDrag && !isDragging) {
                    const dx = Math.abs(e.clientX - startX);
                    const dy = Math.abs(e.clientY - startY);
                    // tek kad se stvarno pomeri miš (drag), menjaj poziciju modala
                    if (dx + dy < 4) return;

                    isDragging = true;
                    modal.style.position = 'absolute';
                    modal.style.margin = 0;
                    modal.style.maxWidth = '700px';
                    modal.style.minWidth = '700px';
                }

                if (isDragging) {
                    modal.style.left = (e.clientX - offsetX) + 'px';
                    modal.style.top = (e.clientY - offsetY) + 'px';
                }
            });

            document.addEventListener('mouseup', function() {
                isDragging = false;
                pendingDrag = false;
            });
        });
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.files-input').forEach(function(input) {
            input.addEventListener('change', function() {
                const preview = this.closest('.mb-3')?.querySelector('.selected-files-preview');
                if (!preview) return;

                const files = Array.from(this.files || []);
                if (!files.length) {
                    preview.textContent = '';
                    return;
                }

                const names = files.map(function(f) { return '- ' + f.name; }).join('\n');
                preview.textContent = 'Izabrani dokumenti:\n' + names;
                preview.style.whiteSpace = 'pre-line';
            });
        });
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Autocomplete za pretragu partnera (reuse /partners/search)
        var ponudjacInput = document.querySelector('.ponudjacSearch');
        if (!ponudjacInput) return;

        ponudjacInput.addEventListener('input', function() {
            var term = this.value;
            var input = this;
            if (term.length < 1) { removeDropdown(input); return; }
            fetch('{{ route("partners.search") }}?q=' + encodeURIComponent(term))
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    removeDropdown(input);
                    var dd = document.createElement('div');
                    dd.className = 'autocomplete-dropdown';
                    dd.style.cssText = 'position:absolute;z-index:9999;background:#fff;border:1px solid #ccc;max-height:200px;overflow:auto;width:100%;';
                    data.forEach(function(item) {
                        var opt = document.createElement('div');
                        opt.className = 'autocomplete-item';
                        opt.style.cssText = 'padding:6px 10px;cursor:pointer;';
                        opt.textContent = item.naziv + (item.pib ? ` (${window.partnerPoreznaOznaka(item)}: ${item.pib})` : '');
                        opt.addEventListener('click', function() {
                            input.value = item.naziv;
                            removeDropdown(input);
                        });
                        opt.addEventListener('mouseenter', function() { this.style.backgroundColor = '#f0f0f0'; });
                        opt.addEventListener('mouseleave', function() { this.style.backgroundColor = ''; });
                        dd.appendChild(opt);
                    });
                    input.parentElement.style.position = 'relative';
                    input.parentElement.appendChild(dd);
                });
        });

        document.addEventListener('click', function(e) {
            if (!e.target.closest('.ponudjacSearch')) {
                document.querySelectorAll('.autocomplete-dropdown').forEach(function(d) { d.remove(); });
            }
        });

        function removeDropdown(el) {
            var existing = el.parentElement.querySelector('.autocomplete-dropdown');
            if (existing) existing.remove();
        }
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Autocomplete za kategorije radova (reuse /ajax/*)
        var grupaInput = document.getElementById('grupaRadovaSearchLista');
        var grupaResults = document.getElementById('grupaRadovaResultsLista');
        var grupaHidden = document.getElementById('grupaRadovaIdLista');

        var vrstaInput = document.getElementById('vrstaRadovaSearchLista');
        var vrstaResults = document.getElementById('vrstaRadovaResultsLista');
        var vrstaHidden = document.getElementById('vrstaRadovaIdLista');

        var pozInput = document.getElementById('pozicijaRadovaSearchLista');
        var pozResults = document.getElementById('pozicijaRadovaResultsLista');
        var pozHidden = document.getElementById('pozicijaRadovaIdLista');

        if (!grupaInput || !grupaResults) return;

        var grupaTimeout = null;
        var vrstaTimeout = null;
        var pozTimeout = null;

        function clearDependent() {
            vrstaInput.value = '';
            vrstaHidden.value = '';
            vrstaResults.innerHTML = '';
            vrstaInput.disabled = true;

            pozInput.value = '';
            pozHidden.value = '';
            pozResults.innerHTML = '';
            pozInput.disabled = true;
        }

        grupaInput.addEventListener('input', function() {
            var q = this.value.trim();
            grupaHidden.value = '';
            clearDependent();
            clearTimeout(grupaTimeout);
            grupaResults.innerHTML = '';
            if (q.length < 1) return;

            grupaTimeout = setTimeout(function() {
                fetch('/ajax/search-grupa?q=' + encodeURIComponent(q))
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        grupaResults.innerHTML = '';
                        if (!data || !data.length) {
                            grupaResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                            return;
                        }
                        data.forEach(function(g) {
                            var li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action';
                            li.textContent = (g.sifra ? (g.sifra + ' - ') : '') + g.naziv;
                            li.dataset.id = g.id;
                            li.addEventListener('click', function() {
                                grupaInput.value = li.textContent;
                                grupaHidden.value = String(g.id);
                                grupaResults.innerHTML = '';
                                vrstaInput.disabled = false;
                            });
                            grupaResults.appendChild(li);
                        });
                    });
            }, 250);
        });

        vrstaInput.addEventListener('input', function() {
            var q = this.value.trim();
            vrstaHidden.value = '';
            pozInput.value = '';
            pozHidden.value = '';
            pozResults.innerHTML = '';
            pozInput.disabled = true;
            clearTimeout(vrstaTimeout);
            vrstaResults.innerHTML = '';
            if (!grupaHidden.value || q.length < 1) return;

            var grupaId = grupaHidden.value;
            vrstaTimeout = setTimeout(function() {
                fetch('/ajax/vrste-radova/' + encodeURIComponent(grupaId) + '?q=' + encodeURIComponent(q))
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        vrstaResults.innerHTML = '';
                        if (!data || !data.length) {
                            vrstaResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                            return;
                        }
                        data.forEach(function(v) {
                            var li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action';
                            li.textContent = (v.sifra ? (v.sifra + ' - ') : '') + v.naziv;
                            li.dataset.id = v.id;
                            li.addEventListener('click', function() {
                                vrstaInput.value = li.textContent;
                                vrstaHidden.value = String(v.id);
                                vrstaResults.innerHTML = '';
                                pozInput.disabled = false;
                            });
                            vrstaResults.appendChild(li);
                        });
                    });
            }, 250);
        });

        pozInput.addEventListener('input', function() {
            var q = this.value.trim();
            pozHidden.value = '';
            clearTimeout(pozTimeout);
            pozResults.innerHTML = '';
            if (!vrstaHidden.value || q.length < 1) return;

            var vrstaId = vrstaHidden.value;
            pozTimeout = setTimeout(function() {
                fetch('/ajax/pozicije-radova/' + encodeURIComponent(vrstaId) + '?q=' + encodeURIComponent(q))
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        pozResults.innerHTML = '';
                        if (!data || !data.length) {
                            pozResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                            return;
                        }
                        data.forEach(function(p) {
                            var li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action';
                            li.textContent = (p.sifra ? (p.sifra + ' - ') : '') + p.naziv;
                            li.dataset.id = p.id;
                            li.addEventListener('click', function() {
                                pozInput.value = li.textContent;
                                pozHidden.value = String(p.id);
                                pozResults.innerHTML = '';
                            });
                            pozResults.appendChild(li);
                        });
                    });
            }, 250);
        });

        document.addEventListener('click', function(e) {
            if (!e.target.closest('#grupaRadovaSearchLista')) grupaResults.innerHTML = '';
            if (!e.target.closest('#vrstaRadovaSearchLista')) vrstaResults.innerHTML = '';
            if (!e.target.closest('#pozicijaRadovaSearchLista')) pozResults.innerHTML = '';
        });
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const body = document.getElementById('gmailRepliesBody');
        const context = document.getElementById('gmailRepliesContext');
        const reconnect = document.getElementById('gmailRepliesReconnect');
        const sortButton = document.getElementById('gmailRepliesSort');
        let replyOrder = 'asc';
        let activeRepliesButton = null;

        function updateSortButton() {
            if (!sortButton) return;
            sortButton.innerHTML = replyOrder === 'asc'
                ? '<i class="bi bi-arrow-down"></i> Najstariji prvo'
                : '<i class="bi bi-arrow-up"></i> Najnoviji prvo';
        }

        if (sortButton) {
            sortButton.addEventListener('click', function () {
                replyOrder = replyOrder === 'asc' ? 'desc' : 'asc';
                updateSortButton();
                if (activeRepliesButton) {
                    activeRepliesButton.dispatchEvent(new Event('click'));
                }
            });
        }
        updateSortButton();

        document.querySelectorAll('.js-gmail-replies').forEach(function (button) {
            button.addEventListener('click', async function () {
                if (!body) return;

                activeRepliesButton = this;
                body.innerHTML = '<div class="text-muted">Učitavanje odgovora iz inboxa…</div>';
                if (context) context.textContent = this.dataset.partner || '';
                if (reconnect) reconnect.classList.add('d-none');

                try {
                    const response = await fetch(this.dataset.url, {
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        credentials: 'same-origin'
                    });
                    const data = await response.json();
                    if (!response.ok) {
                        throw Object.assign(new Error(data.message || 'Odgovori nisu dostupni.'), { data: data });
                    }

                    body.innerHTML = '';
                    if (data.viewed_as_admin && data.mailbox_owner) {
                        const note = document.createElement('div');
                        note.className = 'alert alert-secondary py-2 small';
                        note.textContent = 'Pregled cele prepiske iz Gmail sandučeta korisnika koji je poslao upit: ' + data.mailbox_owner + '.';
                        body.appendChild(note);
                    }
                    if (!data.replies || data.replies.length === 0) {
                        const empty = document.createElement('div');
                        empty.className = 'alert alert-info mb-0';
                        empty.textContent = 'Nema pronađenih odgovora u Gmail inboxu za predmet ovog upita.';
                        body.appendChild(empty);
                        return;
                    }

                    const renderedReplies = replyOrder === 'desc'
                        ? data.replies.slice().reverse()
                        : data.replies.slice();
                    const conversationCount = new Set(
                        renderedReplies.map(function (reply) { return reply.conversation_number || 1; })
                    ).size;
                    let currentConversation = null;

                    renderedReplies.forEach(function (reply) {
                        const conversationNumber = reply.conversation_number || 1;
                        if (conversationNumber !== currentConversation) {
                            currentConversation = conversationNumber;
                            const conversationHeading = document.createElement('div');
                            conversationHeading.className = 'd-flex justify-content-between align-items-center mb-2 mt-1';
                            const conversationTitle = document.createElement('h6');
                            conversationTitle.className = 'mb-0 text-primary';
                            conversationTitle.textContent = conversationCount > 1
                                ? 'Prepiska ' + conversationNumber
                                : 'Email prepiska';
                            const conversationMeta = document.createElement('span');
                            conversationMeta.className = 'badge bg-primary';
                            conversationMeta.textContent = (reply.reply_count || 1) + ' odgovor(a)';
                            conversationHeading.append(conversationTitle, conversationMeta);
                            body.appendChild(conversationHeading);
                        }

                        const card = document.createElement('article');
                        card.className = 'card mb-3 border-start border-3 border-primary';

                        const header = document.createElement('div');
                        header.className = 'card-header bg-light d-flex justify-content-between align-items-start gap-2';
                        const senderInfo = document.createElement('div');
                        const from = document.createElement('div');
                        from.className = 'fw-semibold';
                        from.textContent = reply.from || 'Nepoznat pošiljalac';
                        const meta = document.createElement('div');
                        meta.className = 'small text-muted';
                        meta.textContent = [reply.date, reply.subject].filter(Boolean).join(' · ');
                        senderInfo.append(from, meta);
                        const replyBadge = document.createElement('span');
                        replyBadge.className = 'badge bg-secondary flex-shrink-0';
                        replyBadge.textContent = reply.is_outgoing
                            ? 'Poslata poruka'
                            : ('Odgovor ' + (reply.reply_number || 1) + '/' + (reply.reply_count || 1));
                        header.append(senderInfo, replyBadge);
                        card.appendChild(header);

                        if (reply.suggest_offer_update) {
                            const suggestion = document.createElement('div');
                            suggestion.className = 'alert alert-warning rounded-0 border-start-0 border-end-0 mb-0 py-2';

                            const title = document.createElement('div');
                            title.className = 'fw-semibold';
                            title.textContent = 'Predlog: ažurirajte dokument ponude na ovoj stavci.';
                            suggestion.appendChild(title);

                            const reason = document.createElement('div');
                            reason.className = 'small';
                            reason.textContent = reply.suggestion_reason || 'Odgovor izgleda kao pristigla ponuda.';
                            suggestion.appendChild(reason);

                            if (reply.attachments && reply.attachments.length) {
                                const files = document.createElement('div');
                                files.className = 'mt-2';
                                reply.attachments.forEach(function (attachment) {
                                    const row = document.createElement('div');
                                    row.className = 'd-flex flex-wrap align-items-center gap-2 border rounded bg-light p-2 mb-1';
                                    const size = Number(attachment.size || 0);
                                    const sizeLabel = size > 0
                                        ? ' · ' + (size >= 1048576
                                            ? (size / 1048576).toFixed(1) + ' MB'
                                            : Math.max(1, Math.round(size / 1024)) + ' KB')
                                        : '';

                                    const name = document.createElement('span');
                                    name.className = 'small fw-semibold flex-grow-1';
                                    name.textContent = (attachment.name || 'Prilog') + sizeLabel;

                                    const openLink = document.createElement('a');
                                    const params = new URLSearchParams({
                                        message_id: reply.id,
                                        attachment_id: attachment.id,
                                        attachment_name: attachment.name || 'prilog',
                                        attachment_mime: attachment.mime || 'application/octet-stream'
                                    });
                                    openLink.href = button.dataset.attachmentUrl + '?' + params.toString();
                                    openLink.target = '_blank';
                                    openLink.rel = 'noopener';
                                    openLink.className = 'btn btn-sm btn-outline-primary';
                                    openLink.textContent = 'Preuzmi / otvori';

                                    const selectWrap = document.createElement('label');
                                    selectWrap.className = 'form-check mb-0 small';
                                    const select = document.createElement('input');
                                    select.type = 'checkbox';
                                    select.className = 'form-check-input js-gmail-attachment-select';
                                    select.dataset.messageId = reply.id;
                                    select.dataset.attachmentId = attachment.id;
                                    select.dataset.attachmentName = attachment.name || 'prilog';
                                    select.dataset.attachmentMime = attachment.mime || 'application/octet-stream';
                                    const selectText = document.createElement('span');
                                    selectText.className = 'form-check-label';
                                    selectText.textContent = 'Dodaj kao dokument ponude';
                                    selectWrap.append(select, selectText);

                                    row.append(name, openLink, selectWrap);
                                    files.appendChild(row);
                                });
                                suggestion.appendChild(files);

                                const reviewHint = document.createElement('div');
                                reviewHint.className = 'small text-muted mt-1';
                                reviewHint.textContent = 'Checkbox je uvek dostupan. Dokument možete prvo preuzeti i proveriti; na Drive se čuva tek nakon čekiranja i potvrde.';
                                suggestion.appendChild(reviewHint);

                                const destination = document.createElement('div');
                                destination.className = 'small fw-semibold text-primary mt-1';
                                destination.textContent = 'Posle potvrde: ' + (button.dataset.storageDestination || 'odgovarajući Drive folder');
                                suggestion.appendChild(destination);
                            }

                            const actions = document.createElement('div');
                            actions.className = 'd-flex flex-wrap gap-2 mt-2';
                            if (reply.gmail_url) {
                                const gmailLink = document.createElement('a');
                                gmailLink.className = 'btn btn-sm btn-outline-dark';
                                gmailLink.href = reply.gmail_url;
                                gmailLink.target = '_blank';
                                gmailLink.rel = 'noopener';
                                gmailLink.textContent = 'Otvori odgovor u Gmailu';
                                actions.appendChild(gmailLink);
                            }

                            const updateButton = document.createElement('button');
                            updateButton.type = 'button';
                            updateButton.className = 'btn btn-sm btn-warning';
                            updateButton.textContent = reply.attachments && reply.attachments.length
                                ? 'Dodaj označene dokumente'
                                : 'Dodaj / ažuriraj dokument ponude';
                            updateButton.addEventListener('click', async function () {
                                const selected = Array.from(
                                    suggestion.querySelectorAll('.js-gmail-attachment-select:checked')
                                ).map(function (checkbox) {
                                    return {
                                        message_id: checkbox.dataset.messageId,
                                        attachment_id: checkbox.dataset.attachmentId,
                                        name: checkbox.dataset.attachmentName,
                                        mime: checkbox.dataset.attachmentMime
                                    };
                                });

                                if (reply.attachments && reply.attachments.length) {
                                    if (!selected.length) {
                                        alert('Označite prilog koji želite da dodate.');
                                        return;
                                    }

                                    updateButton.disabled = true;
                                    updateButton.textContent = 'Čuvanje na Drive…';
                                    try {
                                        const importResponse = await fetch(button.dataset.importUrl, {
                                            method: 'POST',
                                            headers: {
                                                'Accept': 'application/json',
                                                'Content-Type': 'application/json',
                                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                                                'X-Requested-With': 'XMLHttpRequest'
                                            },
                                            credentials: 'same-origin',
                                            body: JSON.stringify({ attachments: selected })
                                        });
                                        const importData = await importResponse.json();
                                        if (!importResponse.ok) {
                                            throw new Error(importData.message || 'Dokument nije sačuvan.');
                                        }
                                        updateButton.className = 'btn btn-sm btn-success';
                                        updateButton.textContent = importData.message || 'Dokument je sačuvan';
                                        setTimeout(function () { window.location.reload(); }, 1000);
                                    } catch (importError) {
                                        updateButton.disabled = false;
                                        updateButton.textContent = 'Dodaj označene dokumente';
                                        alert(importError.message || 'Dokument nije sačuvan.');
                                    }
                                    return;
                                }

                                const uploadButton = document.querySelector(
                                    '.js-upload-ponuda-btn[data-id="' + String(button.dataset.ponudaId || '') + '"]'
                                );
                                const modalElement = document.getElementById('gmailRepliesModal');
                                if (modalElement && typeof bootstrap !== 'undefined') {
                                    const modal = bootstrap.Modal.getInstance(modalElement);
                                    if (modal) modal.hide();
                                }
                                if (uploadButton) {
                                    setTimeout(function () { uploadButton.click(); }, 250);
                                }
                            });
                            actions.appendChild(updateButton);
                            suggestion.appendChild(actions);
                            card.appendChild(suggestion);
                        }

                        const cardBody = document.createElement('pre');
                        cardBody.className = 'card-body mb-0';
                        cardBody.style.whiteSpace = 'pre-wrap';
                        cardBody.style.fontFamily = '"Segoe UI", Tahoma, Arial, sans-serif';
                        cardBody.style.fontSize = '14px';
                        cardBody.textContent = reply.body || '(poruka bez tekstualnog sadržaja)';

                        card.appendChild(cardBody);
                        body.appendChild(card);
                    });
                } catch (error) {
                    body.innerHTML = '';
                    const alert = document.createElement('div');
                    alert.className = 'alert alert-warning mb-0';
                    alert.textContent = error.message || 'Odgovori nisu dostupni.';
                    body.appendChild(alert);
                    if (reconnect && error.data && error.data.reconnect_url) {
                        reconnect.href = error.data.reconnect_url;
                        reconnect.classList.remove('d-none');
                    }
                }
            });
        });
    });
</script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const id = new URLSearchParams(window.location.search).get('odgovor');
        if (!id) return;
        const row = document.getElementById('ponuda-red-' + id);
        if (!row) return;
        row.classList.add('table-warning');
        row.scrollIntoView({ block: 'center' });
        const button = row.querySelector('.js-gmail-replies, .js-manual-reply');
        if (button) {
            setTimeout(function () { button.click(); }, 0);
        }
    });
</script>
<style>
    .ponuda-lista-scroll {
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
    }
    .ponuda-lista-scroll th,
    .ponuda-lista-scroll td {
        padding: 0.35rem !important;
        white-space: normal;
        min-width: 7rem;
        max-width: 14rem;
        vertical-align: middle;
    }
    /* Keep row actions on screen; the page clips horizontal overflow. */
    .ponuda-lista-scroll th:last-child,
    .ponuda-lista-scroll td:last-child {
        position: sticky;
        right: 0;
        z-index: 2;
        min-width: 12rem;
        max-width: 14rem;
        background: #fff;
        box-shadow: -6px 0 8px rgba(0, 0, 0, 0.06);
    }
    .ponuda-lista-scroll thead th:last-child {
        z-index: 3;
        background: #212529;
    }
    .ponuda-lista-scroll td:last-child .btn {
        margin: 0 0.15rem 0.15rem 0;
    }
</style>
@endsection