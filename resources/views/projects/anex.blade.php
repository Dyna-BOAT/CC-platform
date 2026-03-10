@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h2>Aneks ugovor za projekat #{{ $project->name }}</h2>

    <form method="POST" action="{{ route('anex-ugovor-investitor.update') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="project_id" value="{{ $project->id }}">
        <input type="hidden" name="ugovor_investitor_id" value="{{ $ugovor->id ?? '' }}">
        @if(!empty($anex->id))
        <input type="hidden" name="anex_id" value="{{ $anex->id }}">
        @endif

        <div class="row g-4">
            {{-- LEVA KOLONA: Osnovni podaci i dokument --}}
            <div class="col-md-6">
                <div class="card p-3 mb-3 border">
                    <h5>Osnovni podaci aneksa</h5>

                    <div class="mb-2">
                        <label>Investitor</label>
                        <input type="text" name="anekso_ugovor[poslovni_partner_id]"
                               value="{{ $project->ugovorInvestitora->first()?->poslovniPartner?->id ?? '' }}" 
                               class="form-control" hidden>

                        <input type="text" name="anekso_ugovor[poslovni_partner_name]"
                               value="{{ $project->ugovorInvestitora->first()?->poslovniPartner?->naziv ?? '' }}" 
                               class="form-control" readonly>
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
                        <input type="date" name="anekso_ugovor[pocetak]" value="{{ isset($anex->pocetak) ? $anex->pocetak?->format('Y-m-d') :'' }}" class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Kraj</label>
                        <input type="date" name="anekso_ugovor[kraj]" value="{{ isset($anex->kraj) ? $anex->kraj?->format('Y-m-d') : '' }}" class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Valuta plaćanja</label>
                        <input type="text" name="anekso_ugovor[valuta_placanja]" value="{{ $anex->valuta_placanja ?? '' }}" class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Dokument (PDF)</label>
                        @if(!empty($anex->ugovor_dokument_id))
                            <p class="small text-muted mb-1">
                                <a href="https://drive.google.com/file/d/{{ $anex->ugovor_dokument_id }}/view" target="_blank" rel="noopener noreferrer">📄 Pogledaj postojeći dokument</a>
                            </p>
                            <p class="small text-secondary mb-1">Izaberite novi fajl da <strong>zamenite</strong> postojeći dokument (aneks ostaje isti).</p>
                        @endif
                        <input type="file" name="anekso_ugovor[dokument]" class="form-control" accept=".pdf">
                    </div>
                </div>
            </div>

            {{-- DESNA KOLONA: Grupe radova --}}
            <div class="col-md-6">
                <h5>Grupe radova</h5>
                <div id="grupe-radova-aneks">
                    @foreach($anex->grupeRadova ?? [] as $index => $grupa)
                        <div class="card p-3 mb-3 border grupa-radova-card">
                            <div class="mb-2">
                                <label>Naziv</label>
                                <select name="anekso_grupe_radova[{{ $index }}][naziv]" class="form-select select2 grupa-select">
                                    @foreach($grupe as $g)
                                        <option value="{{ $g->id }}" @selected($grupa->id == $g->id)>{{ $g->naziv }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-2">
                                <label>Vrste radova (multi-select)</label>
                                <select name="anekso_grupe_radova[{{ $index }}][vrste_radova][]" class="form-select select2 vrste-select" multiple>
                                    @foreach($vrste as $v)
                                        <option value="{{ $v->id }}" data-grupa="{{ $v->grupa_radova_id ?? '' }}" @selected($v->id == $grupa->pivot->vrsta_radova_id)>{{ $v->naziv }}</option>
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
                <button type="button" id="add-grupa-aneks" class="btn btn-sm btn-secondary mt-2">Dodaj grupu</button>
            </div>
        </div>

        <div class="mt-4">
            <button type="submit" class="btn btn-primary">{{ isset($isEdit) && $isEdit ? 'Sačuvaj izmene' : 'Dodaj aneks' }}</button>
        </div>
    </form>
</div>

{{-- JS za dodavanje/grupe i select2 filter --}}
@push('scripts')
<script>
let grupaIndexAneks = {{ isset($anex) ? $anex->grupeRadova?->count() : 0 }};

document.getElementById('add-grupa-aneks').addEventListener('click', () => {
    const container = document.getElementById('grupe-radova-aneks');
    const index = grupaIndexAneks++;

    const grupeOptions = `@foreach($grupe as $g)<option value="{{ $g->id }}">{{ $g->naziv }}</option>@endforeach`;
    const vrsteOptions = `@foreach($vrste as $v)<option value="{{ $v->id }}" data-grupa="{{ $v->grupa_radova_id ?? '' }}">{{ $v->naziv }}</option>@endforeach`;

    const card = document.createElement('div');
    card.className = 'card p-3 mb-3 border grupa-radova-card';
    card.innerHTML = `
        <div class="mb-2">
            <label>Naziv</label>
            <select name="anekso_grupe_radova[new_${index}][naziv]" class="form-select select2 grupa-select">
                <option value="">-- izaberi --</option>
                ${grupeOptions}
            </select>
        </div>
        <div class="mb-2">
            <label>Vrste radova (multi-select)</label>
            <select name="anekso_grupe_radova[new_${index}][vrste_radova][]" class="form-select select2 vrste-select" multiple>
                ${vrsteOptions}
            </select>
        </div>
        <div class="mb-2">
            <label>Napomena / Avans</label>
            <textarea name="anekso_grupe_radova[new_${index}][avans]" class="form-control"></textarea>
        </div>
        <button type="button" class="btn btn-sm btn-danger remove-grupa">Obriši</button>
    `;
    container.appendChild(card);

    initSelect2(card);
    setupGrupaFilter(card);
});

document.querySelectorAll('.remove-grupa').forEach(btn => {
    btn.onclick = () => btn.closest('.grupa-radova-card').remove();
});

function initSelect2(card) {
    $(card).find('.select2').select2({
        placeholder: function() {
            return $(this).is('[multiple]') ? 'Izaberite vrste radova' : 'Izaberite';
        },
        allowClear: true
    });
}

function setupGrupaFilter(card) {
    const grupaSelect = card.querySelector('.grupa-select');
    const vrsteSelect = card.querySelector('.vrste-select');
    if (grupaSelect && vrsteSelect) {
        const filterOptions = () => {
            const selectedGrupa = grupaSelect.value;
            const options = vrsteSelect.querySelectorAll('option');
            options.forEach(option => {
                if (selectedGrupa === '' || option.getAttribute('data-grupa') === selectedGrupa) {
                    option.style.display = '';
                } else {
                    option.style.display = 'none';
                    option.selected = false;
                }
            });
            $(vrsteSelect).trigger('change.select2');
        };
        grupaSelect.addEventListener('change', filterOptions);
        filterOptions();
    }
}

// Inicijalizuj select2 i filter za postojeće grupe
document.querySelectorAll('.grupa-radova-card').forEach(card => {
    initSelect2(card);
    setupGrupaFilter(card);
});

// Početak/Kraj su type="date", valuta_placanja je tekst — Flatpickr nije potreban
</script>
@endpush

@push('styles')
<link rel="stylesheet" href="{{ asset('css/flatpickr.min.css') }}">
@endpush

@push('scripts')
<script src="{{ asset('js/flatpickr.min.js') }}"></script>
<script src="{{ asset('js/flatpickr-sr.js') }}"></script>
@endpush

@endsection
