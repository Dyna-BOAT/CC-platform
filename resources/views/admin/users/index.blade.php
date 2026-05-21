@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container">
    <h1>Korisnici i role</h1>
@if(auth()->user()->hasRole('superadmin'))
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
                            <th class="text-end">Akcija</th>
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
                        </tr>

                        <!-- Edit Role Modal -->
                        @if($role->name !== 'superadmin')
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
            <h5 class="mb-0"><i class="bi bi-people"></i> Dodela rola korisnicima</h5>
        </div>
        <div class="card-body">
            <table class="table table-hover">
                <thead class="table-light">
                    <tr>
                        <th>Ime</th>
                        <th>Email</th>
                        <th>Office</th>
                        <th>Sektor</th>
                        <th>Role</th>
                        <th>Akcija</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($users as $user)
                    <tr>
                        <form method="POST" action="{{ route('admin.users.updateRoles', $user) }}">
                            @csrf
                            <td>{{ $user->name }}</td>
                            <td>{{ $user->email }}</td>
                            <td>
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
                            </td>
                            <td>
                                <select name="sektor" class="form-select form-select-sm">
                                    <option value="">— Nije postavljen —</option>
                                    @foreach(\App\Models\Tender::SEKTORI as $sektor)
                                    <option value="{{ $sektor }}" @if(($user->sektor ?? '') === $sektor) selected @endif>{{ $sektor }}</option>
                                    @endforeach
                                </select>
                                <small class="text-muted">"Tehnicka priprema" znači da vidi sve sektore.</small>
                            </td>
                            <td>
                                <select name="roles[]" multiple class="form-control" size="3">
                                    @foreach($roles as $role)
                                    <option value="{{ $role->name }}" @if($user->hasRole($role->name)) selected @endif>
                                        {{ $role->name }}
                                    </option>
                                    @endforeach
                                </select>
                                <small class="text-muted">Prvo izaberite office, zatim role (Ctrl za višestruki izbor).</small>
                            </td>
                            <td>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="bi bi-save"></i> Sačuvaj
                                </button>
                            </td>
                        </form>
                    </tr>
                    @endforeach
                </tbody>
            </table>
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