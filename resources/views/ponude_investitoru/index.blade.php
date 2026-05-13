@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-1">📤 Ponude za dopunske radove ka investitoru</h4>
            <div class="text-muted small">
                Projekat: <strong>{{ $project->name }}</strong>
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if(!empty($canSend))
                <a href="{{ route('ponude-investitoru.create', $project->id) }}" class="btn btn-warning btn-outline-dark btn-sm">
                    <i class="bi bi-plus-lg"></i> Nova ponuda
                </a>
            @endif
            <a href="{{ route('projects.index') }}" class="btn btn-secondary btn-sm">Nazad na listu projekata</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning alert-dismissible fade show">
            {{ session('warning') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row g-2 mb-3">
        <div class="col-md-4">
            <div class="card border-warning">
                <div class="card-body py-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="badge bg-warning text-dark">Poslata</span>
                        <span class="fs-4 fw-bold">{{ $summary['poslata'] ?? 0 }}</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-success">
                <div class="card-body py-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="badge bg-success">Odobrena</span>
                        <span class="fs-4 fw-bold">{{ $summary['odobrena'] ?? 0 }}</span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-danger">
                <div class="card-body py-2">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="badge bg-danger">Odbijena</span>
                        <span class="fs-4 fw-bold">{{ $summary['odbijena'] ?? 0 }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-bordered table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Naslov / Predmet</th>
                            <th>Investitor</th>
                            <th>Grupa / Vrsta / Pozicija radova</th>
                            <th class="text-end">Vrednost</th>
                            <th>Datum slanja</th>
                            <th>Poslao</th>
                            <th>Status</th>
                            <th>Akcije</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($ponude as $p)
                            <tr>
                                <td class="text-muted small">{{ $p->id }}</td>
                                <td>
                                    <div class="fw-semibold">
                                        @if($p->dopunska_ponuda)
                                            <span class="badge bg-warning text-dark me-1" title="Dopunska ponuda"><i class="bi bi-stars"></i> Dopunska</span>
                                        @endif
                                        {{ $p->naslov }}
                                    </div>
                                    @if($p->predmet)
                                        <div class="text-muted small">{{ \Illuminate\Support\Str::limit($p->predmet, 120) }}</div>
                                    @endif
                                    @if($p->dinamikaIzvodjenja)
                                        <div class="small">
                                            <a href="{{ route('dinamika.manage', ['project' => $p->project_id, 'verzija' => $p->dinamikaIzvodjenja->verzija_br]) }}#dinamika-{{ $p->dinamikaIzvodjenja->id }}" class="text-muted text-decoration-none">
                                                <i class="bi bi-link-45deg"></i> Dinamika #{{ $p->dinamikaIzvodjenja->id }} (v{{ $p->dinamikaIzvodjenja->verzija_br }})
                                            </a>
                                        </div>
                                    @endif
                                    @if($p->google_drive_file_id)
                                        <a href="https://drive.google.com/file/d/{{ $p->google_drive_file_id }}/view" target="_blank" class="small">
                                            <i class="bi bi-file-earmark-pdf"></i> Drive fajl
                                        </a>
                                    @elseif($p->lokalni_attach_path)
                                        <a href="{{ asset('storage/' . $p->lokalni_attach_path) }}" target="_blank" class="small">
                                            <i class="bi bi-paperclip"></i> Prilog
                                        </a>
                                    @endif
                                </td>
                                <td>
                                    @if($p->investitor)
                                        <div class="fw-semibold small">{{ $p->investitor->naziv }}</div>
                                        @if($p->investitor->pib)
                                            <div class="text-muted small">PIB {{ $p->investitor->pib }}</div>
                                        @endif
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                    <div class="small text-muted">{{ $p->email_to }}</div>
                                </td>
                                <td class="small">
                                    @if($p->grupaRadova)
                                        <div>{{ trim(($p->grupaRadova->sifra ?? '') . ' ' . ($p->grupaRadova->naziv ?? '')) }}</div>
                                    @endif
                                    @if($p->vrstaRadova)
                                        <div class="text-muted">{{ trim(($p->vrstaRadova->sifra ?? '') . ' ' . ($p->vrstaRadova->naziv ?? '')) }}</div>
                                    @endif
                                    @if($p->pozicijaRadova)
                                        <div class="text-muted small">{{ trim(($p->pozicijaRadova->sifra ?? '') . ' ' . ($p->pozicijaRadova->naziv ?? '')) }}</div>
                                    @endif
                                    @if(!$p->grupaRadova && !$p->vrstaRadova && !$p->pozicijaRadova)
                                        —
                                    @endif
                                </td>
                                <td class="text-end">
                                    @if($p->vrednost !== null && (float) $p->vrednost > 0)
                                        {{ number_format((float) $p->vrednost, 2, ',', '.') }} {{ $p->valuta }}
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="small">{{ $p->datum_slanja ? $p->datum_slanja->format('d.m.Y H:i') : '—' }}</td>
                                <td class="small">{{ $p->sentBy->name ?? '—' }}</td>
                                <td>
                                    <span class="badge {{ $p->status_badge_class }}">{{ $p->status_label }}</span>
                                    @if($p->datum_odgovora)
                                        <div class="text-muted small mt-1">{{ $p->datum_odgovora->format('d.m.Y H:i') }}</div>
                                    @endif
                                    @if($p->statusChangedBy)
                                        <div class="text-muted small">od: {{ $p->statusChangedBy->name }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if(!empty($canStatus) || !empty($canDelete))
                                    <div class="d-flex flex-wrap gap-1">
                                        @if(!empty($canStatus) && $p->status !== 'odobrena')
                                            <form action="{{ route('ponude-investitoru.status', $p->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="status" value="odobrena">
                                                <button class="btn btn-sm btn-outline-success" onclick="return confirm('Označi kao ODOBRENA?');">
                                                    <i class="bi bi-check2-circle"></i> Odobri
                                                </button>
                                            </form>
                                        @endif
                                        @if(!empty($canStatus) && $p->status !== 'odbijena')
                                            <form action="{{ route('ponude-investitoru.status', $p->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="status" value="odbijena">
                                                <button class="btn btn-sm btn-outline-danger" onclick="return confirm('Označi kao ODBIJENA?');">
                                                    <i class="bi bi-x-circle"></i> Odbij
                                                </button>
                                            </form>
                                        @endif
                                        @if(!empty($canStatus) && $p->status !== 'poslata')
                                            <form action="{{ route('ponude-investitoru.status', $p->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <input type="hidden" name="status" value="poslata">
                                                <button class="btn btn-sm btn-outline-warning text-dark" onclick="return confirm('Vrati u status POSLATA?');">
                                                    <i class="bi bi-arrow-counterclockwise"></i> Vrati
                                                </button>
                                            </form>
                                        @endif
                                        @if(!empty($canDelete))
                                            <form action="{{ route('ponude-investitoru.destroy', $p->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-sm btn-outline-secondary" onclick="return confirm('Obrisati ovu ponudu?');">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">Još nema poslatih ponuda za ovaj projekat.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($ponude->hasPages())
            <div class="card-footer">{{ $ponude->links() }}</div>
        @endif
    </div>
</div>
@endsection
