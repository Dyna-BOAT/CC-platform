@php
    $partner = $partner ?? null;
    $val = fn (string $field, $default = '') => old($field, $partner?->$field ?? $default);
    $selectedTip = old('tip', $partner?->tip ?? '');
    $selectedTipPartnera = old('tip_partnera', $partner?->tip_partnera ?? '');
    $selectedDelatnost = old('delatnost', $partner?->delatnost ?? '');
    $tipPartneraOptions = \App\Support\PoslovniPartnerTaxonomy::tipPartneraOptions();
    $delatnostOptions = \App\Support\PoslovniPartnerTaxonomy::delatnostOptions();
    $delatnostTipMap = collect(config('poslovni-partner-taxonomy.delatnosti', []))
        ->mapWithKeys(fn ($item, $key) => [$key => $item['tip_partnera'] ?? null])
        ->all();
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
    <select class="form-control" id="tip_partnera" name="tip_partnera">
        <option value="">Izaberite tip partnera</option>
        @foreach($tipPartneraOptions as $value => $label)
            <option value="{{ $value }}" @selected($selectedTipPartnera === $value)>{{ $label }}</option>
        @endforeach
    </select>
</div>
<div class="form-group">
    <label for="delatnost">Delatnost</label>
    <select class="form-control" id="delatnost" name="delatnost">
        <option value="">Izaberite delatnost</option>
        @foreach($delatnostOptions as $value => $label)
            <option value="{{ $value }}"
                    data-tip-partnera="{{ $delatnostTipMap[$value] ?? '' }}"
                    @selected($selectedDelatnost === $value)>{{ $label }}</option>
        @endforeach
    </select>
    <small class="text-muted d-block mt-1">Izbor delatnosti može automatski predložiti tip partnera; oba polja se mogu birati nezavisno.</small>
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
<div id="podizvodjac-meta" style="display:none;">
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
    const tipEl = document.getElementById('tip');
    const metaEl = document.getElementById('podizvodjac-meta');
    const tipPartneraEl = document.getElementById('tip_partnera');
    const delatnostEl = document.getElementById('delatnost');
    if (!tipEl || !metaEl) return;

    function toggleMeta() {
        if (tipEl.value === 'podizvodjac') {
            metaEl.style.display = '';
        } else {
            metaEl.style.display = 'none';
            ['kadrovski_potencijal', 'inostranstvo', 'fleksibilnost_placanja'].forEach(function (id) {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
        }
    }

    function filterDelatnostiByTip() {
        if (!delatnostEl || !tipPartneraEl) return;
        const selectedTipPartnera = tipPartneraEl.value;
        const currentDelatnost = delatnostEl.value;

        Array.from(delatnostEl.options).forEach(function (opt, idx) {
            if (idx === 0) {
                opt.hidden = false;
                return;
            }
            const mappedTip = opt.getAttribute('data-tip-partnera') || '';
            opt.hidden = selectedTipPartnera !== '' && mappedTip !== selectedTipPartnera;
        });

        if (currentDelatnost) {
            const currentOpt = delatnostEl.querySelector('option[value="' + CSS.escape(currentDelatnost) + '"]');
            if (currentOpt && currentOpt.hidden) {
                delatnostEl.value = '';
            }
        }
    }

    tipEl.addEventListener('change', function () {
        toggleMeta();
        const hint = document.getElementById('tip-ostalo-hint');
        if (hint) {
            hint.style.display = tipEl.value === 'ostalo' ? '' : 'none';
        }
    });

    tipPartneraEl?.addEventListener('change', filterDelatnostiByTip);

    delatnostEl?.addEventListener('change', function () {
        const opt = delatnostEl.options[delatnostEl.selectedIndex];
        const suggestedTip = opt?.getAttribute('data-tip-partnera') || '';
        if (suggestedTip && tipPartneraEl && !tipPartneraEl.value) {
            tipPartneraEl.value = suggestedTip;
            filterDelatnostiByTip();
        }
    });

    toggleMeta();
    filterDelatnostiByTip();
});
</script>
@endpush
@endonce
