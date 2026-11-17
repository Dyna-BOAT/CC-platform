@extends('layouts.app')
@include('layouts.navigation')
@section('content')
@php
    $canManage = $canManage ?? \App\Support\UserRoleAccess::canManage(auth()->user());
    $canView = \App\Support\UserRoleAccess::canView(auth()->user());
@endphp
<div class="container-fluid px-3 px-lg-4 users-page">
    <h1>Korisnici i role</h1>
@if($canView)
    @if(!$canManage)
    <div class="alert alert-info">
        <i class="bi bi-eye"></i> Pregled samo za čitanje. Za izmene rola i office-a obratite se superadminu.
    </div>
    @endif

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

    @if($canManage)
    <!-- Section for creating new role -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0"><i class="bi bi-plus-circle"></i> Kreiraj novu rolu</h5>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.roles.create') }}" class="row g-3">
                @csrf
                <div class="col-md-8">
                    <label for="role_name" class="form-label">Naziv nove role</label>
                    <input type="text" name="role_name" id="role_name" class="form-control" 
                           placeholder="npr. Rukovodilac projekta" required>
                    @error('role_name')
                        <div class="text-danger small mt-1">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-plus-lg"></i> Kreiraj rolu
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    <!-- Existing roles list -->
    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0"><i class="bi bi-shield-check"></i> Postojeće role</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered">
                    <thead class="table-light">
                        <tr>
                            <th>Naziv role</th>
                            <th>Osobe u ulozi</th>
                            @if($canManage)
                            <th class="text-end">Akcija</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($roles as $role)
                        <tr>
                            <td><strong>{{ $role->name }}</strong></td>
                            <td>
                                @if($role->users->isEmpty())
                                    <span class="text-muted">Nema korisnika</span>
                                @else
                                    <div class="small text-muted mb-1">{{ $role->users->count() }} {{ $role->users->count() === 1 ? 'korisnik' : 'korisnika' }}</div>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach($role->users as $roleUser)
                                            <span class="badge bg-light text-dark border" title="{{ $roleUser->email }}">{{ $roleUser->name }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            @if($canManage)
                            <td class="text-end">
                                @if($role->name !== 'superadmin')
                                <button type="button" class="btn btn-sm btn-outline-primary" 
                                        data-bs-toggle="modal" data-bs-target="#editRoleModal{{ $role->id }}">
                                    <i class="bi bi-pencil"></i> Izmeni
                                </button>
                                <form method="POST" action="{{ route('admin.roles.delete', $role) }}" 
                                      style="display:inline;" 
                                      onsubmit="return confirm('Da li ste sigurni da želite da obrišete rolu {{ $role->name }}?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-trash"></i> Obriši
                                    </button>
                                </form>
                                @else
                                <span class="badge bg-warning text-dark">Zaštićena rola</span>
                                @endif
                            </td>
                            @endif
                        </tr>

                        @if($canManage && $role->name !== 'superadmin')
                        <!-- Edit Role Modal -->
                        <div class="modal fade" id="editRoleModal{{ $role->id }}" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <form method="POST" action="{{ route('admin.roles.update', $role) }}">
                                        @csrf
                                        @method('PUT')
                                        <div class="modal-header bg-primary text-white">
                                            <h5 class="modal-title">Izmeni rolu: {{ $role->name }}</h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label for="role_name_{{ $role->id }}" class="form-label">Novi naziv role</label>
                                                <input type="text" name="role_name" id="role_name_{{ $role->id }}" 
                                                       class="form-control" value="{{ $role->name }}" required>
                                            </div>
                                            <div class="alert alert-info mb-0">
                                                <i class="bi bi-info-circle"></i>
                                                @if($role->users->isEmpty())
                                                    Nijedan korisnik nema ovu rolu.
                                                @else
                                                    Korisnici: {{ $role->users->pluck('name')->join(', ') }}
                                                @endif
                                            </div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Odustani</button>
                                            <button type="submit" class="btn btn-primary">
                                                <i class="bi bi-save"></i> Sačuvaj izmene
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Users and their roles -->
    <div class="card shadow-sm">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0"><i class="bi bi-people"></i> {{ $canManage ? 'Dodela rola korisnicima' : 'Korisnici i njihove role' }}</h5>
        </div>
        <div class="card-body">
            <style>
                .users-assign-table { font-size: 0.78rem; }
                .users-assign-table th,
                .users-assign-table td { vertical-align: top; }
                .users-assign-table .col-role {
                    width: 36rem;
                    min-width: 36rem;
                    font-size: 0.95rem;
                }
                .users-assign-table .col-role select[multiple] {
                    width: 36rem;
                    min-width: 36rem;
                    max-width: none;
                    min-height: 12rem;
                    font-size: 0.95rem;
                }
                .users-page .table-responsive { overflow-x: auto; }
            </style>
            <div class="table-responsive">
            <table class="table table-hover users-assign-table">
                <thead class="table-light">
                    <tr>
                        <th>Ime</th>
                        <th>Email</th>
                        <th>Telefon</th>
                        <th>Gmail</th>
                        <th>Status</th>
                        <th>Office</th>
                        <th>Sektor</th>
                        <th class="col-role">Role</th>
                        @if($canManage)
                        <th>Akcija</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($users as $user)
                    <tr class="{{ $user->isActive() ? '' : 'table-secondary' }}">
                        @if($canManage)
                        <form method="POST" action="{{ route('admin.users.updateRoles', $user) }}">
                            @csrf
                        @endif
                            <td>
                                {{ $user->name }}
                                @if(!$user->isActive())
                                    <span class="badge bg-danger ms-1">Neaktivan</span>
                                @endif
                            </td>
                            <td>{{ $user->email }}</td>
                            <td>{{ trim((string) ($user->signature_phone ?? '')) !== '' ? $user->signature_phone : '—' }}</td>
                            <td>
                                @if($user->hasGmailConnected())
                                    <span class="badge bg-success" title="Korisnik može da šalje upite/mailove iz aplikacije">
                                        <i class="bi bi-check-circle"></i> Povezan
                                    </span>
                                    <small class="text-muted d-block">
                                        Refresh token: da ({{ $user->gmailTokenLength() }} znakova)
                                    </small>
                                    @php
                                        $gmailAccess = $user->gmailAccessTokenStatus();
                                    @endphp
                                    <span class="badge {{ $gmailAccess['badge_classes'] }} mt-1">
                                        Access token: {{ $gmailAccess['label'] }}
                                    </span>
                                    @if(filled($gmailAccess['detail']))
                                        <small class="text-muted d-block">{{ $gmailAccess['detail'] }}</small>
                                    @endif
                                @else
                                    <span class="badge bg-danger" title="Korisnik ne može da šalje mailove dok ne poveže Gmail u svom profilu">
                                        <i class="bi bi-x-circle"></i> Nije povezan
                                    </span>
                                    <small class="text-danger d-block">Refresh token: ne</small>
                                    <span class="badge bg-secondary mt-1">Access token: —</span>
                                @endif
                            </td>
                            <td>
                                @if($canManage)
                                    @if($user->id === auth()->id() || $user->hasRole('superadmin'))
                                        <span class="badge bg-success">Aktivan</span>
                                        <small class="text-muted d-block">Zaštićen nalog</small>
                                    @else
                                        <input type="hidden" name="is_active" value="0">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox"
                                                   id="is_active_{{ $user->id }}" name="is_active" value="1"
                                                   {{ $user->isActive() ? 'checked' : '' }}>
                                            <label class="form-check-label" for="is_active_{{ $user->id }}">
                                                Aktivan u firmi
                                            </label>
                                        </div>
                                        <small class="text-muted">Isključeno = nema prijave emailom</small>
                                    @endif
                                @else
                                    @if($user->isActive())
                                        <span class="badge bg-success">Aktivan</span>
                                    @else
                                        <span class="badge bg-danger">Nije u firmi</span>
                                    @endif
                                @endif
                            </td>
                            <td>
                                @if($canManage)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="office_srbija_{{ $user->id }}" name="office_srbija" value="1" {{ $user->office_srbija ? 'checked' : '' }}>
                                    <label class="form-check-label" for="office_srbija_{{ $user->id }}">Srbija</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="office_hrvatska_{{ $user->id }}" name="office_hrvatska" value="1" {{ $user->office_hrvatska ? 'checked' : '' }}>
                                    <label class="form-check-label" for="office_hrvatska_{{ $user->id }}">Hrvatska</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="office_makedonija_{{ $user->id }}" name="office_makedonija" value="1" {{ $user->office_makedonija ? 'checked' : '' }}>
                                    <label class="form-check-label" for="office_makedonija_{{ $user->id }}">Makedonija</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="office_crna_gora_{{ $user->id }}" name="office_crna_gora" value="1" {{ $user->office_crna_gora ? 'checked' : '' }}>
                                    <label class="form-check-label" for="office_crna_gora_{{ $user->id }}">Crna Gora</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="office_sm_net_{{ $user->id }}" name="office_sm_net" value="1" {{ $user->office_sm_net ? 'checked' : '' }}>
                                    <label class="form-check-label" for="office_sm_net_{{ $user->id }}">SM Net</label>
                                </div>
                                @else
                                @php
                                    $offices = array_filter([
                                        $user->office_srbija ? 'Srbija' : null,
                                        $user->office_hrvatska ? 'Hrvatska' : null,
                                        $user->office_makedonija ? 'Makedonija' : null,
                                        $user->office_crna_gora ? 'Crna Gora' : null,
                                        $user->office_sm_net ? 'SM Net' : null,
                                    ]);
                                @endphp
                                @if(empty($offices))
                                    <span class="text-muted">—</span>
                                @else
                                    @foreach($offices as $office)
                                        <span class="badge bg-light text-dark border me-1">{{ $office }}</span>
                                    @endforeach
                                @endif
                                @endif
                            </td>
                            <td>
                                @if($canManage)
                                @php
                                    $userIsRspTp = $user->hasAnyRole(\App\Support\TenderSektori::RSP_TP_ROLE_NAMES);
                                    $sektorOptions = \App\Models\Tender::SEKTORI;
                                @endphp
                                <select name="sektor" class="form-select form-select-sm @if($userIsRspTp && !\App\Support\TenderSektori::isConcreteUserSektor($user->sektor)) border-warning @endif" @if($userIsRspTp) required @endif>
                                    <option value="">— Izaberite sektor —</option>
                                    @foreach($sektorOptions as $sektorOpt)
                                    <option value="{{ $sektorOpt }}" @selected(\App\Support\TenderSektori::canonical($user->sektor) === $sektorOpt)>{{ $sektorOpt }}</option>
                                    @endforeach
                                </select>
                                <small class="text-muted">
                                    @if($userIsRspTp)
                                        <span class="text-warning">Obavezno</span> za rukovodioca TP (filter tendera po sektoru).
                                    @else
                                        Opciono; za RSP TP postaje obavezno pri dodeli uloge.
                                    @endif
                                </small>
                                @else
                                {{ $user->sektor ?: '—' }}
                                @endif
                            </td>
                            <td class="col-role">
                                @if($canManage)
                                <select name="roles[]" multiple class="form-select" size="8">
                                    @foreach($roles as $role)
                                    <option value="{{ $role->name }}" @if($user->hasRole($role->name)) selected @endif>
                                        {{ $role->name }}
                                    </option>
                                    @endforeach
                                </select>
                                <small class="text-muted">Prvo izaberite office, zatim role (Ctrl za višestruki izbor).</small>
                                @else
                                @if($user->roles->isEmpty())
                                    <span class="text-muted">—</span>
                                @else
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach($user->roles as $userRole)
                                            <span class="badge bg-primary">{{ $userRole->name }}</span>
                                        @endforeach
                                    </div>
                                @endif
                                @endif
                            </td>
                            @if($canManage)
                            <td>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="bi bi-save"></i> Sačuvaj
                                </button>
                                @if($user->id !== auth()->id() && !$user->hasRole('superadmin'))
                                    <button type="submit"
                                            class="btn btn-outline-danger btn-sm mt-1"
                                            form="delete-user-{{ $user->id }}">
                                        <i class="bi bi-trash"></i> Obriši
                                    </button>
                                @endif
                            </td>
                        </form>
                        @endif
                    </tr>
                    @endforeach
                </tbody>
            </table>
            </div>
            @if($canManage)
                @foreach($users as $user)
                    @if($user->id !== auth()->id() && !$user->hasRole('superadmin'))
                        <form id="delete-user-{{ $user->id }}" method="POST" action="{{ route('admin.users.destroy', $user) }}" class="d-none" onsubmit="return confirm(@json('Obrisati nalog '.$user->email.'? Nalog se ne može vratiti.'));">
                            @csrf
                            @method('DELETE')
                        </form>
                    @endif
                @endforeach
            @endif
        </div>
    </div>
</div>
@else
<div class="container">
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle"></i> Nemate pristup ovoj stranici.
    </div>
</div>
@endif
@endsection
