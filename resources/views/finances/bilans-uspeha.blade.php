@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h2 class="h4 mb-1">Bilans uspeha</h2>
            <p class="text-muted small mb-0">Stavke grupisane po nazivu konta (mapiranje AOP / grupa računa).</p>
        </div>
        <a href="{{ route('finances.finansije') }}" class="btn btn-sm btn-outline-secondary">← Finansijski pregled</a>
    </div>

    @if(!empty($error))
        <div class="alert alert-danger">
            Greška pri čitanju iz FIN baze: {{ $error }}
        </div>
    @endif

    <form method="GET" action="{{ route('finances.bilans-uspeha') }}" class="card card-body mb-3">
        <div class="row g-2">
            <div class="col-md-2 d-flex align-items-end">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" value="1" id="compare_years" name="compare_years"
                        @checked((bool)($compareYears ?? false))>
                    <label class="form-check-label small text-muted" for="compare_years">
                        Uporedno po godinama
                    </label>
                </div>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Datum od</label>
                <input type="date" name="datum_od" value="{{ $filters['datum_od'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Datum do</label>
                <input type="date" name="datum_do" value="{{ $filters['datum_do'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Status</label>
                <input name="status" value="{{ $filters['status'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. KNJ">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Tip</label>
                <input name="tip" value="{{ $filters['tip'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. UR">
            </div>
            <div class="col-md-4">
                <label class="form-label small text-muted mb-1">Opis</label>
                <input name="opis" value="{{ $filters['opis'] ?? '' }}" class="form-control form-control-sm" placeholder="pretraga po opisu">
            </div>
            <div class="col-md-4">
                <label class="form-label small text-muted mb-1">Partner</label>
                <input name="partner" value="{{ $filters['partner'] ?? '' }}" class="form-control form-control-sm" placeholder="naziv partnera">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">OJ</label>
                <input name="oj" value="{{ $filters['oj'] ?? '' }}" class="form-control form-control-sm" placeholder="organizaciona jedinica">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">PIB</label>
                <input name="pib" value="{{ $filters['pib'] ?? '' }}" class="form-control form-control-sm" placeholder="PIB">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">Broj naloga</label>
                <input name="broj_naloga" value="{{ $filters['broj_naloga'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. 2026/">
            </div>

            <div class="col-md-4 d-flex align-items-end gap-2">
                <button class="btn btn-sm btn-primary" type="submit">Primeni filter</button>
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('finances.bilans-uspeha') }}">Poništi filtere</a>
            </div>
        </div>
        <div class="small text-muted mt-2">
            Bilans uspeha koristi mapiranje iz <code>account_mappings</code>, a iz FIN baze uzima zbirne stavke po kontu (kao „Grupisano (broj konta)” na strani „Finansije – po kontu”).
        </div>
    </form>

    @if($stavke->isEmpty())
        <div class="alert alert-info">
            Nema podataka u tabeli <code>account_mappings</code> za bilans uspeha.
            Pokrenite migracije i seeder: <code>php artisan migrate</code> i <code>php artisan db:seed --class=Database\\Seeders\\AccountMappingsSeeder</code>.
        </div>
    @else
        @if(($groups ?? collect())->isEmpty())
            <div class="alert alert-warning">
                Nema FIN stavki koje ulaze u bilans uspeha za izabrane filtere (ili mapiranje ne pokriva konta u podacima).
            </div>
        @else
        <div class="accordion" id="bilansUspehaAccordion">
            @foreach($groups as $nazivKonta => $kontoRows)
                @php $loopIndex = $loop->index; @endphp
                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading-bu-{{ $loopIndex }}">
                        <button class="accordion-button {{ $loopIndex > 0 ? 'collapsed' : '' }}" type="button"
                            data-bs-toggle="collapse" data-bs-target="#collapse-bu-{{ $loopIndex }}"
                            aria-expanded="{{ $loopIndex === 0 ? 'true' : 'false' }}"
                            aria-controls="collapse-bu-{{ $loopIndex }}">
                            <span class="fw-semibold">{{ $nazivKonta }}</span>
                            @php $t = $totalsByDesc[$nazivKonta] ?? null; @endphp
                            <span class="badge bg-secondary ms-2">{{ $kontoRows->count() }} konta</span>
                            @if($t)
                                <span class="badge bg-light text-dark border ms-2">
                                    Duguje: {{ number_format((float)($t->duguje ?? 0), 2, ',', '.') }}
                                </span>
                                <span class="badge bg-light text-dark border ms-1">
                                    Potražuje: {{ number_format((float)($t->potrazuje ?? 0), 2, ',', '.') }}
                                </span>
                            @endif
                        </button>
                    </h2>
                    <div id="collapse-bu-{{ $loopIndex }}" class="accordion-collapse collapse {{ $loopIndex === 0 ? 'show' : '' }}"
                        aria-labelledby="heading-bu-{{ $loopIndex }}" data-bs-parent="#bilansUspehaAccordion">
                        <div class="accordion-body p-0">
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Konto</th>
                                            <th>Naziv konta</th>
                                            <th class="text-end">Stavki</th>
                                            <th class="text-end">Duguje</th>
                                            <th class="text-end">Potražuje</th>
                                            <th class="text-end">Razlika</th>
                                            <th class="text-end">Akcije</th>
                                            @if(!empty($compareYears) && !empty($yearCols))
                                                @foreach($yearCols as $y)
                                                    <th class="text-end">Duguje {{ (int)$y }}</th>
                                                    <th class="text-end">Potražuje {{ (int)$y }}</th>
                                                @endforeach
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($kontoRows as $r)
                                            @php
                                                $dug = (float)($r->duguje ?? 0);
                                                $pot = (float)($r->potrazuje ?? 0);
                                            @endphp
                                            <tr>
                                                <td><span class="badge bg-light text-dark border">{{ $r->konto_broj ?? '' }}</span></td>
                                                <td>{{ $r->konto_naziv ?? '' }}</td>
                                                <td class="text-end">{{ (int)($r->stavki ?? 0) }}</td>
                                                <td class="text-end">{{ number_format($dug, 2, ',', '.') }}</td>
                                                <td class="text-end">{{ number_format($pot, 2, ',', '.') }}</td>
                                                <td class="text-end">{{ number_format($pot - $dug, 2, ',', '.') }}</td>
                                                <td class="text-end">
                                                    <a class="btn btn-sm btn-outline-primary"
                                                       href="{{ route('finances.kontoStavke', array_filter(array_merge(($filters ?? []), ['view' => 'detaljno', 'konto' => ($r->konto_broj ?? '')]))) }}">
                                                        Detalji
                                                    </a>
                                                </td>
                                                @if(!empty($compareYears) && !empty($yearCols))
                                                    @foreach($yearCols as $y)
                                                        @php
                                                            $k1 = 'duguje_'.$y;
                                                            $k2 = 'potrazuje_'.$y;
                                                            $dugY = (float)($r->$k1 ?? 0);
                                                            $potY = (float)($r->$k2 ?? 0);
                                                        @endphp
                                                        <td class="text-end">{{ number_format($dugY, 2, ',', '.') }}</td>
                                                        <td class="text-end">{{ number_format($potY, 2, ',', '.') }}</td>
                                                    @endforeach
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <p class="text-muted small mt-3 mb-0">
            Mapiranje stavki bilansa: {{ $stavke->count() }} · Prikazano grupa: {{ $groups->count() }}
        </p>
        @endif
    @endif
</div>
@endsection
