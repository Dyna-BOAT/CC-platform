@php
    $partner = $partner ?? null;
    $val = fn (string $field, $default = '') => old($field, $partner?->$field ?? $default);
    $selectedTip = old('tip', $partner?->tip ?? '');
    $selectedTipPartnera = \App\Support\PoslovniPartnerTaxonomy::normalizeList(
        old('tip_partnera', $partner?->tip_partnera ?? [])
    );
    $selectedDelatnost = \App\Support\PoslovniPartnerTaxonomy::normalizeList(
        old('delatnost', $partner?->delatnost ?? [])
    );
    $tipPartneraOptions = \App\Support\PoslovniPartnerTaxonomy::tipPartneraOptions();
    $delatnostOptions = \App\Support\PoslovniPartnerTaxonomy::delatnostOptions();
    $delatnostTipMap = collect(config('poslovni-partner-taxonomy.delatnosti', []))
        ->mapWithKeys(fn ($item, $key) => [$key => $item['tip_partnera'] ?? null])
        ->all();
    $canSeePartnerResearchFields = $canSeePartnerResearchFields ?? false;
@endphp

<div class="form-group">
    <label for="naziv">Naziv</label>
    <input type="text" class="form-control @error('naziv') is-invalid @enderror" id="naziv" name="naziv" value="{{ $val('naziv') }}" required>
    @error('naziv') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="form-group">
    <label for="email">Email</label>
    <input type="email" class="form-control @error('email') is-invalid @enderror" id="email" name="email" value="{{ $val('email') }}">
    @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="form-group">
    <label for="website">Website</label>
    <input type="text" class="form-control @error('website') is-invalid @enderror" id="website" name="website" value="{{ $val('website') }}" placeholder="npr. example.com">
    @error('website') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="form-group">
    <label for="pib">PIB</label>
    <input type="text" class="form-control @error('pib') is-invalid @enderror" id="pib" name="pib" value="{{ $val('pib') }}" required>
    @error('pib') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="form-group">
    <label for="identifikacioni_broj">Identifikacioni broj</label>
    <input type="text" class="form-control" id="identifikacioni_broj" name="identifikacioni_broj" value="{{ $val('identifikacioni_broj') }}">
</div>
<div class="form-group">
    <label for="mesto">Mesto</label>
    <input type="text" class="form-control" id="mesto" name="mesto" value="{{ $val('mesto') }}">
</div>
<div class="form-group">
    <label for="drzava">Država</label>
    <input type="text" class="form-control" id="drzava" name="drzava" value="{{ $val('drzava') }}">
</div>
<div class="form-group">
    <label for="broj_dana_placanja">Broj dana plaćanja</label>
    <input type="number" class="form-control" id="broj_dana_placanja" name="broj_dana_placanja" min="0" max="365" value="{{ $val('broj_dana_placanja') }}">
</div>
<div class="form-group">
    <label for="datum_placanja">Datum plaćanja</label>
    <input type="date" class="form-control" id="datum_placanja" name="datum_placanja" value="{{ $val('datum_placanja') }}">
</div>
<div class="form-group">
    <label for="tip">Uloga partnera</label>
    <select class="form-control" id="tip" name="tip" required>
        <option value="">Izaberite ulogu</option>
        @foreach(\App\Models\PoslovniPartner::tipOptions() as $value => $label)
            <option value="{{ $value }}" @selected($selectedTip === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <small id="tip-ostalo-hint" class="text-muted d-block mt-1" @if($selectedTip !== \App\Models\PoslovniPartner::TIP_OSTALO) style="display:none;" @endif>
        Partneri uloge „Ostalo“ ne pojavljuju se u listama i autocomplete pretragama po nazivu — mogu se naći samo pretragom po PIB-u.
    </small>
</div>
<div class="form-group">
    <label for="tip_partnera">Tip partnera</label>
    <select class="form-control js-partner-tip-partnera" id="tip_partnera" name="tip_partnera[]" multiple>
        @foreach($tipPartneraOptions as $value => $label)
            <option value="{{ $value }}" @selected(in_array($value, $selectedTipPartnera, true))>{{ $label }}</option>
        @endforeach
    </select>
    <small class="text-muted d-block mt-1">Možete izabrati više tipova partnera.</small>
    @error('tip_partnera') <div class="text-danger small">{{ $message }}</div> @enderror
    @error('tip_partnera.*') <div class="text-danger small">{{ $message }}</div> @enderror
</div>
<div class="form-group">
    <label for="delatnost">Delatnost</label>
    <select class="form-control js-partner-delatnost" id="delatnost" name="delatnost[]" multiple>
        @foreach($delatnostOptions as $value => $label)
            <option value="{{ $value }}"
                    data-tip-partnera="{{ $delatnostTipMap[$value] ?? '' }}"
                    @selected(in_array($value, $selectedDelatnost, true))>{{ $label }}</option>
        @endforeach
    </select>
    <small class="text-muted d-block mt-1">Možete izabrati više delatnosti. Unosom teksta filtrirajte listu. Izbor delatnosti može predložiti tip partnera.</small>
    @error('delatnost') <div class="text-danger small">{{ $message }}</div> @enderror
    @error('delatnost.*') <div class="text-danger small">{{ $message }}</div> @enderror
</div>
<div class="form-group">
    <label for="subcategory_id">Potkategorija</label>
    <select class="form-control" id="subcategory_id" name="subcategory_id">
        <option value="">Izaberi potkategoriju</option>
        @foreach($subcategories as $sub)
            <option value="{{ $sub->id }}" @selected((string) old('subcategory_id', (string) ($partner?->subcategory_id ?? '')) === (string) $sub->id)>{{ $sub->naziv }}</option>
        @endforeach
    </select>
</div>
<div class="form-group">
    <label for="primarna_delatnost">Primarna delatnost (slobodan opis)</label>
    <textarea class="form-control" id="primarna_delatnost" name="primarna_delatnost" rows="3" placeholder="Dodatni opis čime se bavi firma...">{{ old('primarna_delatnost', $partner?->primarna_delatnost ?? '') }}</textarea>
</div>
<div class="form-group">
    <label for="partner_status">Status</label>
    <select class="form-control" id="partner_status" name="partner_status">
        @php $st = old('partner_status', $partner?->partner_status ?? ''); @endphp
        <option value="">—</option>
        <option value="proveriti_bilanse" @selected($st === 'proveriti_bilanse')>Proveriti bilanse</option>
        <option value="aktivan" @selected($st === 'aktivan')>Aktivan</option>
        <option value="potencijalni_partner" @selected($st === 'potencijalni_partner')>Potencijalni partner</option>
        <option value="nije_za_saradnju" @selected($st === 'nije_za_saradnju')>Nije za saradnju</option>
    </select>
</div>
<div class="form-group">
    <label for="partner_status_komentar">Komentar (status)</label>
    <textarea class="form-control" id="partner_status_komentar" name="partner_status_komentar" rows="2">{{ old('partner_status_komentar', $partner?->partner_status_komentar ?? '') }}</textarea>
</div>
@if($canSeePartnerResearchFields)
<div class="form-group">
    <label for="prihod_2025">Prihod (2025)</label>
    <input type="number"
           step="0.01"
           min="0"
           class="form-control @error('prihod_2025') is-invalid @enderror"
           id="prihod_2025"
           name="prihod_2025"
           value="{{ $val('prihod_2025') }}"
           placeholder="npr. 1250000.00">
    @error('prihod_2025') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
<div class="form-group">
    <label for="broj_zaposlenih">Broj zaposlenih</label>
    <input type="number"
           min="0"
           step="1"
           class="form-control @error('broj_zaposlenih') is-invalid @enderror"
           id="broj_zaposlenih"
           name="broj_zaposlenih"
           value="{{ $val('broj_zaposlenih') }}"
           placeholder="npr. 45">
    @error('broj_zaposlenih') <div class="invalid-feedback">{{ $message }}</div> @enderror
</div>
@endif
<div id="podizvodjac-meta">
    <div class="form-group">
        <label for="kadrovski_potencijal">Kadrovski potencijal</label>
        <select class="form-control" id="kadrovski_potencijal" name="kadrovski_potencijal">
            <option value="">Izaberi opciju</option>
            @foreach(['Visok', 'Srednji', 'Nizak'] as $opt)
                <option value="{{ $opt }}" @selected($val('kadrovski_potencijal') === $opt)>{{ $opt }}</option>
            @endforeach
        </select>
    </div>
    <div class="form-group">
        <label for="inostranstvo">Inostranstvo</label>
        <select class="form-control" id="inostranstvo" name="inostranstvo">
            <option value="">Izaberi opciju</option>
            @foreach(['Da', 'Ne'] as $opt)
                <option value="{{ $opt }}" @selected($val('inostranstvo') === $opt)>{{ $opt }}</option>
            @endforeach
        </select>
    </div>
    <div class="form-group">
        <label for="fleksibilnost_placanja">Fleksibilnost u plaćanju</label>
        <select class="form-control" id="fleksibilnost_placanja" name="fleksibilnost_placanja">
            <option value="">Izaberi opciju</option>
            @foreach(['Visoka', 'Srednja', 'Niska'] as $opt)
                <option value="{{ $opt }}" @selected($val('fleksibilnost_placanja') === $opt)>{{ $opt }}</option>
            @endforeach
        </select>
    </div>
</div>

@once
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const tipSelect = document.getElementById('tip');
    const tipHint = document.getElementById('tip-ostalo-hint');
    if (tipSelect && tipHint) {
        const syncTipHint = function () {
            tipHint.style.display = tipSelect.value === 'ostalo' ? 'block' : 'none';
        };
        tipSelect.addEventListener('change', syncTipHint);
        syncTipHint();
    }

    if (!window.jQuery || !jQuery.fn.select2) {
        return;
    }

    const $ = jQuery;
    const $tipPartnera = $('#tip_partnera');
    const $delatnost = $('#delatnost');

    $tipPartnera.select2({
        width: '100%',
        placeholder: 'Izaberite tip(ove) partnera',
        allowClear: true,
        closeOnSelect: false
    });

    $delatnost.select2({
        width: '100%',
        placeholder: 'Pretražite i izaberite delatnost(i)',
        allowClear: true,
        closeOnSelect: false
    });

    $delatnost.on('select2:select', function (e) {
        const tipKey = e.params?.data?.element?.getAttribute('data-tip-partnera') || '';
        if (!tipKey || !$tipPartnera.length) {
            return;
        }
        const current = $tipPartnera.val() || [];
        if (!current.includes(tipKey)) {
            $tipPartnera.val(current.concat([tipKey])).trigger('change');
        }
    });
});
</script>
@endpush
@endonce
