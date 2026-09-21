@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h5 class="mb-1">Imenik kontakata podizvođača</h5>
            <p class="text-muted small mb-0">{{ $project->name ?? '' }}</p>
        </div>
        <a href="{{ route('projects.communication-plan', $project) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-people me-1"></i> Matrica komunikacije
        </a>
    </div>

    <div class="card mb-4">
        <div class="card-header bg-light">
            <strong>Kontakti firmi ugovorenih ili dodeljenih na planu podugovaranja</strong>
        </div>
        <div class="card-body">
            <div class="mb-3">
                <label class="form-label small text-muted mb-1" for="js-podizvodjac-filter">Pretraga (firma, ime, e-mail, telefon, pozicija)</label>
                <input type="search"
                       class="form-control form-control-sm"
                       id="js-podizvodjac-filter"
                       placeholder="Filtriraj imenik…"
                       autocomplete="off">
            </div>

            <div class="table-responsive">
                <table class="table align-middle" id="js-podizvodjac-table">
                    <thead>
                        <tr>
                            <th>Firma</th>
                            <th>Kontakt</th>
                            <th>Pozicija</th>
                            <th>Email</th>
                            <th>Telefon</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($partners as $partner)
                            @php
                                $kontakti = $partner->kontakti;
                                $rows = $kontakti->isNotEmpty() ? $kontakti : collect([null]);
                            @endphp
                            @foreach($rows as $kontakt)
                                @php
                                    $search = mb_strtolower(trim(implode(' ', array_filter([
                                        $partner->naziv,
                                        $partner->email,
                                        $kontakt?->punoIme(),
                                        $kontakt?->email,
                                        $kontakt?->telefon,
                                        $kontakt?->pozicija,
                                    ]))));
                                @endphp
                                <tr data-search="{{ $search }}">
                                    <td>
                                        @if($loop->first)
                                            <strong>{{ $partner->naziv }}</strong>
                                            @if($partner->email)
                                                <div class="small text-muted">{{ $partner->email }}</div>
                                            @endif
                                        @endif
                                    </td>
                                    <td>
                                        @if($kontakt)
                                            {{ $kontakt->punoIme() }}
                                            @if($kontakt->inactive)
                                                <span class="badge text-bg-secondary ms-1">nije aktivan</span>
                                            @endif
                                        @else
                                            <span class="text-muted">Nema unetih kontakata</span>
                                        @endif
                                    </td>
                                    <td>{{ $kontakt?->pozicija ?: '—' }}</td>
                                    <td>
                                        @if($kontakt?->email)
                                            <a href="mailto:{{ $kontakt->email }}">{{ $kontakt->email }}</a>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        @if($kontakt?->telefon)
                                            <a href="tel:{{ $kontakt->telefon }}">{{ $kontakt->telefon }}</a>
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">
                                    Nema podizvođača sa plana podugovaranja ili ugovora za ovaj projekat.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('js-podizvodjac-filter');
    const table = document.getElementById('js-podizvodjac-table');
    if (!input || !table) return;

    input.addEventListener('input', function () {
        const q = (input.value || '').trim().toLowerCase();
        table.querySelectorAll('tbody tr[data-search]').forEach(function (tr) {
            const hay = tr.getAttribute('data-search') || '';
            tr.hidden = q !== '' && !hay.includes(q);
        });
    });
});
</script>
@endpush
@endsection
