@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h1>Izmeni Poslovnog Partnera</h1>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('partners.update', $partner) }}">
        @csrf
        @method('PUT')
        <div class="form-group">
            <label for="naziv">Naziv</label>
            <input type="text" class="form-control @error('naziv') is-invalid @enderror" id="naziv" name="naziv" value="{{ old('naziv', $partner->naziv) }}" required>
            @error('naziv') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ old('email', $partner->email) }}">
            @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="form-group">
            <label for="website">Website</label>
            <input type="text" class="form-control" id="website" name="website" value="{{ old('website', $partner->website) }}" placeholder="npr. example.com">
        </div>
        <div class="form-group">
            <label for="pib">PIB</label>
            <input type="text" class="form-control @error('pib') is-invalid @enderror" id="pib" name="pib" value="{{ old('pib', $partner->pib) }}" required>
            @error('pib') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </div>
        <div class="form-group">
            <label for="identifikacioni_broj">Identifikacioni Broj</label>
            <input type="text" class="form-control" id="identifikacioni_broj" name="identifikacioni_broj" value="{{ old('identifikacioni_broj', $partner->identifikacioni_broj) }}">
        </div>
        <div class="form-group">
            <label for="mesto">Mesto</label>
            <input type="text" class="form-control" id="mesto" name="mesto" value="{{ old('mesto', $partner->mesto) }}">
        </div>
        <div class="form-group">
            <label for="drzava">Država</label>
            <input type="text" class="form-control" id="drzava" name="drzava" value="{{ old('drzava', $partner->drzava) }}">
        </div>
        <div class="form-group">
            <label for="broj_dana_placanja">Broj dana plaćanja</label>
            <input type="number" class="form-control" id="broj_dana_placanja" name="broj_dana_placanja" min="0" max="365" value="{{ old('broj_dana_placanja', $partner->broj_dana_placanja) }}">
        </div>
        <div class="form-group">
            <label for="datum_placanja">Datum plaćanja</label>
            <input type="date" class="form-control" id="datum_placanja" name="datum_placanja" value="{{ old('datum_placanja', $partner->datum_placanja) }}">
        </div>
        <div class="form-group">
            <label for="tip">Tip</label>
            <select class="form-control" id="tip" name="tip" required>
                <option value="">Izaberite tip</option>
                @foreach(\App\Models\PoslovniPartner::tipOptions() as $value => $label)
                    <option value="{{ $value }}" {{ old('tip', $partner->tip) == $value ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            @if(old('tip', $partner->tip) === \App\Models\PoslovniPartner::TIP_OSTALO)
                <small id="tip-ostalo-hint" class="text-muted d-block mt-1">Partneri tipa „Ostalo“ ne pojavljuju se u listama i autocomplete pretragama.</small>
            @else
                <small id="tip-ostalo-hint" class="text-muted d-block mt-1" style="display:none;">Partneri tipa „Ostalo“ ne pojavljuju se u listama i autocomplete pretragama.</small>
            @endif
        </div>
        <div class="form-group">
            <label for="subcategory_id">Potkategorija</label>
            <select class="form-control" id="subcategory_id" name="subcategory_id">
                <option value="">Izaberi potkategoriju</option>
                @foreach($subcategories as $sub)
                    <option value="{{ $sub->id }}" {{ (string) old('subcategory_id', (string) $partner->subcategory_id) === (string) $sub->id ? 'selected' : '' }}>{{ $sub->naziv }}</option>
                @endforeach
            </select>
        </div>

        <div class="form-group">
            <label for="primarna_delatnost">Primarna delatnost</label>
            <textarea class="form-control" id="primarna_delatnost" name="primarna_delatnost" rows="3" placeholder="Opis čime se bavi firma...">{{ old('primarna_delatnost', $partner->primarna_delatnost) }}</textarea>
        </div>

        <div class="form-group">
            <label for="partner_status">Status</label>
            <select class="form-control" id="partner_status" name="partner_status">
                @php $st = old('partner_status', $partner->partner_status); @endphp
                <option value="">—</option>
                <option value="proveriti_bilanse" @selected($st === 'proveriti_bilanse')>Proveriti bilanse</option>
                <option value="aktivan" @selected($st === 'aktivan')>Aktivan</option>
                <option value="potencijalni_partner" @selected($st === 'potencijalni_partner')>Potencijalni partner</option>
                <option value="nije_za_saradnju" @selected($st === 'nije_za_saradnju')>Nije za saradnju</option>
            </select>
        </div>

        <div class="form-group">
            <label for="partner_status_komentar">Komentar (status)</label>
            <textarea class="form-control" id="partner_status_komentar" name="partner_status_komentar" rows="2">{{ old('partner_status_komentar', $partner->partner_status_komentar) }}</textarea>
        </div>
        <div id="podizvodjac-meta" style="display:none;">
            <div class="form-group">
                <label for="kadrovski_potencijal">Kadrovski potencijal</label>
                <select class="form-control" id="kadrovski_potencijal" name="kadrovski_potencijal">
                    <option value="">Izaberi opciju</option>
                    <option value="Visok" {{ old('kadrovski_potencijal', $partner->kadrovski_potencijal) == 'Visok' ? 'selected' : '' }}>Visok</option>
                    <option value="Srednji" {{ old('kadrovski_potencijal', $partner->kadrovski_potencijal) == 'Srednji' ? 'selected' : '' }}>Srednji</option>
                    <option value="Nizak" {{ old('kadrovski_potencijal', $partner->kadrovski_potencijal) == 'Nizak' ? 'selected' : '' }}>Nizak</option>
                </select>
            </div>
            <div class="form-group">
                <label for="inostranstvo">Inostranstvo</label>
                <select class="form-control" id="inostranstvo" name="inostranstvo">
                    <option value="">Izaberi opciju</option>
                    <option value="Da" {{ old('inostranstvo', $partner->inostranstvo) == 'Da' ? 'selected' : '' }}>Da</option>
                    <option value="Ne" {{ old('inostranstvo', $partner->inostranstvo) == 'Ne' ? 'selected' : '' }}>Ne</option>
                </select>
            </div>
            <div class="form-group">
                <label for="fleksibilnost_placanja">Fleksibilnost u plaćanju</label>
                <select class="form-control" id="fleksibilnost_placanja" name="fleksibilnost_placanja">
                    <option value="">Izaberi opciju</option>
                    <option value="Visoka" {{ old('fleksibilnost_placanja', $partner->fleksibilnost_placanja) == 'Visoka' ? 'selected' : '' }}>Visoka</option>
                    <option value="Srednja" {{ old('fleksibilnost_placanja', $partner->fleksibilnost_placanja) == 'Srednja' ? 'selected' : '' }}>Srednja</option>
                    <option value="Niska" {{ old('fleksibilnost_placanja', $partner->fleksibilnost_placanja) == 'Niska' ? 'selected' : '' }}>Niska</option>
                </select>
            </div>
        </div>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                const tipEl = document.getElementById('tip');
                const metaEl = document.getElementById('podizvodjac-meta');
                function toggleMeta() {
                    if (tipEl.value === 'podizvodjac') {
                        metaEl.style.display = '';
                    } else {
                        metaEl.style.display = 'none';
                        // reset values when hidden
                        ['kadrovski_potencijal','inostranstvo','fleksibilnost_placanja'].forEach(id => {
                            const el = document.getElementById(id);
                            if (el) el.value = '';
                        });
                    }
                }
                tipEl.addEventListener('change', toggleMeta);
                tipEl.addEventListener('change', function () {
                    const hint = document.getElementById('tip-ostalo-hint');
                    if (hint) {
                        hint.style.display = tipEl.value === 'ostalo' ? '' : 'none';
                    }
                });
                toggleMeta();
            });
        </script>

        <hr class="my-4">
        <div class="d-flex align-items-center justify-content-between">
            <h6 class="mb-0">Kontakt osobe</h6>
            <button type="button"
                    class="btn btn-sm btn-outline-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#kontaktEditModal"
                    data-mode="create">
                + Dodaj kontakt osobu
            </button>
        </div>

        <div class="table-responsive mt-2">
            <table class="table table-sm table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Ime i prezime</th>
                        <th>Email</th>
                        <th>Telefon</th>
                        <th>Pozicija</th>
                        <th style="width:120px;">Akcije</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($partner->kontakti as $k)
                        <tr>
                            <td>
                                {{ $k->punoIme() }}
                                @if(!empty($k->inactive))
                                    <span class="badge text-bg-secondary ms-1">nije aktivan</span>
                                @endif
                            </td>
                            <td>{{ $k->email }}</td>
                            <td>{{ $k->telefon }}</td>
                            <td>{{ $k->pozicija }}</td>
                            <td>
                                <button type="button"
                                        class="btn btn-sm btn-warning js-edit-kontakt"
                                        data-bs-toggle="modal"
                                        data-bs-target="#kontaktEditModal"
                                        data-id="{{ $k->id }}"
                                        data-ime="{{ $k->punoIme() }}"
                                        data-email="{{ $k->email }}"
                                        data-telefon="{{ $k->telefon }}"
                                        data-pozicija="{{ $k->pozicija }}"
                                        data-inactive="{{ (int)($k->inactive ?? 0) }}">
                                    Izmeni
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted">Nema dodatih kontakata.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <hr class="my-4">
        <h6>Kategorije radova</h6>
        <div id="kategorije-container">
            @foreach($partner->kategorijeRadova as $index => $kategorija)
            <div class="kategorija-row mb-3 p-3 border rounded">
                <div class="row">
                    <div class="col-md-3">
                        <label>Grupa radova</label>
                        <select class="form-control grupa-select" name="kategorije_radova[{{ $index }}][grupa_id]">
                            <option value="">Izaberi grupu</option>
                            @foreach($grupe as $grupa)
                                <option value="{{ $grupa->id }}" {{ $kategorija->grupa_id == $grupa->id ? 'selected' : '' }}>{{ $grupa->sifra }} - {{ $grupa->naziv }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label>Vrsta radova</label>
                        <select class="form-control vrsta-select" name="kategorije_radova[{{ $index }}][vrsta_id]">
                            <option value="">Izaberi vrstu</option>
                            @foreach($vrste->where('grupa_id', $kategorija->grupa_id) as $vrsta)
                                <option value="{{ $vrsta->id }}" {{ $kategorija->vrsta_id == $vrsta->id ? 'selected' : '' }}>{{ $vrsta->naziv }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label>Pozicija radova</label>
                        <select class="form-control pozicija-select" name="kategorije_radova[{{ $index }}][pozicija_id]">
                            <option value="">Izaberi poziciju</option>
                            @foreach($pozicije->where('vrsta_id', $kategorija->vrsta_id) as $pozicija)
                                <option value="{{ $pozicija->id }}" {{ $kategorija->pozicija_id == $pozicija->id ? 'selected' : '' }}>{{ $pozicija->naziv }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label>Podpozicija radova</label>
                        <select class="form-control podpozicija-select" name="kategorije_radova[{{ $index }}][podpozicija_id]">
                            <option value="">Izaberi podpoziciju</option>
                            @foreach($podpozicije->where('pozicija_id', $kategorija->pozicija_id) as $podpozicija)
                                <option value="{{ $podpozicija->id }}" {{ $kategorija->podpozicija_id == $podpozicija->id ? 'selected' : '' }}>{{ $podpozicija->naziv }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <button type="button" class="btn btn-sm btn-danger mt-2 remove-kategorija">Ukloni</button>
            </div>
            @endforeach
        </div>
        <button type="button" class="btn btn-sm btn-secondary mb-3" id="add-kategorija">+ Dodaj još kategorija</button>

        <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
        <script>
        let kategorijaIndex = {{ $partner->kategorijeRadova->count() }};

        $('#add-kategorija').click(function() {
            const newRow = `
                <div class="kategorija-row mb-3 p-3 border rounded">
                    <div class="row">
                        <div class="col-md-3">
                            <label>Grupa radova</label>
                            <select class="form-control grupa-select" name="kategorije_radova[${kategorijaIndex}][grupa_id]">
                                <option value="">Izaberi grupu</option>
                                @foreach($grupe as $grupa)
                                    <option value="{{ $grupa->id }}">{{ $grupa->sifra }} - {{ $grupa->naziv }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label>Vrsta radova</label>
                            <select class="form-control vrsta-select" name="kategorije_radova[${kategorijaIndex}][vrsta_id]" disabled>
                                <option value="">Prvo izaberi grupu</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label>Pozicija radova</label>
                            <select class="form-control pozicija-select" name="kategorije_radova[${kategorijaIndex}][pozicija_id]" disabled>
                                <option value="">Prvo izaberi vrstu</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label>Podpozicija radova</label>
                            <select class="form-control podpozicija-select" name="kategorije_radova[${kategorijaIndex}][podpozicija_id]" disabled>
                                <option value="">Prvo izaberi poziciju</option>
                            </select>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-danger mt-2 remove-kategorija">Ukloni</button>
                </div>
            `;
            $('#kategorije-container').append(newRow);
            kategorijaIndex++;
        });

        $(document).on('click', '.remove-kategorija', function() {
            $(this).closest('.kategorija-row').remove();
        });

        // Cascading dropdowns
        $(document).on('change', '.grupa-select', function() {
            const grupaId = $(this).val();
            const row = $(this).closest('.kategorija-row');
            const vrstaSelect = row.find('.vrsta-select');
            
            vrstaSelect.prop('disabled', true).html('<option value="">Učitavanje...</option>');
            row.find('.pozicija-select').prop('disabled', true).html('<option value="">Prvo izaberi vrstu</option>');
            row.find('.podpozicija-select').prop('disabled', true).html('<option value="">Prvo izaberi poziciju</option>');

            if (grupaId) {
                $.get(`/ajax/vrste-radova/${grupaId}`, function(data) {
                    let options = '<option value="">Izaberi vrstu</option>';
                    data.forEach(function(vrsta) {
                        options += `<option value="${vrsta.id}">${vrsta.naziv}</option>`;
                    });
                    vrstaSelect.html(options).prop('disabled', false);
                }).fail(function() {
                    vrstaSelect.html('<option value="">Greška pri učitavanju</option>');
                });
            } else {
                vrstaSelect.html('<option value="">Prvo izaberi grupu</option>');
            }
        });

        $(document).on('change', '.vrsta-select', function() {
            const vrstaId = $(this).val();
            const row = $(this).closest('.kategorija-row');
            const pozicijaSelect = row.find('.pozicija-select');
            
            pozicijaSelect.prop('disabled', true).html('<option value="">Učitavanje...</option>');
            row.find('.podpozicija-select').prop('disabled', true).html('<option value="">Prvo izaberi poziciju</option>');

            if (vrstaId) {
                $.get(`/ajax/pozicije-radova/${vrstaId}`, function(data) {
                    let options = '<option value="">Izaberi poziciju</option>';
                    data.forEach(function(pozicija) {
                        options += `<option value="${pozicija.id}">${pozicija.naziv}</option>`;
                    });
                    pozicijaSelect.html(options).prop('disabled', false);
                }).fail(function() {
                    pozicijaSelect.html('<option value="">Greška pri učitavanju</option>');
                });
            } else {
                pozicijaSelect.html('<option value="">Prvo izaberi vrstu</option>');
            }
        });

        $(document).on('change', '.pozicija-select', function() {
            const pozicijaId = $(this).val();
            const row = $(this).closest('.kategorija-row');
            const podpozicijaSelect = row.find('.podpozicija-select');
            
            podpozicijaSelect.prop('disabled', true).html('<option value="">Učitavanje...</option>');

            if (pozicijaId) {
                $.get(`/ajax/podpozicije-radova/${pozicijaId}`, function(data) {
                    let options = '<option value="">Izaberi podpoziciju</option>';
                    data.forEach(function(podpozicija) {
                        options += `<option value="${podpozicija.id}">${podpozicija.naziv}</option>`;
                    });
                    podpozicijaSelect.html(options).prop('disabled', false);
                }).fail(function() {
                    podpozicijaSelect.html('<option value="">Greška pri učitavanju</option>');
                });
            } else {
                podpozicijaSelect.html('<option value="">Prvo izaberi poziciju</option>');
            }
        });
        </script>

        <button type="submit" class="btn btn-primary">Ažuriraj</button>
    </form>
</div>
@endsection

<!-- Modal: Add/Edit kontakt osoba -->
<div class="modal fade" id="kontaktEditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" id="kontaktEditForm" action="{{ route('partner.kontakt.store', $partner->id) }}">
                @csrf
                <input type="hidden" name="_method" id="kontaktMethod" value="POST">

                <div class="modal-header">
                    <h5 class="modal-title" id="kontaktEditTitle">Dodaj kontakt osobu</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label">Ime i prezime</label>
                        <input type="text" name="ime" id="kontaktIme" class="form-control" required placeholder="npr. Petar Petrović">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" id="kontaktEmail" class="form-control">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Telefon</label>
                        <input type="text" name="telefon" id="kontaktTelefon" class="form-control">
                    </div>
                    <div class="mb-2">
                        <label class="form-label">Pozicija</label>
                        <input type="text" name="pozicija" id="kontaktPozicija" class="form-control">
                    </div>
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" value="1" id="kontaktInactive" name="inactive">
                        <label class="form-check-label" for="kontaktInactive">Nije aktivan</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary btn-sm">Sačuvaj</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('kontaktEditModal');
    const form = document.getElementById('kontaktEditForm');
    const methodEl = document.getElementById('kontaktMethod');
    const titleEl = document.getElementById('kontaktEditTitle');
    const imeEl = document.getElementById('kontaktIme');
    const emailEl = document.getElementById('kontaktEmail');
    const telEl = document.getElementById('kontaktTelefon');
    const pozEl = document.getElementById('kontaktPozicija');
    const inactiveEl = document.getElementById('kontaktInactive');

    const storeUrl = @json(route('partner.kontakt.store', $partner->id));
    const updateUrlTpl = @json(url('partner/' . $partner->id . '/kontakt/__ID__'));

    modalEl?.addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        const isEdit = btn && btn.classList.contains('js-edit-kontakt');

        if (!btn || !form) return;

        if (!isEdit) {
            titleEl.textContent = 'Dodaj kontakt osobu';
            form.action = storeUrl;
            methodEl.value = 'POST';
            imeEl.value = '';
            emailEl.value = '';
            telEl.value = '';
            pozEl.value = '';
            if (inactiveEl) inactiveEl.checked = false;
            return;
        }

        const id = btn.getAttribute('data-id') || '';
        titleEl.textContent = 'Izmeni kontakt osobu';
        form.action = updateUrlTpl.replace('__ID__', id);
        methodEl.value = 'PUT';

        imeEl.value = btn.getAttribute('data-ime') || '';
        emailEl.value = btn.getAttribute('data-email') || '';
        telEl.value = btn.getAttribute('data-telefon') || '';
        pozEl.value = btn.getAttribute('data-pozicija') || '';
        if (inactiveEl) inactiveEl.checked = (btn.getAttribute('data-inactive') || '0') === '1';
    });
});
</script>
@endpush