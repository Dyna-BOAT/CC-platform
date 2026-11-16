@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width: 1240px;">
    <div class="d-flex justify-content-between align-items-start mb-3 gap-2 flex-wrap">
        <div>
            <h3 class="fw-bold mb-1">AI analiza dokumentacije</h3>
            <p class="text-muted mb-0">Tender: <strong>{{ $tender->name }}</strong></p>
            <p class="small text-muted mb-0">Drive: <code>{{ $rootPath }}</code></p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('tender.folder', ['tender' => $tender, 'path' => $rootPath]) }}" class="btn btn-outline-secondary btn-sm">
                Tenderska dokumentacija
            </a>
            <a href="{{ route('tenders.index') }}" class="btn btn-outline-secondary btn-sm">← Lista tendera</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($driveError)
        <div class="alert alert-warning">Drive: {{ $driveError }}</div>
    @endif
    @if(!empty($hideCommercialData))
        <div class="alert alert-info py-2">
            Prikaz ulazne tenderske dokumentacije: finansijski podaci, cene i ponude nisu dostupni.
        </div>
    @endif

    @php
        $statusLabels = [
            'draft' => 'Nacrt',
            'queued' => 'U redu',
            'processing' => 'U toku',
            'done' => 'Gotovo',
            'error' => 'Greška',
        ];
        $severityClass = [
            'high' => 'danger',
            'medium' => 'warning',
            'low' => 'secondary',
        ];
        $isCommercialText = static function (...$values): bool {
            $text = mb_strtolower(implode(' ', array_map(static fn ($value) => (string) $value, $values)));
            return preg_match('/\b(cena|cene|ceni|price|iznos|vrednost|valuta|finans|ponuda|ponude|ponuđač|ponudjac)\b/u', $text) === 1;
        };
        $visibleFindings = $latest
            ? $latest->findings->reject(fn ($finding) => !empty($hideCommercialData) && $isCommercialText(
                $finding->category,
                $finding->title,
                $finding->reason,
                $finding->source_quote,
                $finding->suggestion
            ))->values()
            : collect();
        $visibleChecklist = $latest
            ? $latest->checklistItems->reject(fn ($item) => !empty($hideCommercialData) && $isCommercialText($item->label))->values()
            : collect();
        $commentsBySource = $latest
            ? $latest->comments->groupBy(fn ($comment) => trim((string) $comment->source_path))
            : collect();
    @endphp

    @if($latest)
        <div class="alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 mb-3">
            <div class="small mb-0">
                Poslednja analiza <strong>#{{ $latest->id }}</strong>
                ·
                <span class="badge bg-{{ $latest->status === 'done' ? 'success' : ($latest->status === 'error' ? 'danger' : 'primary') }}">
                    {{ $statusLabels[$latest->status] ?? $latest->status }}
                </span>
                @if($latest->created_at)
                    · {{ $latest->created_at->format('d.m.Y H:i') }}
                @endif
                @if($latest->error_message)
                    <div class="text-danger mt-1">{{ $latest->error_message }}</div>
                @endif
            </div>
            <div class="d-flex gap-2">
                @if(in_array($latest->status, ['queued', 'processing'], true))
                    <a href="{{ route('tenders.analiza-dokumentacije.show', [$tender, $latest]) }}" class="btn btn-sm btn-outline-primary">Osveži</a>
                @endif
                @if(($canRetryLatest ?? true) && in_array($latest->status, ['done', 'error', 'queued'], true))
                    <form method="POST" action="{{ route('tenders.analiza-dokumentacije.retry', [$tender, $latest]) }}">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-warning">Ponovi extract + AI</button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    <div class="card mb-4">
        <div class="card-header">
            <strong>1. Izbor dokumenata sa Drive-a</strong>
            <span class="small text-muted ms-2">Ne uzima se ceo folder — čekiraj fajlove. Za Excel: sheet po sheet.</span>
        </div>
        <div class="card-body">
            @if(count($documents) === 0)
                <p class="text-muted mb-0">Nema podržanih dokumenata u folderu tendera (pdf, doc/docx, xls/xlsx, csv…).</p>
            @else
                <form method="POST" action="{{ route('tenders.analiza-dokumentacije.run', $tender) }}" id="analiza-form">
                    @csrf
                    <div class="list-group mb-3" id="doc-list">
                        @foreach($documents as $doc)
                            @php
                                $isSheet = !empty($doc['is_spreadsheet']);
                                $pathKey = $doc['path'];
                            @endphp
                            <div class="list-group-item" data-path="{{ $pathKey }}" data-name="{{ $doc['name'] }}" data-spreadsheet="{{ $isSheet ? '1' : '0' }}">
                                <div class="form-check">
                                    <input class="form-check-input doc-check" type="checkbox"
                                           value="{{ $pathKey }}"
                                           id="doc-{{ md5($pathKey) }}"
                                           @if(!$isSheet) name="files[{{ $loop->index }}][path]" @endif
                                           data-index="{{ $loop->index }}">
                                    <label class="form-check-label" for="doc-{{ md5($pathKey) }}">
                                        {{ $doc['name'] }}
                                        <span class="badge bg-light text-dark">.{{ $doc['extension'] }}</span>
                                    </label>
                                    @if(!$isSheet)
                                        <input type="hidden" name="files[{{ $loop->index }}][name]" value="{{ $doc['name'] }}" disabled class="doc-name-input">
                                    @endif
                                </div>
                                @if($isSheet)
                                    <div class="ms-4 mt-2 sheet-panel d-none">
                                        <div class="small text-muted mb-1">Sheetovi:</div>
                                        <div class="sheet-list small text-muted">Označi fajl da učita sheetove…</div>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    <button type="submit" class="btn btn-primary" id="btn-run-analiza">
                        Pokreni analizu
                    </button>
                </form>
            @endif
        </div>
    </div>

    @php
        $cmp = ($latest && is_array($latest->position_comparison ?? null)) ? $latest->position_comparison : [];
        $cmpCounts = is_array($cmp['counts'] ?? null) ? $cmp['counts'] : [];
        $cmpDiffN = (int) ($cmpCounts['unique_b'] ?? 0)
            + (int) ($cmpCounts['unique_a'] ?? 0)
            + (int) ($cmpCounts['opis_changed'] ?? 0)
            + (empty($hideCommercialData) ? (int) ($cmpCounts['cena_diff'] ?? 0) : 0)
            + (int) ($cmpCounts['isporuka_diff'] ?? 0);
    @endphp
    <ul class="nav nav-tabs" role="tablist">
        @if(empty($hideCommercialData))
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="tab-poredjenje" data-bs-toggle="tab" data-bs-target="#pane-poredjenje" type="button" role="tab">
                Poređenje
                @if($cmpDiffN > 0)
                    <span class="badge bg-danger">{{ $cmpDiffN }}</span>
                @elseif(!empty($cmp['ok']))
                    <span class="badge bg-success">ok</span>
                @endif
            </button>
        </li>
        @endif
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ !empty($hideCommercialData) ? 'active' : '' }}" id="tab-sporno" data-bs-toggle="tab" data-bs-target="#pane-sporno" type="button" role="tab">
                Sporno
                @if($latest)
                    <span class="badge bg-danger">{{ $visibleFindings->count() }}</span>
                @endif
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-kontekst" data-bs-toggle="tab" data-bs-target="#pane-kontekst" type="button" role="tab">
                Kontekst
                @if($latest && !empty($visibleSelectedSources))
                    @php
                        $ctxOk = collect($visibleSelectedSources)->where('extract_ok', true)->count();
                    @endphp
                    <span class="badge bg-primary">{{ $ctxOk }}</span>
                @endif
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="tab-checklist" data-bs-toggle="tab" data-bs-target="#pane-checklist" type="button" role="tab">
                Ček-lista
                @if($latest)
                    @php
                        $checked = $visibleChecklist->where('is_checked', true)->count();
                        $total = $visibleChecklist->count();
                    @endphp
                    <span class="badge bg-secondary">{{ $checked }}/{{ $total }}</span>
                @endif
            </button>
        </li>
    </ul>

    <div class="tab-content border border-top-0 rounded-bottom p-3 bg-white mb-4">
        @if(empty($hideCommercialData))
        <div class="tab-pane fade show active" id="pane-poredjenje" role="tabpanel">
            @include('tenders.partials.analiza-poredjenje', [
                'cmp' => $cmp ?? [],
                'latest' => $latest,
                'hideCommercialData' => $hideCommercialData ?? false,
            ])
        </div>
        @endif
        <div class="tab-pane fade {{ !empty($hideCommercialData) ? 'show active' : '' }}" id="pane-sporno" role="tabpanel">
            @if(!$latest)
                <p class="text-muted mb-0">Pokreni analizu nad izabranim dokumentima.</p>
            @elseif($visibleFindings->isEmpty() && in_array($latest->status, ['queued', 'processing'], true))
                <p class="text-muted mb-0">Analiza je u toku — sačekaj pa osveži stranicu.</p>
            @elseif($visibleFindings->isEmpty() && $latest->status === 'done')
                <p class="text-muted mb-0">AI nije upisao sporne stavke dostupne u ovom pregledu.</p>
            @elseif($visibleFindings->isEmpty())
                <p class="text-muted mb-0">Još nema spornih stavki. Pokreni analizu nad izabranim dokumentima.</p>
            @elseif(in_array($latest->status, ['queued', 'processing'], true))
                <p class="text-muted mb-0">Analiza je u toku — sačekaj pa osveži stranicu.</p>
            @else
                @php
                    $findingsByGroup = $visibleFindings->groupBy(fn ($f) => $f->work_group ?: 'ostalo');
                    $groupLabels = [
                        'projekat' => 'Ceo projekat / tender',
                        'AG' => 'AG / Građevinski',
                        'HVAC' => 'HVAC',
                        'EE' => 'EE',
                        'VIK' => 'ViK / Hidro',
                        'TKS' => 'TKS',
                        'FP' => 'Dojava požara',
                        'SAO' => 'Saobraćajnice',
                        'SIG' => 'Signalizacija',
                        'ZEL' => 'Zelenilo',
                        'SEC' => 'Obezbeđenje',
                        'OPSTI' => 'Opšti dokumenti',
                        'OSTALO' => 'Ostalo',
                        'ostalo' => 'Ostalo',
                    ];
                @endphp
                @foreach($findingsByGroup as $wg => $rows)
                    <h6 class="mt-3 mb-2">
                        <span class="badge bg-dark">{{ $wg }}</span>
                        {{ $groupLabels[$wg] ?? $wg }}
                        <span class="badge bg-secondary">{{ $rows->count() }}</span>
                    </h6>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle">
                            <thead>
                                <tr>
                                    <th>Ozbiljnost</th>
                                    <th>Tema</th>
                                    <th>Zašto</th>
                                    <th>Izvor</th>
                                    <th>Predlog</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rows as $f)
                                    <tr>
                                        <td>
                                            <span class="badge bg-{{ $severityClass[$f->severity] ?? 'secondary' }}">
                                                {{ $f->severity }}
                                            </span>
                                            @if($f->category)
                                                <div class="small text-muted">{{ $f->category }}</div>
                                            @endif
                                        </td>
                                        <td class="fw-semibold">{{ $f->title }}</td>
                                        <td class="small">{{ $f->reason }}</td>
                                        <td class="small text-muted">{{ $f->source_quote }}</td>
                                        <td class="small">{{ $f->suggestion }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
            @endif
        </div>

        <div class="tab-pane fade" id="pane-kontekst" role="tabpanel">
            @if(!$latest || empty($visibleSelectedSources))
                <p class="text-muted mb-0">Nema izabranih izvora. Pokreni analizu da se pročita kontekst dokumenata.</p>
            @else
                <p class="small text-muted mb-3">
                    Pregled pročitanog teksta (izvod). Za Excel ulaze samo izabrani sheetovi.
                    AI koristi ovaj kontekst za tab <strong>Sporno</strong>.
                </p>
                @foreach($visibleSelectedSources as $src)
                    @php
                        $hasExtractFlag = array_key_exists('extract_ok', $src);
                        $extractOk = !empty($src['extract_ok']);
                        $extractErr = $src['extract_error'] ?? null;
                    @endphp
                    <div class="border rounded mb-3 p-3">
                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                            <div>
                                <strong>{{ $src['name'] ?? basename($src['path'] ?? '') }}</strong>
                                @if(!empty($src['work_group']))
                                    <span class="badge bg-dark">{{ $src['work_group'] }}</span>
                                    <span class="small text-muted">{{ $src['work_group_label'] ?? '' }}</span>
                                @endif
                                @if(!empty($src['sheets']) && is_array($src['sheets']))
                                    <span class="badge bg-light text-dark">sheets: {{ implode(', ', $src['sheets']) }}</span>
                                @endif
                            </div>
                            <div class="small">
                                @if(!$hasExtractFlag)
                                    <span class="badge bg-secondary">na čekanju</span>
                                @elseif($extractOk)
                                    <span class="badge bg-success">pročitano</span>
                                    <span class="text-muted">{{ number_format((int) ($src['char_count'] ?? 0), 0, ',', '.') }} znakova</span>
                                    @if(!empty($src['qdrant_ok']))
                                        <span class="badge bg-info text-dark">Qdrant {{ $src['qdrant_chunks'] ?? '?' }} chunk</span>
                                    @elseif(array_key_exists('qdrant_ok', $src) && empty($src['qdrant_ok']))
                                        <span class="badge bg-warning text-dark" title="{{ $src['qdrant_error'] ?? '' }}">Qdrant greška</span>
                                    @endif
                                @else
                                    <span class="badge bg-danger">greška</span>
                                @endif
                            </div>
                        </div>
                        @if($extractErr)
                            <div class="alert alert-warning py-2 small mb-2">{{ $extractErr }}</div>
                        @endif
                        @if(!empty($src['excerpt']))
                            <pre class="small bg-light border rounded p-2 mb-0" style="white-space: pre-wrap; max-height: 280px; overflow:auto;">{{ $src['excerpt'] }}</pre>
                        @elseif(!$hasExtractFlag)
                            <p class="small text-muted mb-0">Još nije extractovan — klikni <strong>Ponovi extract + AI</strong> ili sačekaj / osveži (QUEUE ranije nije obrađivao job).</p>
                        @elseif(!$extractOk)
                            <p class="small text-muted mb-0">Extract nije uspeo za ovaj fajl.</p>
                        @endif

                        @php
                            $sourcePath = trim((string) ($src['path'] ?? ''));
                            $sourceComments = $commentsBySource->get($sourcePath, collect());
                        @endphp
                        <div class="border-top mt-3 pt-3">
                            <div class="fw-semibold small mb-2">Komentari dokumenta</div>
                            @forelse($sourceComments as $comment)
                                <div class="bg-light border rounded p-2 mb-2 small">
                                    <div class="d-flex justify-content-between gap-2 text-muted mb-1">
                                        <strong class="text-dark">{{ $comment->user?->name ?? 'Korisnik' }}</strong>
                                        <span>{{ optional($comment->created_at)->format('d.m.Y H:i') }}</span>
                                    </div>
                                    <div style="white-space:pre-wrap;">{{ $comment->body }}</div>
                                </div>
                            @empty
                                <p class="small text-muted mb-2">Još nema komentara.</p>
                            @endforelse
                            @if($sourcePath !== '')
                                <form method="POST" action="{{ route('tenders.analiza-dokumentacije.comments.store', [$tender, $latest]) }}">
                                    @csrf
                                    <input type="hidden" name="source_path" value="{{ $sourcePath }}">
                                    <div class="input-group input-group-sm">
                                        <textarea name="body" class="form-control" rows="2" maxlength="5000" required placeholder="Dodaj komentar na ovaj dokument…"></textarea>
                                        <button type="submit" class="btn btn-outline-primary">Sačuvaj komentar</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            @endif
        </div>

        <div class="tab-pane fade" id="pane-checklist" role="tabpanel">
            @if(!$latest || $visibleChecklist->isEmpty())
                <p class="text-muted mb-0">Ček-lista se kreira kad pokreneš analizu.</p>
            @else
                <ul class="list-group list-group-flush">
                    @foreach($visibleChecklist as $item)
                        <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                            <div>
                                <span class="{{ $item->is_checked ? 'text-decoration-line-through text-muted' : '' }}">
                                    {{ $item->label }}
                                </span>
                                @if($item->is_ai_suggested)
                                    <span class="badge bg-info text-dark">AI</span>
                                @endif
                            </div>
                            <form method="POST" action="{{ route('tenders.analiza-dokumentacije.checklist.toggle', [$tender, $item]) }}">
                                @csrf
                                <button type="submit" class="btn btn-sm {{ $item->is_checked ? 'btn-outline-secondary' : 'btn-outline-success' }}">
                                    {{ $item->is_checked ? 'Skini' : 'Označi' }}
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    @if($history->isNotEmpty())
        <details class="mb-4">
            <summary class="small text-muted">Istorija analiza</summary>
            <ul class="small mt-2">
                @foreach($history as $h)
                    <li>
                        <a href="{{ route('tenders.analiza-dokumentacije.show', [$tender, $h]) }}">#{{ $h->id }}</a>
                        — {{ $statusLabels[$h->status] ?? $h->status }}
                        — {{ optional($h->created_at)->format('d.m.Y H:i') }}
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('analiza-form');
    if (!form) return;

    const sheetsUrl = @json(route('tenders.analiza-dokumentacije.sheets', $tender));
    const csrf = form.querySelector('input[name="_token"]')?.value;

    form.querySelectorAll('.doc-check').forEach((checkbox) => {
        checkbox.addEventListener('change', async () => {
            const row = checkbox.closest('.list-group-item');
            const isSpreadsheet = row.dataset.spreadsheet === '1';
            const nameInput = row.querySelector('.doc-name-input');

            if (!isSpreadsheet) {
                if (nameInput) nameInput.disabled = !checkbox.checked;
                return;
            }

            const panel = row.querySelector('.sheet-panel');
            const list = row.querySelector('.sheet-list');
            if (!panel || !list) return;

            if (!checkbox.checked) {
                panel.classList.add('d-none');
                list.innerHTML = '';
                return;
            }

            panel.classList.remove('d-none');
            list.innerHTML = '<span class="text-muted">Učitavam sheetove…</span>';

            try {
                const res = await fetch(sheetsUrl + '?path=' + encodeURIComponent(row.dataset.path), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json();
                if (!data.ok) {
                    list.innerHTML = '<span class="text-danger">' + (data.error || 'Greška') + '</span>';
                    return;
                }
                if (!data.sheets || data.sheets.length === 0) {
                    list.innerHTML = '<span class="text-warning">Nema sheetova.</span>';
                    return;
                }
                const idx = checkbox.dataset.index;
                list.innerHTML = data.sheets.map((sheet, i) => {
                    const id = 'sheet-' + idx + '-' + i;
                    return '<div class="form-check">' +
                        '<input class="form-check-input sheet-check" type="checkbox" name="files[' + idx + '][sheets][]" value="' +
                        sheet.replace(/"/g, '&quot;') + '" id="' + id + '">' +
                        '<label class="form-check-label" for="' + id + '">' + sheet + '</label>' +
                        '</div>';
                }).join('');

                // path + name hidden when spreadsheet selected
                let pathHidden = row.querySelector('.sheet-path-input');
                if (!pathHidden) {
                    pathHidden = document.createElement('input');
                    pathHidden.type = 'hidden';
                    pathHidden.className = 'sheet-path-input';
                    pathHidden.name = 'files[' + idx + '][path]';
                    row.appendChild(pathHidden);
                }
                pathHidden.value = row.dataset.path;
                pathHidden.disabled = false;

                let nameHidden = row.querySelector('.sheet-name-input');
                if (!nameHidden) {
                    nameHidden = document.createElement('input');
                    nameHidden.type = 'hidden';
                    nameHidden.className = 'sheet-name-input';
                    nameHidden.name = 'files[' + idx + '][name]';
                    row.appendChild(nameHidden);
                }
                nameHidden.value = row.dataset.name;
                nameHidden.disabled = false;
            } catch (e) {
                list.innerHTML = '<span class="text-danger">Neuspelo učitavanje sheetova.</span>';
            }
        });
    });

    form.addEventListener('submit', (e) => {
        // Disable unchecked non-spreadsheet path inputs
        form.querySelectorAll('.list-group-item').forEach((row) => {
            const cb = row.querySelector('.doc-check');
            const isSpreadsheet = row.dataset.spreadsheet === '1';
            if (!cb) return;
            if (!cb.checked) {
                row.querySelectorAll('input[name^="files["]').forEach((inp) => {
                    if (inp.type !== 'checkbox' || !inp.classList.contains('doc-check')) {
                        inp.disabled = true;
                    }
                });
                cb.disabled = true; // so unchecked path not submitted for non-sheet
            } else if (isSpreadsheet) {
                // spreadsheet: path comes from hidden, not from checkbox name
                cb.removeAttribute('name');
                const sheetChecks = row.querySelectorAll('.sheet-check:checked');
                if (sheetChecks.length === 0) {
                    e.preventDefault();
                    alert('Za Excel fajl „' + row.dataset.name + '” izaberi bar jedan sheet.');
                }
            }
        });

        const anySelected = [...form.querySelectorAll('.doc-check')].some((c) => c.checked);
        if (!anySelected) {
            e.preventDefault();
            alert('Izaberi bar jedan dokument.');
        }
    });
})();
</script>
<script>
(function () {
    const table = document.getElementById('cmp-table');
    const filters = document.getElementById('cmp-filters');
    if (!table || !filters) return;
    filters.querySelectorAll('[data-cmp-filter]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const f = btn.getAttribute('data-cmp-filter');
            filters.querySelectorAll('button').forEach((b) => {
                b.classList.remove('btn-dark');
                if (!b.classList.contains('btn-outline-success')
                    && !b.classList.contains('btn-outline-secondary')
                    && !b.classList.contains('btn-outline-danger')
                    && !b.classList.contains('btn-outline-warning')
                    && !b.classList.contains('btn-outline-info')) {
                    b.classList.add('btn-outline-dark');
                }
            });
            btn.classList.remove('btn-outline-dark', 'btn-outline-success', 'btn-outline-secondary', 'btn-outline-danger', 'btn-outline-warning', 'btn-outline-info');
            btn.classList.add('btn-dark');
            table.querySelectorAll('.js-cmp-row').forEach((tr) => {
                const kinds = (tr.getAttribute('data-cmp-kinds') || '').split(/\s+/);
                tr.style.display = (f === 'all' || kinds.includes(f)) ? '' : 'none';
            });
        });
    });
})();
</script>
@endpush
