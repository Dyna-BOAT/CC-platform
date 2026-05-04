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

    @if($stavke->isEmpty())
        <div class="alert alert-info">
            Nema podataka u tabeli <code>account_mappings</code> za bilans uspeha.
            Pokrenite migracije i seeder: <code>php artisan migrate</code> i <code>php artisan db:seed --class=AccountMappingsSeeder</code>
            (kolona <code>report_type</code> se popunjava migracijom <code>add_report_type_to_account_mappings</code>).
        </div>
    @else
        <div class="accordion" id="bilansUspehaAccordion">
            @foreach($groupedByNazivKonta as $nazivKonta => $stavkeGrupe)
                @php $loopIndex = $loop->index; @endphp
                <div class="accordion-item">
                    <h2 class="accordion-header" id="heading-bu-{{ $loopIndex }}">
                        <button class="accordion-button {{ $loopIndex > 0 ? 'collapsed' : '' }}" type="button"
                            data-bs-toggle="collapse" data-bs-target="#collapse-bu-{{ $loopIndex }}"
                            aria-expanded="{{ $loopIndex === 0 ? 'true' : 'false' }}"
                            aria-controls="collapse-bu-{{ $loopIndex }}">
                            <span class="fw-semibold">{{ $nazivKonta }}</span>
                            <span class="badge bg-secondary ms-2">{{ $stavkeGrupe->count() }} stav.</span>
                        </button>
                    </h2>
                    <div id="collapse-bu-{{ $loopIndex }}" class="accordion-collapse collapse {{ $loopIndex === 0 ? 'show' : '' }}"
                        aria-labelledby="heading-bu-{{ $loopIndex }}" data-bs-parent="#bilansUspehaAccordion">
                        <div class="accordion-body p-0">
                            <ul class="list-group list-group-flush">
                                @foreach($stavkeGrupe as $s)
                                    <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <div>
                                            <span class="text-muted small">Grupa računa</span>
                                            <div class="fw-medium">{{ $s->account_group ?: '—' }}</div>
                                        </div>
                                        <div class="text-end">
                                            <span class="text-muted small">AOP</span>
                                            <div><span class="badge bg-light text-dark border">{{ $s->aop_code ?: '—' }}</span></div>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <p class="text-muted small mt-3 mb-0">Ukupno stavki: {{ $stavke->count() }} · Grupa po nazivu konta: {{ $groupedByNazivKonta->count() }}</p>
    @endif
</div>
@endsection
