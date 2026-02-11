@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5>{{ $ugovor ? 'Izmeni' : 'Novi' }} ugovor - Investitor – projekat: {{ $project->name }}</h5>
        <a href="{{ route('ugovor-investitor.lista', $projectId) }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Nazad na listu
        </a>
    </div>

    <form method="POST"
        action="{{ route('ugovor-investitor.update', ['projectID' => $projectId, 'ugovorId' => $ugovor->id ?? null]) }}"
        enctype="multipart/form-data">
        @csrf
        <div class="d-flex justify-content-between align-items-center mb-3 sticky-top bg-white py-2"
            style="z-index: 100; border-bottom: 1px solid #eee;">
            <div class="mt-4">
                <button class="btn btn-sm btn-primary">
                    💾 Sačuvaj
                </button>
            </div>
            <div class="d-flex gap-2">
                @if($ugovor)
                <a href="{{ route('ugovor-investitor.aneksi', ['projectID' => $projectId, 'ugovorId' => $ugovor->id]) }}"
                    class="btn btn-sm btn-outline-warning mb-3">
                    <i class="bi bi-file-plus"></i> Aneksi ({{ $ugovor?->anexi?->count() ?? 0 }})
                </a>
                @endif
            </div>
        </div>

        <div class="row g-4">

            {{-- OSNOVNI PODACI UGOVORA --}}
            <div class="col-md-6">
                <div class="card p-3 border">
                    <h5>Osnovni podaci</h5>

                    <div class="mb-2">
                        <label>Poslovni partner | Investitor</label>
                        <select name="ugovor[poslovni_partner_id]" class="form-select select2">
                            @foreach(\App\Models\PoslovniPartner::all() as $partner)
                            <option value="{{ $partner->id }}"
                                {{ old('ugovor.poslovni_partner_id', $ugovor->poslovni_partner_id ?? null) == $partner->id ? 'selected' : '' }}>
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
                            value="{{ $ugovor?->pocetak?->format('Y-m-d') ?? '' }}"
                            class="form-control">
                    </div>

                    <div class="mb-2">
                        <label>Kraj</label>
                        <input type="date"
                            name="ugovor[kraj]"
                            value="{{ $ugovor?->kraj?->format('Y-m-d') ?? '' }}"
                            class="form-control">
                    </div>

                    <!-- <div class="mb-2">
                        <label>Valuta plaćanja</label>
                        <input type="text"
                            name="ugovor[valuta_placanja]"
                            value="{{ $ugovor?->valuta_placanja ?? '' }}"
                            class="form-control"
                            placeholder="npr. Avansno, 30 dana, itd.">
                    </div> -->

                    <div class="mb-2">
                        <label>Valuta</label>
                        <select name="ugovor[valuta]" class="form-control">
                            <option value="">-- Izaberi --</option>
                            <option value="RSD" {{ ($ugovor?->valuta ?? '') == 'RSD' ? 'selected' : '' }}>RSD</option>
                            <option value="EUR" {{ ($ugovor?->valuta ?? '') == 'EUR' ? 'selected' : '' }}>EUR</option>
                            <option value="USD" {{ ($ugovor?->valuta ?? '') == 'USD' ? 'selected' : '' }}>USD</option>
                        </select>
                    </div>

                    <div class="mb-2">
                        <label>Avans (%)</label>
                        <select name="ugovor[avans_procenat]" class="form-select">
                            @php $selectedAvans = old('ugovor.avans_procenat', $ugovor->avans_procenat ?? null); @endphp
                            @for($p=0;$p<=100;$p+=5)
                                <option value="{{ $p }}" {{ (string)$selectedAvans === (string)$p ? 'selected' : '' }}>{{ $p }}%</option>
                            @endfor
                        </select>
                    </div>

                    <div class="mb-2 row">
                        <div class="col-md-6">
                            <label>Privremena situacija - broj dana</label>
                            <input type="number" min="0" name="ugovor[privremena_situacija_dana]" class="form-control" value="{{ old('ugovor.privremena_situacija_dana', $ugovor->privremena_situacija_dana ?? '') }}">
                        </div>
                        <div class="col-md-6">
                            <label>Okončana situacija - broj dana</label>
                            <input type="number" min="0" name="ugovor[okoncana_situacija_dana]" class="form-control" value="{{ old('ugovor.okoncana_situacija_dana', $ugovor->okoncana_situacija_dana ?? '') }}">
                        </div>
                    </div>

                    <div class="mb-2">
                        <label>Polisa osiguranja (PDF)</label>
                        @if(!empty($ugovor->polisa_osiguranja_google_file_id))
                        <div class="mb-1">
                            <a href="https://drive.google.com/file/d/{{ $ugovor?->polisa_osiguranja_google_file_id }}/view" target="_blank" class="fw-semibold text-decoration-none">📄 Pogledaj postojeću polisu</a>
                        </div>
                        @endif
                        <input type="file" name="ugovor[polisa_osiguranja]" class="form-control" accept=".pdf">
                    </div>

                    <div class="mb-2">
                        <label>Instrument osiguranja</label>
                        @php
                            $garancijaTip = old('ugovor.garancija_tip', isset($ugovor) ? ((($ugovor->menica ?? false) ? 'menica' : ((!empty($ugovor->bank_garancije ?? null)) ? 'bankarska_garancija' : null))) : null);
                        @endphp
                        <select name="ugovor[garancija_tip]" class="form-select">
                            <option value="">-- Izaberi --</option>
                            <option value="bankarska_garancija" {{ $garancijaTip === 'bankarska_garancija' ? 'selected' : '' }}>Bankarske garancije</option>
                            <option value="menica" {{ $garancijaTip === 'menica' ? 'selected' : '' }}>Menica</option>
                        </select>

                        <div class="mt-3">
                            <label class="d-block">Tipovi (označite sve primenjive)</label>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="ugovor[bank_garancije][]" value="avans" id="bank_avans" @if(in_array('avans', $ugovor->bank_garancije ?? [])) checked @endif>
                                <label class="form-check-label" for="bank_avans">Avans</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="ugovor[bank_garancije][]" value="dobro_izvrsenje" id="bank_dobro" @if(in_array('dobro_izvrsenje', $ugovor->bank_garancije ?? [])) checked @endif>
                                <label class="form-check-label" for="bank_dobro">Dobro izvršenje posla</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="ugovor[bank_garancije][]" value="garancija_otklanjanje" id="bank_otklanjanje" @if(in_array('garancija_otklanjanje', $ugovor->bank_garancije ?? [])) checked @endif>
                                <label class="form-check-label" for="bank_otklanjanje">Garancija za otklanjanje nedostataka u garantnom roku</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="ugovor[bank_garancije][]" value="depozit" id="bank_depozit" @if(in_array('depozit', $ugovor->bank_garancije ?? [])) checked @endif>
                                <label class="form-check-label" for="bank_depozit">Depozit</label>
                            </div>
                        </div>

                        <div class="mt-2">
                            <label>Dokument bankarske garancije / menice (PDF)</label>
                            @if(!empty($ugovor->bank_garancija_dokument_google_file_id))
                            <div class="mb-1">
                                <a href="https://drive.google.com/file/d/{{ $ugovor?->bank_garancija_dokument_google_file_id }}/view" target="_blank" class="fw-semibold text-decoration-none">📄 Pogledaj postojeći dokument</a>
                            </div>
                            @endif
                            <input type="file" name="ugovor[bank_garancija_dokument]" class="form-control" accept=".pdf">
                        </div>
                    </div>

                    <div class="mb-2">
                        <label>Ugovor (PDF)</label>

                        @if(!empty($ugovor->ugovor_dokument_google_file_id))
                        <div class="mb-1">
                            <a href="https://drive.google.com/file/d/{{ $ugovor?->ugovor_dokument_google_file_id }}/view"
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
                    @foreach($ugovor?->grupeRadova ?? [] as $index => $grupa)
                    <div class="card p-3 mb-3 border grupa-radova-card">
                        <h6>Grupa #{{ $loop->iteration }}</h6>

                        <div class="mb-2">
                            <label>Grupa radova</label>
                            <select name="grupe_radova[{{ $index }}][grupa_radova_id]"
                                class="form-select select2">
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
                            <label>Vrsta radova (multi-select)</label>
                            <select name="grupe_radova[{{ $index }}][vrste_radova][]"
                                class="form-select select2" multiple>
                                @foreach($vrsta as $v)
                                <option value="{{ $v->id }}"
                                    data-grupa="{{ $v->grupa_radova_id ?? '' }}"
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
                    class="btn btn-sm btn-secondary mt-2">
                    Dodaj grupu
                </button>
            </div>
        </div>
    </form>
</div>
@push('scripts')
<script>
    let grupaIndex = {{ isset($ugovor) ? $ugovor->grupeRadova->count() : 0 }};

    document.getElementById('add-grupa').addEventListener('click', () => {
        const container = document.getElementById('grupe-radova-list');
        const index = grupaIndex++;

        const card = document.createElement('div');
        card.className = 'card p-3 mb-3 border grupa-radova-card';
        card.innerHTML = `
            <h6>Nova grupa</h6>

            <div class="mb-2">
                <label>Grupa radova</label>
                <select name="grupe_radova[new_${index}][grupa_radova_id]" class="form-select select2">
                    <option value="">-- izaberi --</option>
                    @foreach($grupe as $g)
                        <option value="{{ $g->id }}">{{ $g->naziv }}</option>
                    @endforeach
                </select>
            </div>

            <div class="mb-2">
                <label>Vrsta radova (multi-select)</label>
                <select name="grupe_radova[new_${index}][vrste_radova][]" class="form-select select2" multiple>
                    @foreach($vrsta as $v)
                        <option value="{{ $v->id }}" data-grupa="{{ $v->grupa_radova_id ?? '' }}">{{ $v->naziv }}</option>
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
        // Initialize select2 for new selects
        card.querySelectorAll('.select2').forEach(el => {
            $(el).select2({
                placeholder: el.multiple ? 'Izaberite vrste radova' : 'Izaberite',
                allowClear: true
            });
        });
        // Add filter for vrste
        const grupaSelect = card.querySelector('select[name*="grupa_radova_id"]');
        const vrsteSelect = card.querySelector('select[name*="vrste_radova"]');
        if (grupaSelect && vrsteSelect) {
            grupaSelect.addEventListener('change', function() {
                const selectedGrupa = this.value;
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
            });
        }
        card.querySelector('.remove-grupa').onclick = () => card.remove();
    });

    document.querySelectorAll('.remove-grupa').forEach(btn => {
        btn.onclick = () => btn.closest('.grupa-radova-card').remove();
    });

    // Add filter for existing groups
    document.querySelectorAll('.grupa-radova-card').forEach(card => {
        const grupaSelect = card.querySelector('select[name*="grupa_radova_id"]');
        const vrsteSelect = card.querySelector('select[name*="vrste_radova"]');
        if (grupaSelect && vrsteSelect) {
            grupaSelect.addEventListener('change', function() {
                const selectedGrupa = this.value;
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
            });
            // Trigger initial filter if grupa is selected
            if (grupaSelect.value) {
                grupaSelect.dispatchEvent(new Event('change'));
            }
        }
    });
</script>
@endpush

<script>
    $(document).ready(function() {
        $('.select2').select2({
            placeholder: function() {
                return $(this).is('[multiple]') ? 'Izaberite vrste radova' : 'Izaberite';
            },
            allowClear: true
        });
    });
</script>

@endsection