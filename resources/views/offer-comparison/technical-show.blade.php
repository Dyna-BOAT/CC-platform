@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Tehnička analiza i izrada izlazne ponude</h2>
            <p class="text-muted mb-0">
                {{ $comparison->title ?: 'Analiza #'.$comparison->id }} · Tender: <strong>{{ $tender->name }}</strong>
            </p>
        </div>
        <a href="{{ route('offer-comparison.index', ['tender_id' => $tender->id]) }}" class="btn btn-outline-secondary btn-sm">
            Nazad na analize
        </a>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    <div class="alert alert-info py-2">
        Možete menjati samo tehničke podatke predmera. Cene, ponuđači, dokumenti ponuda,
        finansijski podaci i objavljivanje izlaznih varijanti nisu prikazani.
    </div>

    @if($sheetOptions->isNotEmpty())
        <form method="GET" class="d-flex flex-wrap gap-2 align-items-end mb-3">
            <div>
                <label for="technical-sheet" class="form-label small mb-1">Sheet</label>
                <select name="sheet" id="technical-sheet" class="form-select form-select-sm">
                    <option value="">Svi sheetovi</option>
                    @foreach($sheetOptions as $sheet)
                        <option value="{{ $sheet }}" @selected($selectedSheet === $sheet)>{{ $sheet }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-sm btn-outline-primary" type="submit">Prikaži</button>
        </form>
    @endif

    <div class="table-responsive border rounded">
        <table class="table table-sm table-striped align-middle mb-0">
            <thead class="table-dark">
                <tr>
                    <th style="width:7rem">R.br.</th>
                    <th style="width:9rem">Šifra</th>
                    <th>Opis</th>
                    <th style="width:10rem">JM</th>
                    <th style="width:13rem">Količina</th>
                    <th style="width:8rem">Izvor</th>
                </tr>
            </thead>
            <tbody>
                @forelse($lines as $line)
                    <tr>
                        <td>{{ $line->redni_broj ?? '—' }}</td>
                        <td>{{ $line->sifra ?? '—' }}</td>
                        <td>
                            <form method="POST" action="{{ route('offer-comparison.cell-note', $comparison) }}" class="d-flex gap-1">
                                @csrf
                                <input type="hidden" name="match_key" value="line:{{ $line->id }}">
                                <input type="hidden" name="cell_key" value="p:opis">
                                <textarea name="text" rows="2" class="form-control form-control-sm" required>{{ $line->opis }}</textarea>
                                <button class="btn btn-sm btn-outline-primary align-self-start" type="submit">Sačuvaj</button>
                            </form>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('offer-comparison.cell-note', $comparison) }}" class="d-flex gap-1">
                                @csrf
                                <input type="hidden" name="match_key" value="line:{{ $line->id }}">
                                <input type="hidden" name="cell_key" value="p:jm">
                                <input name="text" value="{{ $line->jm }}" class="form-control form-control-sm" required>
                                <button class="btn btn-sm btn-outline-primary" type="submit">✓</button>
                            </form>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('offer-comparison.cell-note', $comparison) }}" class="d-flex gap-1">
                                @csrf
                                <input type="hidden" name="match_key" value="line:{{ $line->id }}">
                                <input type="hidden" name="cell_key" value="p:kol">
                                <input name="text" value="{{ $line->predmer_kolicina }}" class="form-control form-control-sm" inputmode="decimal" required>
                                <button class="btn btn-sm btn-outline-primary" type="submit">✓</button>
                            </form>
                        </td>
                        <td>
                            <span class="badge {{ $line->in_predmer ? 'bg-secondary' : 'bg-info text-dark' }}">
                                {{ $line->in_predmer ? 'Predmer' : 'Dodatno' }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Nema tehničkih pozicija.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $lines->links() }}</div>
</div>
@endsection
