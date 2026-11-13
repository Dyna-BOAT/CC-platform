@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h5 class="mb-1">Komunikacija — {{ $tender->name }}</h5>
            <p class="text-muted small mb-0">Isti modul kao na projektu. Primaoca dodajete iz kontakta poslovnog partnera, pa šaljete poruku ispod.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($project)
                <a href="{{ route('projects.communication.mail', $project) }}" class="btn btn-outline-primary btn-sm">Evidencija na projektu</a>
                <a href="{{ route('projects.communication-plan', $project) }}" class="btn btn-outline-secondary btn-sm">Matrica projekta</a>
            @endif
            <a href="{{ route('tenders.index') }}" class="btn btn-outline-secondary btn-sm">Lista tendera</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-warning">{{ session('error') }}</div>
    @endif

    @if(! $project)
        <div class="alert alert-light border small">
            Tender još nije na listi aktivnih projekata. Kontakti i poslate poruke ostaju ovde i prelaze na projekat kad se tender doda u aktivne projekte.
        </div>
    @endif

    @include('projects.communication.partials.partner-contact-picker', [
        'pickerId' => 'tender-partner-mail',
        'searchUrl' => route('tenders.communication.partners', $tender),
        'storeUrl' => route('tenders.communication.partner-contact', $tender),
    ])

    <div class="card mb-4">
        <div class="card-header bg-light"><strong>Nova poruka</strong></div>
        <div class="card-body">
            <form method="POST" action="{{ route('tenders.communication.send', $tender) }}" enctype="multipart/form-data" id="tender-comm-mail-form">
                @csrf
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="await_approval" value="1" id="tender-await-approval" @checked(old('await_approval'))>
                    <label class="form-check-label" for="tender-await-approval">Čekaj odobrenje pre slanja (draft, bez Gmail-a)</label>
                </div>

                <div class="mb-3">
                    <div class="fw-semibold mb-2">Primaoci</div>
                    @php
                        $oldTo = collect((array) old('to_recipients', []))->map(fn ($id) => (int) $id)->all();
                        $oldCc = collect((array) old('cc_recipients', []))->map(fn ($id) => (int) $id)->all();
                    @endphp
                    @if(($recipients ?? collect())->isEmpty())
                        <div class="text-muted small">Još nema primaoca. Dodajte kontakt iz poslovnog partnera iznad.</div>
                    @else
                        <div class="border rounded p-2" style="max-height: 240px; overflow: auto;">
                            @foreach($recipients as $person)
                                @php $hasEmail = trim((string) ($person->email ?? '')) !== ''; @endphp
                                <div class="d-flex gap-3 align-items-start border-bottom py-2">
                                    <label class="form-check mb-0 small">
                                        <input class="form-check-input" type="checkbox" name="to_recipients[]" value="{{ $person->id }}" @disabled(! $hasEmail) @checked(in_array((int) $person->id, $oldTo, true))>
                                        <span class="form-check-label">To</span>
                                    </label>
                                    <label class="form-check mb-0 small">
                                        <input class="form-check-input" type="checkbox" name="cc_recipients[]" value="{{ $person->id }}" @disabled(! $hasEmail) @checked(in_array((int) $person->id, $oldCc, true))>
                                        <span class="form-check-label">CC</span>
                                    </label>
                                    <div>
                                        <div class="fw-semibold">{{ $person->name ?: '—' }}</div>
                                        <div class="small text-muted">{{ $person->company_name ?: '—' }} · {{ $person->position ?: '—' }} · {{ $hasEmail ? $person->email : 'bez emaila' }}</div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="row g-3">
                    <div class="col-12 col-lg-6">
                        <label class="form-label fw-semibold" for="tender-comm-subject">Predmet</label>
                        <input id="tender-comm-subject" type="text" class="form-control" name="subject" required value="{{ old('subject', 'Komunikacija — '.$tender->name) }}">
                    </div>
                    <div class="col-12 col-lg-6">
                        <label class="form-label fw-semibold">Evidencija</label>
                        <div class="d-flex flex-wrap gap-3">
                            @foreach(['log_rfi' => 'RFI', 'log_rfc' => 'RFC', 'log_ms' => 'MS', 'log_mts' => 'MTS', 'log_trm' => 'TRM', 'log_obavestenja' => 'Obaveštenja', 'log_dopisi' => 'Dopisi', 'log_td' => 'TD', 'log_dopunske_ponude' => 'Dopunske ponude'] as $field => $label)
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" name="{{ $field }}" value="1" @if($field === 'log_ms') id="tender-log-ms" @endif @checked(old($field))>
                                    <span class="form-check-label">{{ $label }}</span>
                                </label>
                            @endforeach
                        </div>
                        <div class="small text-muted mt-1">Ako ništa nije označeno, poruka ide u RFI.</div>
                    </div>
                    <div class="col-12 col-lg-4 {{ old('log_ms') ? '' : 'd-none' }}" id="tender-ms-group">
                        <label class="form-label fw-semibold" for="tender-ms-group-select">MS — grupa radova</label>
                        <select class="form-select" name="ms_group" id="tender-ms-group-select">
                            <option value="">Izaberi…</option>
                            @foreach(['AG' => 'AG radovi', 'TS' => 'TS instalacije', 'EE' => 'EE instalacije', 'TT' => 'TT instalacije', 'VIK' => 'VIK instalacije'] as $code => $label)
                                <option value="{{ $code }}" @selected(old('ms_group') === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-lg-4">
                        <label class="form-label fw-semibold" for="tender-comm-status">Status</label>
                        <select class="form-select" name="status" id="tender-comm-status">
                            @foreach(['poslato' => 'Poslato', 'u_toku' => 'U toku', 'potvrdjeno' => 'Potvrđeno', 'draft' => 'Draft'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', 'poslato') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-lg-4">
                        <label class="form-label fw-semibold" for="tender-comm-reminder">Podsetnik</label>
                        <input id="tender-comm-reminder" type="date" class="form-control" name="reminder_at" value="{{ old('reminder_at') }}">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold" for="tender-comm-body">Tekst poruke</label>
                        <textarea id="tender-comm-body" name="body" class="form-control" rows="8">{{ old('body') }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold" for="tender-comm-files">Prilozi</label>
                        <input id="tender-comm-files" type="file" class="form-control" name="attachments[]" multiple>
                        <div class="small text-muted mt-1">Do 20 MB po fajlu. Prilog ide uz email. Drive izbor je na evidenciji projekta.</div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary mt-3">Pošalji</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header bg-light"><strong>Kontakti za mail na ovom tenderu</strong></div>
        <div class="card-body p-0">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>Firma</th>
                        <th>Ime</th>
                        <th>Email</th>
                        <th>Telefon</th>
                        <th>Pozicija</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($contacts as $contact)
                        <tr>
                            <td>{{ $contact->company_name }}</td>
                            <td>{{ $contact->name }}</td>
                            <td>{{ $contact->email ?: '—' }}</td>
                            <td>{{ $contact->phone ?: '—' }}</td>
                            <td>{{ $contact->position ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-muted">Još nema kontakta iz poslovnog partnera.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header bg-light"><strong>Poslate poruke</strong></div>
        <div class="card-body p-0">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>Datum</th>
                        <th>Lista</th>
                        <th>Primalac</th>
                        <th>Predmet</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sentMails as $mail)
                        @php
                            $listLabel = [
                                'rfi' => 'RFI',
                                'rfc' => 'RFC',
                                'ms' => 'MS',
                                'mts' => 'MTS',
                                'trm' => 'TRM',
                                'obavestenja' => 'Obaveštenja',
                                'dopisi' => 'Dopisi',
                                'td' => 'TD',
                                'dopunske_ponude' => 'Dopunske ponude',
                            ][$mail->list_key] ?? $mail->list_key;
                        @endphp
                        <tr>
                            <td class="text-nowrap">{{ optional($mail->created_at)->format('d.m.Y H:i') }}</td>
                            <td>{{ $listLabel }}</td>
                            <td>{{ $mail->to_name ?: $mail->to_email }}</td>
                            <td>{{ $mail->subject }}</td>
                            <td>{{ $mail->status ?: '—' }}</td>
                            <td>
                                @if(($mail->status ?? '') === 'draft')
                                    <form method="POST" action="{{ route('tenders.communication.approve', [$tender, $mail->list_key, $mail->id]) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-success">Odobri i pošalji</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-muted">Još nema poslatih poruka sa ovog tendera.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.ckeditor.com/ckeditor5/39.0.1/classic/ckeditor.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var body = document.getElementById('tender-comm-body');
    var form = document.getElementById('tender-comm-mail-form');
    var editor = null;
    if (body && typeof ClassicEditor !== 'undefined') {
        ClassicEditor.create(body, {
            toolbar: ['bold', 'italic', 'underline', '|', 'link', 'bulletedList', 'numberedList', '|', 'undo', 'redo']
        }).then(function (instance) {
            editor = instance;
        }).catch(function () {});
    }
    if (form) {
        form.addEventListener('submit', function () {
            if (editor && typeof editor.updateSourceElement === 'function') {
                editor.updateSourceElement();
            }
        });
    }
    var ms = document.getElementById('tender-log-ms');
    var msWrap = document.getElementById('tender-ms-group');
    if (ms && msWrap) {
        ms.addEventListener('change', function () {
            msWrap.classList.toggle('d-none', !ms.checked);
        });
    }
});
</script>
@endpush
