@php
    $pt = $percentTable ?? [];
    $groups = $pt['groups'] ?? [];
    $buckets = $pt['buckets'] ?? [];
    $summary = $pt['summary'] ?? [];
    $canEditPercents = !empty($percentEditReady);
@endphp

<div class="card mb-4">
    <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <strong>Prilog 1 — Procentualna izvedenost radova</strong>
            <span class="text-muted small ms-2">Datum: {{ $pt['as_of'] ?? '—' }}</span>
            @if(!empty($pt['has_manual_overrides']))
                <span class="badge bg-warning text-dark ms-1">ručno izmenjeno</span>
            @endif
        </div>
        @if($canEditPercents)
            <span class="small text-muted">Predlog iz dinamike — vrednosti možete korigovati i sačuvati.</span>
        @endif
    </div>
    <div class="card-body">
        <p class="small text-muted mb-3">{{ $pt['method_note'] ?? '' }}</p>
        @if(!empty($summary['iskljuceno_odlozeno']))
            <p class="small text-muted mb-3">
                Zbirni procenti: {{ $summary['stavki_u_zbiru'] ?? 0 }} stavki
                ({{ $summary['iskljuceno_odlozeno'] }} odloženih isključeno iz proseka).
            </p>
        @endif

        <form method="POST" action="{{ route('projects.nedeljni-izvestaj.save-procenti', $project) }}">
            @csrf
            <input type="hidden" name="week" value="{{ $weekStart }}">
            @foreach($queryForExport ?? [] as $k => $v)
                @if(is_array($v))
                    @foreach($v as $item)
                        <input type="hidden" name="{{ $k }}[]" value="{{ $item }}">
                    @endforeach
                @else
                    <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                @endif
            @endforeach

            <div class="row g-2 mb-3">
                @php
                    $summaryFields = [
                        'cumulative_pct' => 'Ukupna izvedenost (do datuma)',
                        'report_period_pct' => 'U periodu izveštaja',
                        'plan_next_15_pct' => 'Planirano narednih 15 dana',
                        'plan_next_30_pct' => 'Planirano narednih 30 dana',
                    ];
                @endphp
                @foreach($summaryFields as $key => $label)
                    <div class="col-md-3">
                        <div class="border rounded p-2 bg-light small">
                            <label class="text-muted d-block mb-1">{{ $label }}</label>
                            @if($canEditPercents)
                                <input type="text"
                                    name="percent_overrides[summary][{{ $key }}]"
                                    class="form-control form-control-sm fw-bold {{ !empty($summary[$key.'_manual']) ? 'border-warning' : '' }}"
                                    value="{{ isset($summary[$key]) ? number_format($summary[$key], 1, '.', '') : '' }}"
                                    placeholder="predlog">
                            @else
                                <div class="fw-bold fs-5">
                                    @if(isset($summary[$key]))
                                        {{ number_format($summary[$key], 1, ',', '.') }}%
                                    @else
                                        —
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0" style="font-size: 0.8rem;">
                    <thead class="table-light">
                        <tr>
                            <th style="min-width: 220px;">Grupa / stavka</th>
                            <th class="text-center" style="min-width: 88px;">Do {{ $pt['as_of'] ?? '' }}</th>
                            @foreach($buckets as $bucket)
                                <th class="text-center" style="min-width: 88px; white-space: pre-line;">{{ $bucket['label'] ?? '' }}</th>
                            @endforeach
                            <th class="text-center">Plan IR</th>
                            <th class="text-center">Realni</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($groups as $group)
                            <tr class="table-secondary">
                                <td colspan="{{ 4 + count($buckets) }}"><strong>{{ $group['label'] ?? '' }}</strong></td>
                            </tr>
                            @foreach($group['vrste'] ?? [] as $vrsta)
                                @if(!empty($vrsta['label']))
                                    <tr class="table-light">
                                        <td colspan="{{ 4 + count($buckets) }}" class="ps-3"><em>{{ $vrsta['label'] }}</em></td>
                                    </tr>
                                @endif
                                @foreach($vrsta['stavke'] ?? [] as $row)
                                    @include('projects.partials.nedeljni-izvestaj-procenti-row', [
                                        'row' => $row,
                                        'buckets' => $buckets,
                                        'canEdit' => $canEditPercents,
                                        'statusOptions' => $statusOptions ?? [],
                                    ])
                                @endforeach
                            @endforeach
                            @foreach($group['stavke'] ?? [] as $row)
                                @include('projects.partials.nedeljni-izvestaj-procenti-row', [
                                    'row' => $row,
                                    'buckets' => $buckets,
                                    'canEdit' => $canEditPercents,
                                    'statusOptions' => $statusOptions ?? [],
                                ])
                            @endforeach
                        @empty
                            <tr>
                                <td colspan="{{ 4 + count($buckets) }}" class="text-muted text-center py-3">
                                    Nema stavki dinamike za izračun procenata (proverite verziju i datume IR / realne).
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($canEditPercents)
                <div class="mt-3 d-flex justify-content-end">
                    <button type="submit" class="btn btn-sm btn-warning btn-outline-dark">
                        Sačuvaj procente (ručne izmene)
                    </button>
                </div>
            @else
                <p class="small text-warning mt-2 mb-0">
                    Pokrenite migracije (<code>php artisan migrate</code>) da biste mogli da čuvate ručne procente.
                </p>
            @endif
        </form>
    </div>
</div>
