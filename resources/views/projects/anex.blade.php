@extends('layouts.app')
@section('content')
<div class="container">
    <h2>Aneks ugovor za projekat #{{ $project->name }}</h2>

    <form method="POST" action="{{ route('anex-ugovor-investitor.update') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="project_id" value="{{ $project->id }}">
        <input type="hidden" name="ugovor_investitor_id" value="{{ $ugovor->id ?? '' }}">

        <div class="card p-3 mb-3 border">
            <h5>Osnovni podaci aneksa</h5>

            <div class="mb-2">
                <label>Poslovni partner</label>
                <select name="anekso_ugovor[poslovni_partner_id]" class="form-select">
                    @foreach(\App\Models\PoslovniPartner::all() as $partner)
                        <option value="{{ $partner->id }}" @selected(($anex->poslovni_partner_id ?? null) == $partner->id)>
                            {{ $partner->naziv }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="mb-2">
                <label>Ugovorna vrednost</label>
                <input type="number" step="0.01" name="anekso_ugovor[vrednost_ugovora]" 
                       value="{{ $anex->vrednost_ugovora ?? '' }}" class="form-control">
            </div>

            <div class="mb-2">
                <label>Predmet ugovora</label>
                <textarea name="anekso_ugovor[predmet_ugovora]" class="form-control">{{ $anex->predmet_ugovora ?? '' }}</textarea>
            </div>

            <div class="mb-2">
                <label>Uslovi plaćanja / avansi</label>
                <textarea name="anekso_ugovor[uslovi_placanja]" class="form-control">{{ $anex->uslovi_placanja ?? '' }}</textarea>
            </div>

            <div class="mb-2">
                <label>Početak</label>
                <input type="date" name="anekso_ugovor[pocetak]" value="{{ $anex->pocetak ?? '' }}" class="form-control">
            </div>

            <div class="mb-2">
                <label>Kraj</label>
                <input type="date" name="anekso_ugovor[kraj]" value="{{ $anex->kraj ?? '' }}" class="form-control">
            </div>

            <div class="mb-2">
                <label>Valuta plaćanja</label>
                <input type="date" name="anekso_ugovor[valuta_placanja]" value="{{ $anex->valuta_placanja ?? '' }}" class="form-control">
            </div>

            <div class="mb-2">
                <label>Dokument (PDF)</label>
                @if(!empty($anex->ugovor_dokument_id))
                    <a href="{{ route('google.file', $anex->ugovor_dokument_id) }}" target="_blank">📄 Pogledaj postojeći dokument</a>
                @endif
                <input type="file" name="anekso_ugovor[dokument]" class="form-control" accept=".pdf">
            </div>
        </div>

        {{-- Grupe radova --}}
        <div id="grupe-radova-aneks">
            <h5>Grupe radova</h5>
            @foreach($anex->grupeRadova ?? [] as $index => $grupa)
            <div class="card p-3 mb-3 border grupa-radova-card">
                <div class="mb-2">
                    <label>Naziv</label>
                    <select name="anekso_grupe_radova[{{ $index }}][naziv]" class="form-select">
                        @foreach($grupe as $g)
                            <option value="{{ $g->naziv }}" @selected($grupa->naziv == $g->naziv)>{{ $g->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label>Vrsta</label>
                    <select name="anekso_grupe_radova[{{ $index }}][vrsta]" class="form-select">
                        @foreach($vrste as $v)
                            <option value="{{ $v->id }}" @selected(($grupa->pivot->vrsta_radova_id ?? '') == $v->id)>{{ $v->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label>Napomena / Avans</label>
                    <textarea name="anekso_grupe_radova[{{ $index }}][avans]" class="form-control">{{ $grupa->pivot->napomena ?? '' }}</textarea>
                </div>
                <button type="button" class="btn btn-sm btn-danger remove-grupa">Obriši</button>
            </div>
            @endforeach
        </div>

        <button type="button" id="add-grupa-aneks" class="btn btn-secondary mt-2">Dodaj grupu</button>

        <div class="mt-4">
            <button type="submit" class="btn btn-primary">Sačuvaj aneks</button>
        </div>
    </form>
</div>
{{-- Ispod forme --}}
@if($project->ugovorInvestitora)
    <h4 class="mt-5">Sačuvani aneksi</h4>
    @foreach($project->ugovorInvestitora as $ugovor)
        @if($ugovor->anexi->count())
            @foreach($ugovor->anexi as $anexItem)
                <div class="card p-3 mb-3 border">
                    <h5>Aneks #{{ $anexItem->id }} - Ugovor investitor #{{ $ugovor->id }}</h5>
                    <p><strong>Poslovni partner:</strong> {{ $anexItem->poslovniPartner->naziv ?? '-' }}</p>
                    <p><strong>Vrednost ugovora:</strong> {{ $anexItem->vrednost_ugovora ?? '-' }}</p>
                    <p><strong>Predmet:</strong> {{ $anexItem->predmet_ugovora ?? '-' }}</p>
                    <p><strong>Početak:</strong> {{ $anexItem->pocetak ?? '-' }} | <strong>Kraj:</strong> {{ $anexItem->kraj ?? '-' }}</p>
                    
                    @if($anexItem->ugovor_dokument_id)
                        <p><strong>Dokument:</strong> 
                            <a href="{{ route('google.file', $anexItem->ugovor_dokument_id) }}" target="_blank">
                                📄 Pogledaj dokument
                            </a>
                        </p>
                    @endif

                    @if($anexItem->grupeRadova->count())
                        <p><strong>Grupe radova:</strong></p>
                        <ul>
                            @foreach($anexItem->grupeRadova as $grupa)
                                <li>
                                    {{ $grupa->naziv }} 
                                    (Vrsta: {{ $grupa->pivot->vrsta_radova_id ?? '-' }}, 
                                    Napomena: {{ $grupa->pivot->napomena ?? '-' }})
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endforeach
        @else
            <p>Nema sačuvanih aneksa za ugovor investitor #{{ $ugovor->id }}</p>
        @endif
    @endforeach
@endif

@push('scripts')
<script>
let grupaIndexAneks = {{ isset($anex) ? $anex->grupeRadova->count() : 0 }};

document.getElementById('add-grupa-aneks').addEventListener('click', () => {
    const container = document.getElementById('grupe-radova-aneks');
    const index = grupaIndexAneks++;

    const grupeOptions = `@foreach($grupe as $g)<option value="{{ $g->naziv }}">{{ $g->naziv }}</option>@endforeach`;
    const vrsteOptions = `@foreach($vrste as $v)<option value="{{ $v->id }}">{{ $v->naziv }}</option>@endforeach`;

    const card = document.createElement('div');
    card.className = 'card p-3 mb-3 border grupa-radova-card';
    card.innerHTML = `
        <div class="mb-2">
            <label>Naziv</label>
            <select name="anekso_grupe_radova[new_${index}][naziv]" class="form-select">${grupeOptions}</select>
        </div>
        <div class="mb-2">
            <label>Vrsta</label>
            <select name="anekso_grupe_radova[new_${index}][vrsta]" class="form-select">${vrsteOptions}</select>
        </div>
        <div class="mb-2">
            <label>Napomena / Avans</label>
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
