@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h3 class="mb-1"><i class="bi bi-clock-history"></i> Istorija izmena dinamike</h3>
            <p class="text-muted mb-0">Projekat: <strong>{{ $project->name }}</strong> — zapis po polju i datumu za prediktivnu analitiku</p>
        </div>
        <a href="{{ route('dinamika.manage', ['project' => $project->id, 'verzija' => $filters['verzija'] ?? 1]) }}" class="btn btn-outline-secondary btn-sm">
            ← Dinamika
        </a>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small">Verzija</label>
                    <select name="verzija" class="form-select form-select-sm">
                        <option value="">Sve</option>
                        @foreach($versions as $v)
                            <option value="{{ $v }}" @selected((int) ($filters['verzija'] ?? 0) === (int) $v)>v{{ $v }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Akcija</label>
                    <select name="action" class="form-select form-select-sm">
                        <option value="">Sve</option>
                        @foreach(['created' => 'Kreirana', 'updated' => 'Izmena', 'imported' => 'Import', 'version_copied' => 'Kopija verzije', 'deleted' => 'Obrisana', 'pin_updated' => 'Pin'] as $k => $lbl)
                            <option value="{{ $k }}" @selected(($filters['action'] ?? '') === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Polje</label>
                    <select name="field" class="form-select form-select-sm">
                        <option value="">Sva polja</option>
                        @foreach($fieldLabels as $key => $lbl)
                            <option value="{{ $key }}" @selected(($filters['field'] ?? '') === $key)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Od</label>
                    <input type="date" name="datum_od" class="form-control form-control-sm" value="{{ $filters['datum_od'] ?? '' }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small">Do</label>
                    <input type="date" name="datum_do" class="form-control form-control-sm" value="{{ $filters['datum_do'] ?? '' }}">
                </div>
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm">Filtriraj</button>
                    <a href="{{ route('dinamika.change-history', $project) }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
            </form>
            <div class="mt-2">
                <a class="btn btn-sm btn-outline-dark"
                   href="{{ route('dinamika.change-history', array_merge(['project' => $project->id], request()->query(), ['export' => 'json'])) }}"
                   target="_blank" rel="noopener">
                    JSON export (analitika)
                </a>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Datum</th>
                            <th>Akcija</th>
                            <th>Korisnik</th>
                            <th>Stavka</th>
                            <th>v</th>
                            <th>Promene</th>
                            <th>Snapshot (datumi)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($entries as $row)
                            @php
                                $d = $row->dinamika;
                                $changes = $row->changes ?? [];
                                $snap = $row->snapshot ?? [];
                                $snapLine = collect([
                                    'label' => isset($snap['label']) ? ('Label: ' . (\App\Services\Dinamika\DinamikaStavkaChangeLogger::labelDisplay($snap['label']) ?? $snap['label'])) : null,
                                    'pocetak_ir' => isset($snap['pocetak_ir']) ? ('Plan početak: ' . $snap['pocetak_ir']) : null,
                                    'kraj_ir' => isset($snap['kraj_ir']) ? ('Plan kraj: ' . $snap['kraj_ir']) : null,
                                    'realni_pocetak' => isset($snap['realni_pocetak']) ? ('Realni početak: ' . $snap['realni_pocetak']) : null,
                                    'realni_kraj' => isset($snap['realni_kraj']) ? ('Realni kraj: ' . $snap['realni_kraj']) : null,
                                ])
                                    ->filter()
                                    ->implode(' · ');
                            @endphp
                            <tr>
                                <td class="text-nowrap small">{{ $row->created_at?->format('d.m.Y H:i') }}</td>
                                <td><span class="badge bg-secondary">{{ $row->actionLabel() }}</span></td>
                                <td class="small">{{ $row->user?->name ?? '—' }}</td>
                                <td class="small">
                                    @if($d)
                                        <a href="{{ route('dinamika.manage', ['project' => $project->id, 'verzija' => $d->verzija_br, 'dinamika_id' => $d->id]) }}">
                                            #{{ $d->id }}
                                        </a>
                                        {{ Str::limit($d->opis_radova ?? $d->sifra ?? '', 40) }}
                                    @else
                                        #{{ $row->dinamika_izvodjenja_id }}
                                    @endif
                                </td>
                                <td>{{ $row->verzija_br }}</td>
                                <td class="small" style="max-width: 320px;">
                                    @if(empty($changes))
                                        <span class="text-muted">—</span>
                                    @else
                                        <ul class="mb-0 ps-3">
                                            @foreach($changes as $field => $pair)
                                                <li>
                                                    <strong>{{ $fieldLabels[$field] ?? $field }}</strong>:
                                                    @php
                                                        $fmt = function ($v) {
                                                            if ($v === null || $v === '') return '—';
                                                            if (is_array($v)) return $v['label'] ?? json_encode($v);
                                                            if (is_bool($v)) return $v ? 'da' : 'ne';
                                                            return $v;
                                                        };
                                                    @endphp
                                                    {{ $fmt($pair['old'] ?? null) }} → {{ $fmt($pair['new'] ?? null) }}
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                                <td class="small text-muted">{{ $snapLine ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">Nema zapisa za izabrane filtere.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($entries->hasPages())
            <div class="card-footer">{{ $entries->links() }}</div>
        @endif
    </div>
</div>
@endsection
