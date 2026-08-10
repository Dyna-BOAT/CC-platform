@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4" style="max-width: 960px;">
    <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold mb-1">Zapisnik Sastanka</h2>
            <p class="text-muted mb-0">Audio → transkript (Whisper) → format zapisnika → prilozi → Word/PDF</p>
        </div>
        <div class="d-flex gap-2">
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

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('meeting.zapisnik.index') }}" class="row g-2 align-items-end">
                <div class="col-md-8">
                    <label class="form-label">Filtriraj po projektu</label>
                    <select name="project_id" class="form-select">
                        <option value="">Svi</option>
                        @foreach($projects as $p)
                            <option value="{{ $p->id }}" @selected(($project?->id) === $p->id)>{{ $p->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <button class="btn btn-outline-dark w-100">Prikaži</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card mb-3 border-primary">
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
                    <div class="form-text">Samo za koordinacioni sastanak na gradilištu.</div>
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
                    const show = typeSel.value === 'koordinacioni';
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
                        <td><span class="badge bg-secondary">{{ $item->status }}</span></td>
                        <td>{{ $item->created_at?->format('d.m.Y H:i') }}</td>
                        <td class="text-nowrap">
                            @if($canEditRow)
                                <a href="{{ route('meeting.zapisnik.show', $item) }}" class="btn btn-sm btn-outline-primary">Otvori</a>
                            @else
                                <a href="{{ route('meeting.zapisnik.show', $item) }}" class="btn btn-sm btn-outline-secondary">Pregled</a>
                            @endif
                            <a href="{{ route('meeting.zapisnik.export', $item) }}" class="btn btn-sm btn-outline-success">Word</a>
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
@endsection
