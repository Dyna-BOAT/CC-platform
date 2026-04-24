@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="mb-0">✉️ Komunikacija — {{ $project->name }}</h3>
            <div class="text-muted small">
                Slanje e-mailova osobama iz matrice komunikacije + evidencija (RFI/RFC/MS/MTS/TRM).
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('projects.communication-plan', $project) }}" class="btn btn-outline-secondary btn-sm">💬 Matrica</a>
            <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">← Nazad</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning">{{ session('warning') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card mb-4">
        <div class="card-header bg-light">
            <strong>Nova poruka</strong>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('projects.communication.mail.send', $project) }}" enctype="multipart/form-data">
                @csrf

                <div class="row g-3">
                    <div class="col-12">
                        <label class="form-label fw-semibold">Primaoci (iz matrice komunikacije)</label>
                        <div class="border rounded p-2" style="max-height: 240px; overflow:auto;">
                            <div class="row g-2">
                                @foreach(($matrixPeople ?? []) as $p)
                                    <div class="col-12 col-md-6">
                                        <div class="d-flex gap-2 align-items-start">
                                            <div class="d-flex flex-column gap-1">
                                                <label class="form-check mb-0 small">
                                                    <input class="form-check-input js-to" type="checkbox" name="to_recipients[]" value="{{ $p->id }}">
                                                    <span class="form-check-label">To</span>
                                                </label>
                                                <label class="form-check mb-0 small">
                                                    <input class="form-check-input js-cc" type="checkbox" name="cc_recipients[]" value="{{ $p->id }}">
                                                    <span class="form-check-label">CC</span>
                                                </label>
                                            </div>
                                            <div>
                                                <div class="fw-semibold">
                                                    {{ $p->name ?? '—' }}
                                                    @if($p->inactive)
                                                        <span class="badge text-bg-secondary ms-1">nije više na projektu</span>
                                                    @endif
                                                </div>
                                                <div class="small text-muted">{{ $p->position ?? '—' }} • {{ $p->email ?? 'bez email-a' }}</div>
                                                <div class="small text-muted">{{ $p->company_name ?? '' }} • {{ $p->contributor_role ?? '' }}</div>
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="small text-muted mt-1">Napomena: ako osoba nema email, neće dobiti poruku.</div>
                    </div>

                    <div class="col-12 col-lg-6">
                        <label class="form-label fw-semibold">Predmet</label>
                        <input type="text" class="form-control" name="subject" value="{{ old('subject', 'Komunikacija — ' . $project->name) }}" required>
                    </div>

                    <div class="col-12 col-lg-6">
                        <label class="form-label fw-semibold">Evidencija (lista)</label>
                        <div class="d-flex flex-wrap gap-3">
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_rfi" value="1" @checked(old('log_rfi'))>
                                <span class="form-check-label">RFI</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_rfc" value="1" @checked(old('log_rfc'))>
                                <span class="form-check-label">RFC</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_ms" value="1" @checked(old('log_ms'))>
                                <span class="form-check-label">MS</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_mts" value="1" @checked(old('log_mts'))>
                                <span class="form-check-label">MTS</span>
                            </label>
                            <label class="form-check">
                                <input class="form-check-input" type="checkbox" name="log_trm" value="1" @checked(old('log_trm'))>
                                <span class="form-check-label">TRM</span>
                            </label>
                        </div>
                        <div class="small text-muted mt-1">Ako ništa ne čekiraš, poruka se upisuje u RFI.</div>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Tekst poruke</label>
                        <textarea name="body" class="form-control" rows="6" required>{{ old('body') }}</textarea>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">Prilozi</label>
                        <input type="file" class="form-control" name="attachments[]" multiple>
                        <div class="small text-muted mt-1">Maks 20MB po fajlu.</div>
                    </div>

                    <div class="col-12 text-end">
                        <button class="btn btn-primary">Pošalji</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @php
        $tabs = [
            ['key' => 'rfi', 'label' => 'RFI', 'rows' => $rfi ?? collect()],
            ['key' => 'rfc', 'label' => 'RFC', 'rows' => $rfc ?? collect()],
            ['key' => 'ms',  'label' => 'MS',  'rows' => $ms ?? collect()],
            ['key' => 'mts', 'label' => 'MTS', 'rows' => $mts ?? collect()],
            ['key' => 'trm', 'label' => 'TRM', 'rows' => $trm ?? collect()],
        ];
    @endphp

    <div class="card">
        <div class="card-header bg-light">
            <strong>Liste (poslato)</strong>
        </div>
        <div class="card-body">
            <ul class="nav nav-tabs" role="tablist">
                @foreach($tabs as $t)
                    <li class="nav-item" role="presentation">
                        <button class="nav-link @if($loop->first) active @endif"
                                data-bs-toggle="tab"
                                data-bs-target="#tab-{{ $t['key'] }}"
                                type="button" role="tab">
                            {{ $t['label'] }} ({{ count($t['rows']) }})
                        </button>
                    </li>
                @endforeach
            </ul>
            <div class="tab-content pt-3">
                @foreach($tabs as $t)
                    <div class="tab-pane fade @if($loop->first) show active @endif" id="tab-{{ $t['key'] }}" role="tabpanel">
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th>Datum</th>
                                        <th>Poslao</th>
                                        <th>Kome</th>
                                        <th>Pozicija</th>
                                        <th>Predmet</th>
                                        <th>Tekst</th>
                                        <th>Prilozi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($t['rows'] as $row)
                                        <tr>
                                            <td>{{ optional($row->created_at)->format('d.m.Y H:i') }}</td>
                                            <td>#{{ $row->sent_by }}</td>
                                            <td>{{ $row->to_name ?? '' }}<div class="small text-muted">{{ $row->to_email }}</div></td>
                                            <td>{{ $row->to_position ?? '—' }}</td>
                                            <td>{{ $row->subject }}</td>
                                            <td style="min-width:260px; max-width:420px;">
                                                <div class="small" style="white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit(strip_tags($row->body), 600) }}</div>
                                            </td>
                                            <td style="min-width:180px;">
                                                @if(($row->attachments ?? collect())->count() > 0)
                                                    <ul class="mb-0 ps-3 small">
                                                        @foreach($row->attachments as $a)
                                                            <li>
                                                                @if($a->url)
                                                                    <a href="{{ $a->url }}" target="_blank">{{ $a->original_name }}</a>
                                                                @else
                                                                    {{ $a->original_name }}
                                                                @endif
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                @else
                                                    <span class="text-muted small">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="text-muted">Nema poruka.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function(){
    // Prevent selecting same person as To and CC
    document.querySelectorAll('.js-to').forEach(el => {
        el.addEventListener('change', function(){
            if (!this.checked) return;
            const id = this.value;
            const cc = document.querySelector('.js-cc[value="' + id + '"]');
            if (cc) cc.checked = false;
        });
    });
    document.querySelectorAll('.js-cc').forEach(el => {
        el.addEventListener('change', function(){
            if (!this.checked) return;
            const id = this.value;
            const to = document.querySelector('.js-to[value="' + id + '"]');
            if (to) to.checked = false;
        });
    });
});
</script>
@endpush

