@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-0">IFC modeli — {{ $project->name }}</h4>
            <div class="text-muted small">Upload verzija i izbor aktivnog modela za prikaz.</div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('model.ifc-preview', $project->id) }}" class="btn btn-sm btn-outline-primary">Prikaži aktivni model</a>
            <a href="{{ route('projects.show', $project->id) }}" class="btn btn-sm btn-secondary">Nazad na projekat</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            <div class="fw-semibold mb-1">Greška</div>
            <ul class="mb-0">
                @foreach($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-5">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Upload nove verzije</h5>
                    @if(!($canManage ?? false))
                        <div class="alert alert-warning mb-0">
                            Nemate pravo da uploadujete/menjate modele. Možete samo da pregledate i preuzmete postojeće verzije.
                        </div>
                    @else
                    <form method="POST" action="{{ route('model.ifc-models.store', $project->id) }}" enctype="multipart/form-data">
                        @csrf
                        <div class="mb-2">
                            <label class="form-label">IFC fajl <span class="text-danger">*</span></label>
                            <input type="file" class="form-control" name="file" accept=".ifc,.ifczip,.zip" required>
                            <div class="form-text">Preporuka: `.ifc`. Ako je zip, mora da sadrži IFC (ručno ćemo uvesti kasnije).</div>
                        </div>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" value="1" id="make_active" name="make_active" checked>
                            <label class="form-check-label" for="make_active">Postavi kao aktivan</label>
                        </div>
                        <button class="btn btn-primary">Upload</button>
                    </form>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">Verzije</h5>

                    @if($models->count() === 0)
                        <div class="text-muted">Nema uploadovanih modela.</div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width:100px;">Verzija</th>
                                        <th>Fajl</th>
                                        <th style="width:160px;">Datum</th>
                                        <th style="width:260px;" class="text-end">Akcije</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($models as $m)
                                        <tr>
                                            <td>
                                                <span class="fw-semibold">v{{ $m->version }}</span>
                                                @if($m->is_active)
                                                    <span class="badge bg-success ms-1">Aktivno</span>
                                                @endif
                                            </td>
                                            <td class="small">
                                                <div class="fw-semibold">{{ $m->original_name ?? basename($m->path) }}</div>
                                                <div class="text-muted">{{ $m->path }}</div>
                                            </td>
                                            <td class="small">{{ $m->created_at?->format('d.m.Y H:i') ?? '-' }}</td>
                                            <td class="text-end">
                                                <a class="btn btn-sm btn-outline-primary" href="{{ route('model.ifc-preview', ['project' => $project->id]) }}?model={{ $m->id }}">
                                                    Prikaži
                                                </a>
                                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('model.ifc-models.download', [$project->id, $m->id]) }}">
                                                    Download
                                                </a>
                                                @if(($canManage ?? false))
                                                    <form method="POST" action="{{ route('model.ifc-models.destroy', [$project->id, $m->id]) }}" class="d-inline" onsubmit="return confirm('Obrisati verziju v{{ $m->version }}?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="btn btn-sm btn-outline-danger">Delete</button>
                                                    </form>
                                                    @if(!$m->is_active)
                                                        <form method="POST" action="{{ route('model.ifc-models.active', [$project->id, $m->id]) }}" class="d-inline">
                                                            @csrf
                                                            <button class="btn btn-sm btn-success">Postavi aktivno</button>
                                                        </form>
                                                    @endif
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

