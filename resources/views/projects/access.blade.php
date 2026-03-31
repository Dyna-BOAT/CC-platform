@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <div class="row mb-4">
        <div class="col-md-12">
            <div class="d-flex justify-content-between align-items-center">
                <h4>🔐 Upravljanje pristupom - {{ $project->name }}</h4>
                <a href="{{ route('projects.show', $project) }}" class="btn btn-secondary">← Nazad na projekat</a>
            </div>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <!-- Dodaj korisnika -->
    <div class="card mb-4">
        <div class="card-header bg-primary text-white">
            <h5 class="mb-0">➕ Dodaj korisnika na Google Drive</h5>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('projects.access.add', $project) }}">
                @csrf
                <div class="row">
                    <div class="col-md-6">
                        <label for="email" class="form-label">Email adresa korisnika</label>
                        <input type="email" 
                               class="form-control" 
                               id="email" 
                               name="email" 
                               placeholder="korisnik@example.com" 
                               required>
                        <small class="text-muted">Unesite Google email adresu korisnika koji treba pristup</small>
                    </div>
                    <div class="col-md-4">
                        <label for="role" class="form-label">Nivo pristupa</label>
                        <select class="form-select" id="role" name="role" required>
                            <option value="reader">📖 Reader (Samo čitanje)</option>
                            <option value="commenter">💬 Commenter (Komentarisanje)</option>
                            <option value="writer">✏️ Writer (Pisanje/Brisanje)</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">Dodaj</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Lista korisnika sa pristupom -->
    <div class="card">
        <div class="card-header bg-info text-white">
            <h5 class="mb-0">👥 Korisnici sa pristupom</h5>
        </div>
        <div class="card-body">
            @if(count($permissions) > 0)
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Email</th>
                                <th>Tip</th>
                                <th>Nivo pristupa</th>
                                <th>Akcije</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($permissions as $permission)
                                <tr>
                                    <td>
                                        @if($permission->getEmailAddress())
                                            {{ $permission->getEmailAddress() }}
                                        @else
                                            <em class="text-muted">{{ $permission->getType() === 'anyone' ? 'Svako sa linkom' : 'N/A' }}</em>
                                        @endif
                                    </td>
                                    <td>
                                        @if($permission->getType() === 'user')
                                            👤 Korisnik
                                        @elseif($permission->getType() === 'group')
                                            👥 Grupa
                                        @elseif($permission->getType() === 'domain')
                                            🏢 Domen
                                        @elseif($permission->getType() === 'anyone')
                                            🌐 Svi sa linkom
                                        @else
                                            {{ $permission->getType() }}
                                        @endif
                                    </td>
                                    <td>
                                        @if($permission->getRole() === 'owner')
                                            <span class="badge bg-danger">👑 Vlasnik</span>
                                        @elseif($permission->getRole() === 'writer')
                                            <span class="badge bg-warning">✏️ Writer</span>
                                        @elseif($permission->getRole() === 'commenter')
                                            <span class="badge bg-info">💬 Commenter</span>
                                        @elseif($permission->getRole() === 'reader')
                                            <span class="badge bg-success">📖 Reader</span>
                                        @else
                                            {{ $permission->getRole() }}
                                        @endif
                                    </td>
                                    <td>
                                        @if($permission->getRole() !== 'owner' && $permission->getType() === 'user')
                                            <form method="POST" 
                                                  action="{{ route('projects.access.remove', $project) }}" 
                                                  style="display: inline;"
                                                  onsubmit="return confirm('Da li ste sigurni da želite da uklonite ovog korisnika?')">
                                                @csrf
                                                @method('DELETE')
                                                <input type="hidden" name="permission_id" value="{{ $permission->getId() }}">
                                                <button type="submit" class="btn btn-sm btn-danger">🗑️ Ukloni</button>
                                            </form>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-muted">Nema korisnika sa pristupom.</p>
            @endif
        </div>
    </div>

    <!-- Napomena -->
    <div class="alert alert-info mt-4">
        <strong>ℹ️ Napomena:</strong>
        <ul class="mb-0">
            <li>Kada dodate korisnika ovde, on će dobiti pristup celom Google Drive folderu projekta</li>
            <li>Korisnik će moći da otvori fajlove direktno iz aplikacije bez dodatnog zahteva za pristup</li>
            <li><strong>Reader</strong> - Može samo da gleda fajlove</li>
            <li><strong>Commenter</strong> - Može da komentariše fajlove</li>
            <li><strong>Writer</strong> - Može da uploaduje, briše i menja fajlove</li>
        </ul>
    </div>
</div>
@endsection
