@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h2>Ugovor Investitor za projekat #{{ $projectId }}</h2>

    <form method="POST" action="{{ route('ugovor-investitor.update', $projectId) }}">
        @csrf
        @method('PUT')

        <div class="row g-4 align-items-start">

            {{-- OSNOVNI UGOVOR --}}
            <div class="col-md-6">
                <div class="card p-3 border">
                    <h5>Osnovni podaci ugovora</h5>

                    <div class="mb-2">
                        <label>Poslovni partner</label>
                        <select name="ugovor[poslovni_partner_id]" class="form-select">
                            @foreach(\App\Models\PoslovniPartner::all() as $partner)
                            <option value="{{ $partner->id }}"
                                @selected(($ugovor->poslovni_partner_id ?? null) === $partner->id)>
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
                        <textarea name="ugovor[predmet_ugovora]" class="form-control">
                        {{ $ugovor->predmet_ugovora ?? '' }}</textarea>
                    </div>

                    <div class="mb-2">
                        <label>Uslovi plaćanja / avansi</label>
                        <textarea name="ugovor[uslovi_placanja]" class="form-control">
                        {{ $ugovor->uslovi_placanja ?? '' }}</textarea>
                    </div>
                    <div class="mb-2">
                        <label>Početak</label>
                        <input type="date"
                            name="grupe_radova[{{ $index }}][pocetak]"
                            value="{{ $grupa->pocetak }}"
                            class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Kraj</label>
                        <input type="date"
                            name="grupe_radova[{{ $index }}][kraj]"
                            value="{{ $grupa->kraj }}"
                            class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Valuta plaćanja</label>
                        <input type="text"
                            name="ugovor[valuta_placanja]"
                            value="{{ $ugovor->valuta_placanja ?? '' }}"
                            class="form-control">
                    </div>
                </div>
            </div>

            {{-- GRUPE RADOVA --}}
            <div class="col-md-6">
                <div id="grupe-radova-list">
                    <h5>Grupe radova</h5>

                    @foreach($ugovor->grupeRadova ?? [] as $index => $grupa)
                    <div class="card p-3 mb-3 border grupa-radova-card">
                        <h6>Grupa #{{ $loop->iteration }}</h6>

                        <div class="mb-2">
                            <label>Naziv</label>
                            <input type="text"
                                name="grupe_radova[{{ $index }}][naziv]"
                                value="{{ $grupa->naziv }}"
                                class="form-control">
                        </div>

                        <div class="mb-2">
                            <label>Vrsta radova</label>
                            <input type="text"
                                name="grupe_radova[{{ $index }}][vrsta]"
                                value="{{ $grupa->vrsta }}"
                                class="form-control">
                        </div>

                        <div class="mb-2">
                            <label>Avans / napomena</label>
                            <textarea name="grupe_radova[{{ $index }}][avans]" class="form-control">
                            {{ $grupa->avans }}</textarea>

                        <button type="button"
                            class="btn btn-sm btn-danger remove-grupa">
                            Obriši
                        </button>
                    </div>
                    @endforeach
                </div>

                <button type="button" id="add-grupa" class="btn btn-secondary mt-2">
                    Dodaj grupu
                </button>
            </div>

        </div>

        <div class="mt-4">
            <button type="submit" class="btn btn-primary">
                Sačuvaj ugovor
            </button>
        </div>

    </form>
</div>


@push('scripts')
<script>
let grupaIndex = {{ isset($ugovor) && $ugovor->grupeRadova ? $ugovor->grupeRadova->count() : 0 }};

    document.getElementById('add-grupa').addEventListener('click', () => {
        const container = document.getElementById('grupe-radova-list');
        const index = grupaIndex++;

        const card = document.createElement('div');
        card.className = 'card p-3 mb-3 border grupa-radova-card';
        card.innerHTML = `
            <h6>Nova grupa</h6>
            <div class="mb-2">
                <label>Naziv</label>
                <input type="text" name="grupe_radova[new_${index}][naziv]" class="form-control">
            </div>
            <div class="mb-2">
                <label>Vrsta</label>
                <input type="text" name="grupe_radova[new_${index}][vrsta]" class="form-control">
            </div>
            <div class="mb-2">
                <label>Avans / napomena</label>
                <textarea name="grupe_radova[new_${index}][avans]" class="form-control"></textarea>
            </div>
            <button type="button" class="btn btn-sm btn-danger remove-grupa">Obriši</button>
        `;

        container.appendChild(card);

        card.querySelector('.remove-grupa').onclick = () => card.remove();
    });

    document.querySelectorAll('.remove-grupa').forEach(btn => {
        btn.onclick = () => btn.closest('.grupa-radova-card').remove();
    });
</script>
@endpush
@endsection
