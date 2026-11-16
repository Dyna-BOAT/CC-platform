@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="h4 fw-bold mb-1">Pregled predmera (original)</h2>
            <p class="text-muted mb-0">
                {{ $comparison->title ?: 'Analiza #'.$comparison->id }} · Tender: <strong>{{ $tender->name }}</strong>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('tender.folder', ['tender' => $tender, 'path' => 'Tenderi/'.$tender->name]) }}" class="btn btn-outline-primary btn-sm">
                Tenderska dokumentacija / komentari
            </a>
            <a href="{{ route('offer-comparison.index', ['tender_id' => $tender->id]) }}" class="btn btn-outline-secondary btn-sm">
                Nazad na analize
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif
    <div class="alert alert-info py-2">
        Predmer je samo za pregled i kopiranje. Sadržaj se ne menja ovde.
        Komentare ostavljate na dokumentima u tenderskoj dokumentaciji.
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
            <button type="button" class="btn btn-sm btn-outline-dark" id="copy-predmer-table">
                Kopiraj prikazane ćelije
            </button>
        </form>
    @else
        <div class="mb-3">
            <button type="button" class="btn btn-sm btn-outline-dark" id="copy-predmer-table">
                Kopiraj prikazane ćelije
            </button>
        </div>
    @endif

    <div class="table-responsive border rounded">
        <table id="technical-predmer-table" class="table table-sm table-striped align-middle mb-0 user-select-all">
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
                        <td style="white-space: pre-wrap;">{{ $line->opis }}</td>
                        <td>{{ $line->jm }}</td>
                        <td>{{ $line->predmer_kolicina }}</td>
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

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('copy-predmer-table');
    const table = document.getElementById('technical-predmer-table');
    if (!btn || !table) return;

    btn.addEventListener('click', async function () {
        const rows = Array.from(table.querySelectorAll('tr'));
        const tsv = rows.map(function (row) {
            return Array.from(row.querySelectorAll('th,td')).map(function (cell) {
                return String(cell.innerText || '')
                    .replace(/\r?\n/g, ' ')
                    .replace(/\t/g, ' ')
                    .trim();
            }).join('\t');
        }).join('\n');

        try {
            await navigator.clipboard.writeText(tsv);
            btn.textContent = 'Kopirano';
            setTimeout(function () { btn.textContent = 'Kopiraj prikazane ćelije'; }, 1500);
        } catch (e) {
            const range = document.createRange();
            range.selectNodeContents(table);
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
            btn.textContent = 'Selektovano — Ctrl+C';
        }
    });
});
</script>
@endpush
@endsection
