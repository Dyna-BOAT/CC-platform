@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h2>Ugovor - Investitor – projekat: #{{ $projectId }}</
    h2>

    <form method="POST"
          action="{{ route('ugovor-investitor.update', $projectId) }}"
          enctype="multipart/form-data">
        @csrf
        <div class="d-flex justify-content-between align-items-center mb-3 sticky-top bg-white py-2"
            style="z-index: 100; border-bottom: 1px solid #eee;">
            
            <div class="fw-semibold text-muted">
                Ugovor investitor
            </div>

            <div class="d-flex gap-2">
                <button type="submit"
                        form="ugovor-investitor-form"
                        class="btn btn-sm btn-primary">
                    💾 Sačuvaj
                </button>

                <button type="button"
                        id="add-aneks"
                        class="btn btn-sm btn-outline-secondary">
                    ➕ Aneks
                </button>
            </div>
        </div>

        <div class="row g-4">

            {{-- OSNOVNI PODACI UGOVORA --}}
            <div class="col-md-6">
                <div class="card p-3 border">
                    <h5>Osnovni podaci</h5>

                    <div class="mb-2">
                        <label>Poslovni partner | Investitor</label>
                        <select name="ugovor[poslovni_partner_id]" class="form-select">
                            @foreach(\App\Models\PoslovniPartner::all() as $partner)
                                <option value="{{ $partner->id }}"
                                    @selected(($ugovor->poslovni_partner_id ?? null) == $partner->id)>
                                    {{ $partner->naziv }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-2">
                        <label>Ugovorna vrednost</label>
                        <input type="number" step="0.01"
                               name="ugovor[vrednost_ugovora]"
                               value="{{ $ugovor->vrednost_ugovora ?? '' }}"
                               class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Predmet ugovora</label>
                        <textarea name="ugovor[predmet_ugovora]"
                                  class="form-control">{{ $ugovor->predmet_ugovora ?? '' }}</textarea>
                    </div>

                    <div class="mb-2">
                        <label>Uslovi plaćanja</label>
                        <textarea name="ugovor[uslovi_placanja]"
                                  class="form-control">{{ $ugovor->uslovi_placanja ?? '' }}</textarea>
                    </div>

                    <div class="mb-2">
                        <label>Početak</label>
                        <input type="date"
                               name="ugovor[pocetak]"
                               value="{{ $ugovor->pocetak ?? '' }}"
                               class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Kraj</label>
                        <input type="date"
                               name="ugovor[kraj]"
                               value="{{ $ugovor->kraj ?? '' }}"
                               class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Valuta</label>
                        <input type="text"
                               name="ugovor[valuta_placanja]"
                               value="{{ $ugovor->valuta_placanja ?? '' }}"
                               class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Ugovor (PDF)</label>

                        @if(!empty($ugovor->ugovor_dokument_google_file_id))
                            <div class="mb-1">
                                <a href="https://drive.google.com/file/d/{{ $ugovor->ugovor_dokument_google_file_id }}/view"
                                   target="_blank"
                                   class="fw-semibold text-decoration-none">
                                    📄 Pogledaj postojeći ugovor
                                </a>
                            </div>
                        @endif

                        <input type="file"
                               name="ugovor[dokument]"
                               class="form-control"
                               accept=".pdf">
                    </div>
                </div>
            </div>

            {{-- GRUPE RADOVA --}}
            <div class="col-md-6">
                <h5>Grupe radova</h5>

                <div id="grupe-radova-list">
                    @foreach($ugovor->grupeRadova ?? [] as $index => $grupa)
                        <div class="card p-3 mb-3 border grupa-radova-card">
                            <h6>Grupa #{{ $loop->iteration }}</h6>

                            <div class="mb-2">
                                <label>Grupa radova</label>
                                <select name="grupe_radova[{{ $index }}][grupa_radova_id]"
                                        class="form-select">
                                    <option value="">-- izaberi --</option>
                                    @foreach($grupe as $g)
                                        <option value="{{ $g->id }}"
                                            @selected($g->id == $grupa->id)>
                                            {{ $g->naziv }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-2">
                                <label>Vrsta radova</label>
                                <select name="grupe_radova[{{ $index }}][vrsta_radova_id]"
                                        class="form-select">
                                    <option value="">-- izaberi --</option>
                                    @foreach($vrsta as $v)
                                        <option value="{{ $v->id }}"
                                            @selected($v->id == $grupa->pivot->vrsta_radova_id)>
                                            {{ $v->naziv }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-2">
                                <label>Napomena</label>
                                <textarea name="grupe_radova[{{ $index }}][napomena]"
                                          class="form-control">{{ $grupa->pivot->napomena }}</textarea>
                            </div>

                            <button type="button"
                                    class="btn btn-sm btn-danger remove-grupa">
                                Obriši
                            </button>
                        </div>
                    @endforeach
                </div>

                <button type="button"
                        id="add-grupa"
                        class="btn btn-secondary mt-2">
                    Dodaj grupu
                </button>
            </div>
        </div>

        <div class="mt-4">
            <button class="btn btn-primary">Sačuvaj ugovor</button>
        </div>
    </form>
</div>

{{-- SCRIPTS --}}
@push('scripts')
<script>
    let grupaIndex = {{ $ugovor->grupeRadova?->count() ?? 0 }};

    document.getElementById('add-grupa').addEventListener('click', () => {
        const container = document.getElementById('grupe-radova-list');
        const index = grupaIndex++;

        const card = document.createElement('div');
        card.className = 'card p-3 mb-3 border grupa-radova-card';
        card.innerHTML = `
            <h6>Nova grupa</h6>

            <div class="mb-2">
                <label>Grupa radova</label>
                <select name="grupe_radova[new_${index}][grupa_radova_id]" class="form-select">
                    <option value="">-- izaberi --</option>
                    @foreach($grupe as $g)
                        <option value="{{ $g->id }}">{{ $g->naziv }}</option>
                    @endforeach
                </select>
            </div>

            <div class="mb-2">
                <label>Vrsta radova</label>
                <select name="grupe_radova[new_${index}][vrsta_radova_id]" class="form-select">
                    <option value="">-- izaberi --</option>
                    @foreach($vrsta as $v)
                        <option value="{{ $v->id }}">{{ $v->naziv }}</option>
                    @endforeach
                </select>
            </div>

            <div class="mb-2">
                <label>Napomena</label>
                <textarea name="grupe_radova[new_${index}][napomena]"
                          class="form-control"></textarea>
            </div>

            <button type="button" class="btn btn-sm btn-danger remove-grupa">
                Obriši
            </button>
        `;

        container.appendChild(card);
        card.querySelector('.remove-grupa').onclick = () => card.remove();
    });

    document.querySelectorAll('.remove-grupa').forEach(btn => {
        btn.onclick = () => btn.closest('.grupa-radova-card').remove();
    });
</script>
@endpush
<style>
    .card {
        font-size: 0.85rem;
    }

    .card h5 {
        font-size: 0.95rem;
        margin-bottom: .75rem;
    }

    .card h6 {
        font-size: 0.85rem;
        margin-bottom: .5rem;
    }

    label {
        font-size: 0.75rem;
        font-weight: 600;
        margin-bottom: 2px;
    }

    .form-control,
    .form-select {
        font-size: 0.8rem;
        padding: .25rem .5rem;
    }

    textarea.form-control {
        min-height: 60px;
    }

    .btn-sm {
        font-size: 0.7rem;
        padding: .2rem .45rem;
    }
</style>
@endsection
