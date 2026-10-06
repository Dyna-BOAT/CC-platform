@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4" style="max-width: 960px;">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold mb-1">Zapisnik Sastanka</h2>
            <p class="text-muted mb-0">Audio → transkript → format → označi spreman → obaveštenja učesnicima</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('uputstvo.zapisnik-sastanka-aplikacija') }}" class="btn btn-outline-info btn-sm" target="_blank" rel="noopener">Uputstvo</a>
            <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary btn-sm">← Dashboard</a>
        </div>
    </div>

    @php
        $whOk = ($whisperHealth['status'] ?? '') === 'OK';
        $whQueued = (int) ($whisperHealth['queue_size'] ?? 0);
        $whBusy = $whOk && (!empty($whisperHealth['busy']) || $whQueued > 0);
        $aiBusyGlobal = !empty($aiServiceBusy);
    @endphp
    <div class="mb-3 d-flex flex-wrap gap-2 align-items-center">
        <span class="badge {{ $whOk ? 'bg-success' : 'bg-warning text-dark' }}">
            Whisper {{ $whOk ? 'Online' : 'Offline / proveri' }}
        </span>
        @if($whBusy)
            <span class="badge bg-warning text-dark">Whisper zauzet{{ $whQueued > 0 ? ' · u redu: '.$whQueued : '' }}</span>
        @endif
        @if($aiBusyGlobal)
            <span class="badge bg-warning text-dark">AI obrada zauzeta</span>
        @endif
        @if($project)
            <span class="badge bg-primary">Projekat: {{ $project->name }}</span>
        @endif
    </div>
    @if($whBusy)
        <div class="alert alert-info py-2">
            Whisper je zauzet. Novi snimci ulaze u red — ili pokušaj kasnije.
        </div>
    @endif
    @if($aiBusyGlobal)
        <div class="alert alert-warning py-2">
            AI obrada je zauzeta drugim zapisnikom. Pokušaj ponovo za nekoliko minuta.
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('meeting.zapisnik.index') }}" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Filtriraj po projektu</label>
                    <select name="project_id" class="form-select">
                        <option value="">Svi</option>
                        @foreach($projects as $p)
                            <option value="{{ $p->id }}" @selected(($project?->id) === $p->id)>{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Datum od</label>
                    <input type="date" name="date_from" class="form-control"
                           value="{{ old('date_from', $dateFrom ?? '') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Datum do</label>
                    <input type="date" name="date_to" class="form-control"
                           value="{{ old('date_to', $dateTo ?? '') }}">
                </div>
                <div class="col-md-2">
                    <button class="btn btn-outline-dark w-100">Filtriraj</button>
                </div>
                @if($project || !empty($dateFrom) || !empty($dateTo))
                    <div class="col-12 text-end">
                        <a href="{{ route('meeting.zapisnik.index') }}" class="small">Poništi filtere</a>
                    </div>
                @endif
            </form>
        </div>
    </div>

    <div class="card mb-3 border-success">
        <div class="card-header bg-success text-white fw-semibold">Dodaj već gotov Word zapisnik</div>
        <div class="card-body">
            <p class="small text-muted">
                Ako je zapisnik napravljen ručno, dodajte postojeći <strong>.docx</strong> fajl.
                Biće sačuvan u aplikaciji. U redu tabele označite ga gotovim, pa pošaljite mejl.
            </p>
            <form method="POST" action="{{ route('meeting.zapisnik.manual-word.store') }}"
                  enctype="multipart/form-data" class="row g-2 align-items-end">
                @csrf
                <div class="col-md-4">
                    <label class="form-label">Projekat</label>
                    <select name="project_id" class="form-select">
                        <option value="">— bez projekta —</option>
                        @foreach($projects as $p)
                            <option value="{{ $p->id }}" @selected((int) old('project_id', $project?->id) === (int) $p->id)>
                                {{ $p->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tip sastanka</label>
                    <select name="meeting_type" class="form-select" required>
                        @foreach(\App\Models\MeetingZapisnik::MEETING_TYPES as $key => $label)
                            <option value="{{ $key }}" @selected(old('meeting_type', 'koordinacioni') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Datum sastanka</label>
                    <input type="date" name="meeting_date" class="form-control"
                           value="{{ old('meeting_date', now()->format('Y-m-d')) }}">
                </div>
                <div class="col-md-5">
                    <label class="form-label">Naziv zapisnika</label>
                    <input type="text" name="title" class="form-control" value="{{ old('title') }}"
                           placeholder="Ako ostane prazno, koristi se naziv Word fajla">
                </div>
                <div class="col-md-5">
                    <label class="form-label">Gotov Word dokument (.docx, do 20 MB)</label>
                    <input type="file" name="manual_docx" class="form-control"
                           accept=".docx,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-success w-100">Dodaj Word</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card mb-3 border-primary">
        <div class="card-header bg-primary text-white fw-semibold">Novi zapisnik iz audio-snimka i AI obrade</div>
        <div class="card-body">
            <form method="POST" action="{{ route('meeting.zapisnik.create') }}" class="row g-2 align-items-end" id="zapisnik-create-form">
                @csrf
                @if($project)
                    <input type="hidden" name="project_id" value="{{ $project->id }}">
                @endif
                <div class="col-md-5">
                    <label class="form-label">Tip sastanka</label>
                    <select name="meeting_type" id="create-meeting-type" class="form-select" required>
                        @foreach(\App\Models\MeetingZapisnik::MEETING_TYPES as $key => $label)
                            <option value="{{ $key }}" @selected($key === 'koordinacioni')>{{ $label }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Isti tipovi kao u uputstvu — utiču na AI obradu zapisnika.</div>
                </div>
                <div class="col-md-5" id="create-grupa-wrap">
                    <label class="form-label">Grupa radova</label>
                    <select name="grupa_radova_id" id="create-grupa-radova" class="form-select">
                        <option value="">— izaberi grupu —</option>
                        @foreach(($grupeRadova ?? []) as $g)
                            <option value="{{ $g->id }}">{{ trim(($g->sifra ? $g->sifra.' — ' : '').$g->naziv) }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Samo za sastanak sa kooperantima na gradilištu.</div>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Novi zapisnik</button>
                </div>
            </form>
            <script>
            (function () {
                const typeSel = document.getElementById('create-meeting-type');
                const wrap = document.getElementById('create-grupa-wrap');
                const grupa = document.getElementById('create-grupa-radova');
                if (!typeSel || !wrap) return;
                function sync() {
                    const show = typeSel.value === 'kooperanti';
                    wrap.style.display = show ? '' : 'none';
                    if (!show && grupa) grupa.value = '';
                }
                typeSel.addEventListener('change', sync);
                sync();
            })();
            </script>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Naslov</th>
                    <th>Tip</th>
                    <th>Projekat</th>
                    <th>Kreirao</th>
                    <th>Status</th>
                    <th>Datum</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    @php
                        $canDelete = !empty($isAdmin) || (int) $item->user_id === (int) auth()->id();
                        $canEditRow = $canDelete;
                    @endphp
                    <tr>
                        <td>{{ $item->id }}</td>
                        <td>{{ $item->title ?: '—' }}</td>
                        <td class="small">{{ $item->meetingTypeLabel() }}</td>
                        <td>{{ $item->project?->name ?? '—' }}</td>
                        <td class="small">{{ $item->user?->name ?? '—' }}</td>
                        <td>
                            <span class="badge {{ $item->statusBadgeClass() }}">{{ $item->statusLabel() }}</span>
                        </td>
                        <td>{{ $item->created_at?->format('d.m.Y H:i') }}</td>
                        <td class="text-nowrap">
                            @if($canEditRow)
                                <a href="{{ route('meeting.zapisnik.show', $item) }}" class="btn btn-sm btn-outline-primary">Otvori</a>
                            @else
                                <a href="{{ route('meeting.zapisnik.document', $item) }}" class="btn btn-sm btn-outline-secondary">Dokument</a>
                            @endif
                            @if($canEditRow && $item->manual_docx_path && ! $item->isReadyForSend())
                                <form method="POST"
                                      action="{{ route('meeting.zapisnik.ready', $item) }}"
                                      class="d-inline"
                                      onsubmit="return confirm('Označiti ovaj Word zapisnik kao gotov? Posle toga može mejl.');">
                                    @csrf
                                    <input type="hidden" name="confirmed" value="1">
                                    <button type="submit" class="btn btn-sm btn-dark">Označi gotov</button>
                                </form>
                            @endif
                            @if($canEditRow)
                                @include('notifications.partials.zapisnik-send-email-button', ['zapisnik' => $item])
                            @endif
                            @if($item->manual_docx_path)
                                <a href="{{ route('meeting.zapisnik.manual-word.download', $item) }}"
                                   class="btn btn-sm btn-success">Preuzmi Word</a>
                            @else
                                <a href="{{ route('meeting.zapisnik.export', $item) }}"
                                   class="btn btn-sm btn-outline-success">Word</a>
                            @endif
                            @if($canDelete)
                                <form method="POST"
                                      action="{{ route('meeting.zapisnik.destroy', $item) }}"
                                      class="d-inline"
                                      onsubmit="return confirm('Obrisati zapisnik #{{ $item->id }}? Ova radnja je trajna.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Obriši</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-muted">Nema zapisnika. Izaberi tip sastanka i klikni „Novi zapisnik“.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@include('notifications.partials.send-email-modal')
@endsection
