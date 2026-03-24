@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">Spisak kategorija radova</h4>
        <a href="{{ route('kategorije.index') }}" class="btn btn-sm btn-outline-secondary">Nazad na upravljanje</a>
    </div>

    @if($grupe->isEmpty())
        <div class="alert alert-info mb-0">Nema unetih grupa radova.</div>
    @else
        <div class="accordion" id="grupeAccordion">
            @foreach($grupe as $grupa)
                @php
                    $vrste = $vrsteByGrupa->get($grupa->id, collect());
                @endphp
                <div class="accordion-item mb-2">
                    <h2 class="accordion-header" id="grupaHead{{ $grupa->id }}">
                        <button class="accordion-button {{ $loop->first ? '' : 'collapsed' }}" type="button"
                                data-bs-toggle="collapse" data-bs-target="#grupaBody{{ $grupa->id }}"
                                aria-expanded="{{ $loop->first ? 'true' : 'false' }}" aria-controls="grupaBody{{ $grupa->id }}">
                            <span class="badge bg-dark me-2">{{ $grupa->sifra ?: '-' }}</span>
                            <strong>{{ $grupa->naziv }}</strong>
                            <span class="text-muted ms-2">({{ $vrste->count() }} vrste)</span>
                        </button>
                    </h2>
                    <div id="grupaBody{{ $grupa->id }}" class="accordion-collapse collapse {{ $loop->first ? 'show' : '' }}"
                         aria-labelledby="grupaHead{{ $grupa->id }}" data-bs-parent="#grupeAccordion">
                        <div class="accordion-body">
                            @if($vrste->isEmpty())
                                <div class="text-muted small">Nema vrsta radova u ovoj grupi.</div>
                            @else
                                @foreach($vrste as $vrsta)
                                    @php
                                        $pozicije = $pozicijeByVrsta->get($vrsta->id, collect());
                                    @endphp
                                    <div class="card mb-2">
                                        <div class="card-header bg-light py-2">
                                            <span class="badge bg-secondary me-2">{{ $vrsta->sifra ?: '-' }}</span>
                                            <strong>{{ $vrsta->naziv }}</strong>
                                            <span class="text-muted ms-2">({{ $pozicije->count() }} pozicije)</span>
                                        </div>
                                        <div class="card-body py-2">
                                            @if($pozicije->isEmpty())
                                                <div class="text-muted small">Nema pozicija radova.</div>
                                            @else
                                                @foreach($pozicije as $pozicija)
                                                    @php
                                                        $podpozicije = $podpozicijeByPozicija->get($pozicija->id, collect());
                                                    @endphp
                                                    <div class="border rounded p-2 mb-2">
                                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                                            <span class="badge bg-info text-dark">{{ $pozicija->sifra ?: '-' }}</span>
                                                            <strong>{{ $pozicija->naziv }}</strong>
                                                            @if($pozicija->jedinica_mere)
                                                                <span class="badge bg-light text-dark border">JM: {{ $pozicija->jedinica_mere }}</span>
                                                            @endif
                                                            <span class="text-muted small">({{ $podpozicije->count() }} podpozicije)</span>
                                                        </div>

                                                        @if($podpozicije->isEmpty())
                                                            <div class="text-muted small">Nema podpozicija.</div>
                                                        @else
                                                            <ul class="list-group list-group-flush">
                                                                @foreach($podpozicije as $podpozicija)
                                                                    <li class="list-group-item py-1 px-0 border-0">
                                                                        <span class="badge bg-warning text-dark me-2">{{ $podpozicija->sifra ?: '-' }}</span>
                                                                        {{ $podpozicija->naziv }}
                                                                    </li>
                                                                @endforeach
                                                            </ul>
                                                        @endif
                                                    </div>
                                                @endforeach
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
