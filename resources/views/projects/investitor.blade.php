@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container ">
    <h2>Ugovor Investitor za projekat #{{ $projectId }}</h2>

    <form method="POST" action="{{ route('ugovor-investitor.update', $projectId) }}">
        @csrf
        @method('PUT')
        <div class="row justify-content-start">
            {{-- Polja za osnovni ugovor --}}
            <div class="card mb-3 p-3 border col-md-6">
                <h5>Osnovni podaci ugovora</h5>

                <div class="mb-2">
                    <label>Poslovni partner</label>
                    <select name="ugovor[poslovni_partner_id]" class="form-control">
                        @foreach(\App\Models\PoslovniPartner::all() as $partner)
                        <option value="{{ $partner->id }}" {{ ($ugovor->poslovni_partner_id ?? '') == $partner->id ? 'selected' : '' }}>
                            {{ $partner->name }}
                        </option>
                        @endforeach
                    </select>
                </div>

                <div class="mb-2">
                    <label>Vrednost ugovora</label>
                    <input type="number" step="0.01" name="ugovor[vrednost_ugovora]" value="{{ $ugovor->vrednost_ugovora ?? '' }}" class="form-control">
                </div>

                <div class="mb-2">
                    <label>Predmet ugovora</label>
                    <textarea name="ugovor[predmet_ugovora]" class="form-control">{{ $ugovor->predmet_ugovora ?? '' }}</textarea>
                </div>

                <div class="mb-2">
                    <label>Uslovi plaćanja / avansi</label>
                    <textarea name="ugovor[uslovi_placanja]" class="form-control">{{ $ugovor->uslovi_placanja ?? '' }}</textarea>
                </div>
                <div class="mb-2">
                    <label>Valuta plaćanja</label>
                    <textarea name="ugovor[valuta_placanja]" class="form-control">{{ $ugovor->valuta_placanja ?? '' }}</textarea>
                </div>
            </div>

            {{-- Grupa radova --}}
            <div id="grupe-radova-list" class="flex col-md-6 mb-3 p-3" style="flex-direction: column;">
                <h5>Grupa radova</h5>
                @if(!empty($ugovor->grupeRadova))
                @foreach($ugovor->grupeRadova as $index => $grupa)
                <div class="card mb-3 p-3 border grupa-radova-card">
                    <h6>Grupa radova #{{ $loop->iteration }}</h6>

                    <div class="mb-2">
                        <label>Naziv grupe radova</label>
                        <input type="text" name="grupe_radova[{{ $index }}][naziv]" value="{{ $grupa->naziv }}" class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Vrsta radova</label>
                        <input type="text" name="grupe_radova[{{ $index }}][vrsta]" value="{{ $grupa->vrsta }}" class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Početak radova</label>
                        <input type="date" name="grupe_radova[{{ $index }}][pocetak]" value="{{ $grupa->pocetak }}" class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Početak radova</label>
                        <input type="date" name="grupe_radova[new_${grupaIndex}][pocetak]" class="form-control">
                    </div>
                    <div class="mb-2">
                        <label>Kraj radova</label>
                        <input type="date" name="grupe_radova[new_${grupaIndex}][kraj]" class="form-control">
                    </div>

                    <button type="button" class="btn btn-danger remove-grupa mt-2">Obriši grupu</button>
                </div>
                @endforeach
                @endif
            </div>

            <button type="button" id="add-grupa" class="btn btn-secondary mt-3">Dodaj grupu radova</button>
            <button type="submit" class="btn btn-primary mt-3">Sačuvaj ugovor</button>
        </div>
    </form>
</div>

<script>
    let grupaIndex = {
        {
            !empty($ugovor - > grupeRadova) ? count($ugovor - > grupeRadova) : 0
        }
    };

    document.getElementById('add-grupa').addEventListener('click', function() {
        grupaIndex++;
        const container = document.getElementById('grupe-radova-list');

        const card = document.createElement('div');
        card.className = 'card mb-3 p-3 border grupa-radova-card';
        card.innerHTML = `
            <h6>Nova grupa radova</h6>
            <div class="mb-2">
                <label>Naziv grupe radova</label>
                <input type="text" name="grupe_radova[new_${grupaIndex}][naziv]" class="form-control">
            </div>
            <div class="mb-2">
                <label>Vrsta radova</label>
                <input type="text" name="grupe_radova[new_${grupaIndex}][vrsta]" class="form-control">
            </div>
            <div class="mb-2">
                <label>Avans / dodatni opis plaćanja</label>
                <textarea name="grupe_radova[new_${grupaIndex}][avans]" class="form-control"></textarea>
            </div>
            <button type="button" class="btn btn-danger remove-grupa mt-2">Obriši grupu</button>
        `;

        container.appendChild(card);

        card.querySelector('.remove-grupa').addEventListener('click', function() {
            card.remove();
        });
    });

    document.querySelectorAll('.remove-grupa').forEach(btn => {
        btn.addEventListener('click', function() {
            btn.closest('.grupa-radova-card').remove();
        });
    });
</script>
<style>
    .col-md-6 {
        float: left;
    }
</style>
@endsection