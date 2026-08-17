@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<style>
    .oc-cell-ok { background: #ffffff; }
    .oc-cell-changed { background: #ffe0b2; }
    .oc-cell-missing { background: #ffcdd2; }
    .oc-cell-added { background: #bbdefb; }
    .oc-table th, .oc-table td { font-size: 0.82rem; vertical-align: top; }
    .oc-sticky { position: sticky; left: 0; background: #f8f9fa; z-index: 2; }
</style>

<div class="container-fluid px-3" style="max-width: 1400px;">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
        <div>
            <h2 class="fw-bold mb-1">{{ $comparison->title ?: ('Poređenje #'.$comparison->id) }}</h2>
            <p class="text-muted small mb-0">
                Status: <span class="badge text-bg-{{ $comparison->status === 'ready' ? 'success' : ($comparison->status === 'failed' ? 'danger' : 'warning') }}">{{ $comparison->status }}</span>
                @if($comparison->tender) · Tender: {{ $comparison->tender->name }}@endif
                @if($comparison->project) · Projekat: {{ $comparison->project->name }}@endif
                · {{ optional($comparison->created_at)->format('d.m.Y H:i') }}
            </p>
            @if($comparison->predmer_name || $comparison->predmer_url)
                <div class="small mt-1">
                    Predmer:
                    @if($comparison->predmer_url)
                        <a href="{{ $comparison->predmer_url }}" target="_blank" rel="noopener">{{ $comparison->predmer_name ?: 'Drive' }}</a>
                    @else
                        {{ $comparison->predmer_name }}
                    @endif
                </div>
            @endif
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('offer-comparison.index', array_filter(['tender_id' => $comparison->tender_id, 'project_id' => $comparison->project_id])) }}"
               class="btn btn-outline-secondary btn-sm">← Lista</a>
            @if($comparison->tender_id)
                <a href="{{ route('analiza.ponuda', $comparison->tender_id) }}" class="btn btn-outline-secondary btn-sm">Saglasnosti na ponude</a>
            @endif
            <form method="POST" action="{{ route('offer-comparison.rerun', $comparison) }}">
                @csrf
                <button type="submit" class="btn btn-outline-primary btn-sm"
                        onclick="return confirm('Ponovo izračunati poređenje (isti fajlovi sa Drive)?');">
                    Ponovo izračunaj
                </button>
            </form>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif
    @if($comparison->error_message)
        <div class="alert alert-danger">{{ $comparison->error_message }}</div>
    @endif

    <div class="small mb-2">
        <span class="badge oc-cell-ok border text-dark">OK</span>
        <span class="badge oc-cell-changed text-dark">Izmenjeno</span>
        <span class="badge oc-cell-missing text-dark">Obrisano / nema</span>
        <span class="badge oc-cell-added text-dark">Dodata pozicija</span>
    </div>

    @if($comparison->status === 'ready' || $comparison->lines->isNotEmpty())
        @php $bids = $comparison->bids; @endphp
        <div class="table-responsive border rounded">
            <table class="table table-bordered table-sm oc-table mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="oc-sticky">Šifra / rb</th>
                        <th>Opis</th>
                        <th>JM</th>
                        <th>Predmer kol.</th>
                        <th>Predmer jc</th>
                        <th>Predmer uk.</th>
                        @foreach($bids as $bid)
                            <th colspan="3" class="text-center">{{ $bid->displayLabel() }}</th>
                        @endforeach
                    </tr>
                    <tr>
                        <th class="oc-sticky"></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        <th></th>
                        @foreach($bids as $bid)
                            <th>kol.</th>
                            <th>jc</th>
                            <th>uk.</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($comparison->lines as $line)
                        <tr>
                            <td class="oc-sticky">
                                <div class="fw-semibold">{{ $line->sifra ?: '—' }}</div>
                                @if($line->redni_broj)
                                    <div class="text-muted">rb {{ $line->redni_broj }}</div>
                                @endif
                            </td>
                            <td style="min-width:180px;max-width:280px;">{{ \Illuminate\Support\Str::limit($line->opis, 120) }}</td>
                            <td>{{ $line->jm ?: '—' }}</td>
                            <td>{{ $line->predmer_kolicina !== null ? number_format($line->predmer_kolicina, 2, ',', '.') : '—' }}</td>
                            <td>{{ $line->predmer_cena !== null ? number_format($line->predmer_cena, 2, ',', '.') : '—' }}</td>
                            <td>{{ $line->predmer_ukupno !== null ? number_format($line->predmer_ukupno, 2, ',', '.') : '—' }}</td>
                            @foreach($bids as $bid)
                                @php $v = $line->valueForBid($bid->id); @endphp
                                @if(!$v)
                                    <td class="oc-cell-missing" colspan="3">—</td>
                                @else
                                    <td class="{{ $v->cssClass() }}">
                                        {{ $v->kolicina !== null ? number_format($v->kolicina, 2, ',', '.') : '—' }}
                                    </td>
                                    <td class="{{ $v->cssClass() }}">
                                        {{ $v->cena !== null ? number_format($v->cena, 2, ',', '.') : '—' }}
                                    </td>
                                    <td class="{{ $v->cssClass() }}">
                                        {{ $v->ukupno !== null ? number_format($v->ukupno, 2, ',', '.') : '—' }}
                                        @if($v->status === 'missing')
                                            <div class="small">nema</div>
                                        @elseif($v->status === 'added')
                                            <div class="small">novo</div>
                                        @elseif($v->status === 'changed')
                                            <div class="small">Δ</div>
                                        @endif
                                    </td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="small text-muted mt-2">{{ $comparison->lines->count() }} stavki · {{ $bids->count() }} ponuda</div>
    @elseif($comparison->status === 'processing')
        <div class="alert alert-warning">Obrada u toku — osveži stranicu za trenutak.</div>
    @else
        <div class="alert alert-secondary">Nema rezultata.</div>
    @endif
</div>
@endsection
