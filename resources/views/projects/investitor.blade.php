@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h2>Ugovor Investitor za projekat #{{ $projectId }}</h2>

    <form method="POST" action="{{ route('ugovor-investitor.update', $projectId) }}" enctype="multipart/form-data">
        @csrf
        <!-- @method('PUT') -->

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
                        <label>Valuta plaćanja</label>
                        <input type="text"
                            name="ugovor[valuta_placanja]"
                            value="{{ $ugovor->valuta_placanja ?? '' }}"
                            class="form-control">
                    </div>
                    <div class="mb-2">
                        <label>Ugovor – dokument (PDF)</label>

                        @if(!empty($ugovor->ugovor_dokument_google_file_id))
                            <div class="mb-1">
                                <a href="https://drive.google.com/file/d/{{ $ugovor->google_file_id }}/view"
                                target="_blank"
                                class="text-decoration-none fw-semibold">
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
                <div id="grupe-radova-list">
                    <h5>Grupe radova</h5>

                    @foreach($ugovor->grupeRadova ?? [] as $index => $grupa)
                    <div class="card p-3 mb-3 border grupa-radova-card">
                        <h6>Grupa #{{ $loop->iteration }}</h6>

                        <div class="mb-2">
                            <label>Naziv grupe</label>
                            <input type="text"
                                name="grupe_radova[{{ $index }}][naziv]"
                                value="{{ $grupa->naziv }}"
                                class="form-control">
                        </div>

                        <div class="mb-2">
                            <label>Vrsta radova</label>
                            <select name="grupe_radova[{{ $index }}][vrsta_radova_id]" class="form-select">
                                @foreach(\App\Models\VrstaRadova::all() as $vrsta)
                                    <option value="{{ $vrsta->id }}"
                                        @selected($vrsta->id == $grupa->pivot->vrsta_radova_id)>
                                        {{ $vrsta->naziv }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="mb-2">
                            <label>Napomena / avans</label>
                            <textarea name="grupe_radova[{{ $index }}][napomena]" class="form-control">{{ $grupa->pivot->napomena ?? '' }}</textarea>
                        </div>

                        <button type="button" class="btn btn-sm btn-danger remove-grupa">Obriši</button>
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
{{-- ANEKS UGOVORA --}}
@if(!empty($ugovor->ugovor_dokument))
<div class="col-12 mt-4">
    <div class="card p-3 border">
        <h5>Aneks ugovora</h5>

        {{-- Osnovni podaci za aneks --}}
        <div class="mb-2">
            <label>Poslovni partner</label>
            <select name="anekso_ugovor[poslovni_partner_id]" class="form-select">
                @foreach(\App\Models\PoslovniPartner::all() as $partner)
                <option value="{{ $partner->id }}"
                    @selected(($ugovor->anekso_ugovor->poslovni_partner_id ?? null) === $partner->id)>
                    {{ $partner->naziv }}
                </option>
                @endforeach
            </select>
        </div>

        <div class="mb-2">
            <label>Ugovorna vrednost</label>
            <input type="number" step="0.01"
                name="anekso_ugovor[vrednost_ugovora]"
                value="{{ $ugovor->anekso_ugovor->vrednost_ugovora ?? '' }}"
                class="form-control">
        </div>

        <div class="mb-2">
            <label>Predmet ugovora</label>
            <textarea name="anekso_ugovor[predmet_ugovora]" class="form-control" rows="2">{{ $ugovor->anekso_ugovor->predmet_ugovora ?? '' }}</textarea>
        </div>

        <div class="mb-2">
            <label>Uslovi plaćanja / avansi</label>
            <textarea name="anekso_ugovor[uslovi_placanja]" class="form-control" rows="2">{{ $ugovor->anekso_ugovor->uslovi_placanja ?? '' }}</textarea>
        </div>

        <div class="mb-2">
            <label>Početak</label>
            <input type="date"
                name="anekso_ugovor[pocetak]"
                value="{{ $ugovor->anekso_ugovor->pocetak ?? '' }}"
                class="form-control">
        </div>

        <div class="mb-2">
            <label>Kraj</label>
            <input type="date"
                name="anekso_ugovor[kraj]"
                value="{{ $ugovor->anekso_ugovor->kraj ?? '' }}"
                class="form-control">
        </div>

        <div class="mb-2">
            <label>Valuta plaćanja</label>
            <input type="text"
                name="anekso_ugovor[valuta_placanja]"
                value="{{ $ugovor->anekso_ugovor->valuta_placanja ?? '' }}"
                class="form-control">
        </div>

        {{-- Dokument aneksa --}}
        <div class="mb-2">
            <label>Aneks – dokument (PDF)</label>
            @if(!empty($ugovor->anekso_ugovor->dokument))
            <div class="mb-1">
                <a href="{{ route('google.file', $ugovor->anekso_ugovor->dokument) }}" target="_blank"
                    class="text-decoration-none fw-semibold">
                    📄 Pogledaj postojeći aneks
                </a>
            </div>
            @endif
            <input type="file"
                name="anekso_ugovor[dokument]"
                class="form-control"
                accept=".pdf">
        </div>

        {{-- Grupe radova za aneks --}}
        <div id="grupe-radova-aneks">
            <h5>Grupe radova (Aneks)</h5>

            @foreach($ugovor->anekso_ugovor->grupeRadova ?? [] as $index => $grupa)
            <div class="card p-3 mb-3 border grupa-radova-card">
                <h6>Grupa #{{ $loop->iteration }}</h6>

                <div class="mb-2">
                    <label>Naziv</label>
                    <input type="text"
                        name="anekso_grupe_radova[{{ $index }}][naziv]"
                        value="{{ $grupa->naziv }}"
                        class="form-control">
                </div>

                <div class="mb-2">
                    <label>Vrsta radova</label>
                    <input type="text"
                        name="anekso_grupe_radova[{{ $index }}][vrsta]"
                        value="{{ $grupa->vrsta }}"
                        class="form-control">
                </div>

                <div class="mb-2">
                    <label>Avans / napomena</label>
                    <textarea name="anekso_grupe_radova[{{ $index }}][avans]" class="form-control">{{ $grupa->pivot->avans ?? '' }}</textarea>
                </div>

                <button type="button" class="btn btn-sm btn-danger remove-grupa">Obriši</button>
            </div>
            @endforeach
        </div>

        <button type="button" id="add-grupa-aneks" class="btn btn-secondary mt-2">Dodaj grupu (Aneks)</button>

    </div>
</div>
@endif

@push('scripts')
<script>
let grupaIndexAneks = {{ isset($ugovor->anekso_ugovor) && $ugovor->anekso_ugovor->grupeRadova ? $ugovor->anekso_ugovor->grupeRadova->count() : 0 }};

document.getElementById('add-grupa-aneks')?.addEventListener('click', () => {
    const container = document.getElementById('grupe-radova-aneks');
    const index = grupaIndexAneks++;

    const card = document.createElement('div');
    card.className = 'card p-3 mb-3 border grupa-radova-card';
    card.innerHTML = `
        <h6>Nova grupa (Aneks)</h6>
        <div class="mb-2">
            <label>Naziv</label>
            <input type="text" name="anekso_grupe_radova[new_${index}][naziv]" class="form-control">
        </div>
        <div class="mb-2">
            <label>Vrsta</label>
            <input type="text" name="anekso_grupe_radova[new_${index}][vrsta]" class="form-control">
        </div>
        <div class="mb-2">
            <label>Avans / napomena</label>
            <textarea name="anekso_grupe_radova[new_${index}][avans]" class="form-control"></textarea>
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
