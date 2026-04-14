@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4" style="background-color:whitesmoke; padding:20px; border-radius:10px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="fw-bold mb-1">Uparivanje obaveštenja i korisnika</h3>
            <div class="text-muted small">
                Ako izabereš korisnike za tip obaveštenja, samo oni će dobijati taj tip (ostali ne).
            </div>
        </div>
    </div>

    @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
    <div class="alert alert-danger">
        @foreach($errors->all() as $e)
        <div>{{ $e }}</div>
        @endforeach
    </div>
    @endif

    <form method="GET" action="{{ route('admin.notifications.subscriptions') }}" class="row g-2 align-items-end mb-3">
        <div class="col-12 col-md-8">
            <label class="form-label small text-muted mb-1">Tip obaveštenja</label>
            <select name="type" class="form-select">
                @foreach($notificationTypes as $t)
                <option value="{{ $t }}" {{ $selectedType === $t ? 'selected' : '' }}>
                    {{ class_basename($t) }}
                </option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-4 d-grid">
            <button class="btn btn-outline-primary" type="submit">Učitaj</button>
        </div>
    </form>

    <form method="POST" action="{{ route('admin.notifications.subscriptions.update') }}">
        @csrf
        <input type="hidden" name="notification_type" value="{{ $selectedType }}">

        <div class="d-flex justify-content-between align-items-center mb-2">
            <div class="fw-semibold">
                Korisnici ({{ $users->count() }})
            </div>
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-dark" onclick="toggleAll(true)">Označi sve</button>
                <button type="button" class="btn btn-sm btn-outline-dark" onclick="toggleAll(false)">Poništi sve</button>
                <button type="submit" class="btn btn-sm btn-primary">Sačuvaj</button>
            </div>
        </div>

        <div class="table-responsive bg-white rounded shadow-sm">
            <table class="table table-sm table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th style="width: 60px;">Uključi</th>
                        <th>Korisnik</th>
                        <th>Email</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($users as $u)
                    @php $checked = (bool)($subscriptions[$u->id] ?? false); @endphp
                    <tr>
                        <td>
                            <input class="form-check-input js-sub" type="checkbox" name="users[]"
                                value="{{ $u->id }}" {{ $checked ? 'checked' : '' }}>
                        </td>
                        <td class="fw-semibold">{{ $u->name }}</td>
                        <td class="text-muted">{{ $u->email }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </form>
</div>

<script>
    function toggleAll(on) {
        document.querySelectorAll('.js-sub').forEach(cb => cb.checked = !!on);
    }
</script>
@endsection

