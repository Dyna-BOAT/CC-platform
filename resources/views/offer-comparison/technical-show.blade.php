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

    <div class="alert alert-info py-2">
        Predmer je prikazan kao originalni grid. Kolone cene i ukupne vrednosti su prazne.
        Ćelije se mogu kopirati. Sadržaj se ne menja ovde.
    </div>

    @if($sheetOptions !== [])
        <form method="GET" class="d-flex flex-wrap gap-2 align-items-end mb-3">
            <div>
                <label for="technical-sheet" class="form-label small mb-1">Sheet</label>
                <select name="sheet" id="technical-sheet" class="form-select form-select-sm">
                    @foreach($sheetOptions as $option)
                        <option value="{{ $option['key'] }}" @selected($selectedSheet === $option['key'])>{{ $option['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-sm btn-outline-primary" type="submit">Prikaži</button>
            <button type="button" class="btn btn-sm btn-outline-dark" id="copy-predmer-table">
                Kopiraj prikazane ćelije
            </button>
        </form>
    @endif

    @if(empty($predmerGrid['rows']))
        <div class="alert alert-warning">Za ovaj sheet nema sačuvanog grid predmera.</div>
    @else
        <div class="table-responsive border rounded bg-white">
            <table id="technical-predmer-table" class="table table-bordered table-sm align-top mb-0 user-select-all" style="width: max-content;">
                @if(!empty($predmerGrid['cols']))
                    <colgroup>
                        @foreach($predmerGrid['cols'] as $col)
                            <col style="width: {{ (int) ($col['w'] ?? 72) }}px">
                        @endforeach
                    </colgroup>
                @endif
                <tbody>
                    @foreach($predmerGrid['rows'] as $row)
                        <tr @if(!empty($row['h'])) style="height: {{ (int) $row['h'] }}px" @endif>
                            @foreach($row['cells'] as $cell)
                                @if(!empty($cell['skip']))
                                    @continue
                                @endif
                                <td @if(!empty($cell['rs']) && (int) $cell['rs'] > 1) rowspan="{{ (int) $cell['rs'] }}" @endif
                                    @if(!empty($cell['cs']) && (int) $cell['cs'] > 1) colspan="{{ (int) $cell['cs'] }}" @endif
                                    @if(!empty($cell['style']['b'])) class="fw-semibold" @endif
                                    style="white-space: pre-wrap; min-width: 2.5rem;">{{ $cell['t'] ?? '' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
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
