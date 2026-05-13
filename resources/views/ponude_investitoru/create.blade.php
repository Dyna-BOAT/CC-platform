@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="mb-1">📤 Nova ponuda za dopunske radove</h4>
            <div class="text-muted small">Projekat: <strong>{{ $project->name }}</strong></div>
        </div>
        <a href="{{ route('ponude-investitoru.index', $project->id) }}" class="btn btn-sm btn-secondary">Nazad na listu</a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(!empty($dinamika))
        <div class="alert alert-info">
            <strong>Iz Dinamike izvođenja:</strong>
            stavka #{{ $dinamika->id }} (verzija {{ $dinamika->verzija_br }})
            @if($dinamika->opis_radova) · {{ \Illuminate\Support\Str::limit($dinamika->opis_radova, 180) }} @endif
            <div class="small text-muted mt-1">
                Polja su pripremljena automatski. Polje „Dopunska ponuda" je već čekirano — proveri, dopuni i pošalji.
            </div>
        </div>
    @endif

    <form action="{{ route('ponude-investitoru.store', $project->id) }}" method="POST" enctype="multipart/form-data" class="card shadow-sm">
        @csrf
        <input type="hidden" name="dinamika_izvodjenja_id" value="{{ old('dinamika_izvodjenja_id', $prefill['dinamika_izvodjenja_id'] ?? '') }}">
        <input type="hidden" name="dopunska_ponuda" value="0">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Investitor</label>
                    <input type="hidden" name="investitor_partner_id" value="{{ $defaultInvestitor->id ?? '' }}">
                    <div class="border rounded bg-light p-2">
                        @if($defaultInvestitor)
                            <div class="fw-semibold">{{ $defaultInvestitor->naziv }}</div>
                            <div class="text-muted small">
                                @if($defaultInvestitor->pib) PIB {{ $defaultInvestitor->pib }} @endif
                                @if($defaultInvestitor->email) · {{ $defaultInvestitor->email }} @endif
                            </div>
                        @else
                            <span class="text-muted">Investitor nije vezan kroz ugovor investitora za ovaj projekat.</span>
                        @endif
                    </div>
                    <div class="form-text">Investitor se ovde ne menja; kontakt za slanje bira se iz matrice komunikacije.</div>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Grupa radova</label>
                    @php($prefillGrupaId = (int) old('grupa_radova_id', $prefill['grupa_radova_id'] ?? 0))
                    <select name="grupa_radova_id" id="grupa_radova_id" class="form-select">
                        <option value="">— Nije izabrano —</option>
                        @foreach($grupeRadova as $g)
                            <option value="{{ $g->id }}" {{ $prefillGrupaId === (int) $g->id ? 'selected' : '' }}>
                                {{ trim(($g->sifra ?? '') . ' ' . ($g->naziv ?? '')) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Vrsta radova</label>
                    <select name="vrsta_radova_id" id="vrsta_radova_id" class="form-select" disabled>
                        <option value="">— Prvo izaberi grupu radova —</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Pozicija radova</label>
                    <select name="pozicija_radova_id" id="pozicija_radova_id" class="form-select" disabled>
                        <option value="">— Prvo izaberi vrstu radova —</option>
                    </select>
                </div>

                <div class="col-md-8">
                    <label class="form-label">Naslov ponude <span class="text-danger">*</span></label>
                    <input type="text" name="naslov" value="{{ old('naslov', $prefill['naslov'] ?? '') }}" class="form-control" placeholder="npr. Ponuda za dopunske radove – elektroinstalacije" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Rok važenja</label>
                    <input type="date" name="rok_vazenja" value="{{ old('rok_vazenja') }}" class="form-control">
                </div>

                <div class="col-12">
                    <label class="form-label">Predmet / opis dopunskih radova</label>
                    <textarea name="predmet" rows="3" class="form-control" placeholder="Kratak opis obuhvata dopunskih radova...">{{ old('predmet', $prefill['predmet'] ?? '') }}</textarea>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Vrednost</label>
                    @php($prefillVrednost = old('vrednost', isset($prefill['vrednost']) && $prefill['vrednost'] !== null ? number_format((float) $prefill['vrednost'], 2, ',', '.') : ''))
                    <input type="text" name="vrednost" value="{{ $prefillVrednost }}" class="form-control text-end" placeholder="npr. 1.234,56" inputmode="decimal">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Valuta</label>
                    <select name="valuta" class="form-select">
                        <option value="">—</option>
                        <option value="EUR" {{ old('valuta') === 'EUR' ? 'selected' : '' }}>EUR</option>
                        <option value="RSD" {{ old('valuta') === 'RSD' ? 'selected' : '' }}>RSD</option>
                        <option value="USD" {{ old('valuta') === 'USD' ? 'selected' : '' }}>USD</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Napomene (interno)</label>
                    <input type="text" name="napomene" value="{{ old('napomene') }}" class="form-control" placeholder="Interne napomene (ne idu u email)">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    @php($prefillDopunska = (bool) old('dopunska_ponuda', $prefill['dopunska_ponuda'] ?? false))
                    <div class="form-check border rounded p-2 w-100" style="background:#fff8e1;">
                        <input class="form-check-input" type="checkbox" name="dopunska_ponuda" value="1" id="dopunska_ponuda" {{ $prefillDopunska ? 'checked' : '' }}>
                        <label class="form-check-label fw-semibold" for="dopunska_ponuda">
                            Dopunska ponuda
                        </label>
                        <div class="form-text small">Označi ako se radi o dopunskim (dodatnim) radovima sa dinamike izvođenja.</div>
                    </div>
                </div>
            </div>

            <hr class="my-4">
            <h6 class="text-uppercase text-muted mb-3">📨 Slanje emaila</h6>

            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Filter po ulozi iz matrice</label>
                    <select id="roleFilter" class="form-select">
                        <option value="">Sve uloge</option>
                        @foreach($uloge as $uloga)
                            <option value="{{ $uloga }}">{{ $uloga }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Filtrira To i CC liste po ulozi iz matrice komunikacije.</div>
                </div>
                <div class="col-md-8">
                    <label class="form-label">Primalac - To <span class="text-danger">*</span></label>
                    <select name="email_to" id="email_to" class="form-select contact-email-select" required>
                        <option value="">— Izaberite kontakt iz matrice komunikacije —</option>
                        @foreach($kontakti as $k)
                            <option value="{{ $k->email }}"
                                    data-role="{{ $k->contributor_role }}"
                                    data-name="{{ $k->name }}"
                                    data-position="{{ $k->position }}"
                                    data-company="{{ $k->company_name }}">
                                {{ $k->email }} — {{ $k->name ?: 'bez imena' }} @if($k->contributor_role) · {{ $k->contributor_role }} @endif
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">CC iz matrice komunikacije</label>
                    <select name="email_cc[]" id="email_cc" class="form-select contact-email-select" multiple>
                        @foreach($kontakti as $k)
                            <option value="{{ $k->email }}"
                                    data-role="{{ $k->contributor_role }}"
                                    data-name="{{ $k->name }}"
                                    data-position="{{ $k->position }}"
                                    data-company="{{ $k->company_name }}">
                                {{ $k->email }} — {{ $k->name ?: 'bez imena' }} @if($k->contributor_role) · {{ $k->contributor_role }} @endif
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">Možeš izabrati više CC kontakata.</div>
                </div>

                <div class="col-12">
                    <label class="form-label">Naslov emaila <span class="text-danger">*</span></label>
                    <input type="text" name="email_subject" value="{{ old('email_subject', $prefill['email_subject'] ?? ('Ponuda za dopunske radove – ' . $project->name)) }}" class="form-control" required>
                </div>

                <div class="col-12">
                    <label class="form-label">Tekst poruke <span class="text-danger">*</span></label>
                    <textarea name="email_body" rows="6" class="form-control" required>{{ old('email_body', "Poštovani,\n\nu prilogu Vam šaljemo ponudu za dopunske radove na projektu „" . $project->name . "”.\n\nMolimo Vas za saglasnost / povratnu informaciju u najkraćem mogućem roku.\n\nSrdačno,") }}</textarea>
                    <div class="form-text">Pozdrav, lični potpis i firmin „company footer" se dodaju automatski pri slanju.</div>
                </div>

                <div class="col-md-6">
                    <label class="form-label">Prilog (PDF, DOC, XLSX…)</label>
                    <input type="file" name="file" class="form-control" accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Link na Google Drive (alternativno)</label>
                    <input type="url" name="google_drive_link" class="form-control" placeholder="https://drive.google.com/file/d/...">
                    <div class="form-text">Ako navedeš link, on će biti dodat u email kao klikabilni link.</div>
                </div>

                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="send_email" value="1" id="send_email" checked>
                        <label class="form-check-label" for="send_email">
                            Pošalji email odmah (preko Gmail-a povezanog korisnika)
                        </label>
                    </div>
                </div>
            </div>
        </div>
        <div class="card-footer d-flex justify-content-end gap-2">
            <a href="{{ route('ponude-investitoru.index', $project->id) }}" class="btn btn-outline-secondary">Otkaži</a>
            <button type="submit" class="btn btn-warning btn-outline-dark">
                <i class="bi bi-send"></i> Sačuvaj i pošalji
            </button>
        </div>
    </form>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.jQuery && typeof jQuery().select2 === 'function') {
        function contactTemplate(option) {
            if (!option || !option.id) return option.text || '';
            const el = option.element;
            const email = option.id || '';
            const role = el ? (el.getAttribute('data-role') || '') : '';
            const name = el ? (el.getAttribute('data-name') || '') : '';
            const position = el ? (el.getAttribute('data-position') || '') : '';
            const company = el ? (el.getAttribute('data-company') || '') : '';

            const safe = (s) => String(s || '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');

            return jQuery(
                '<div class="contact-option">' +
                    '<div><strong>' + safe(email) + '</strong></div>' +
                    '<div class="small text-muted">' +
                        [name, position, role, company].filter(Boolean).map(safe).join(' · ') +
                    '</div>' +
                '</div>'
            );
        }

        jQuery('.contact-email-select').select2({
            width: '100%',
            placeholder: '— Izaberite iz matrice komunikacije —',
            allowClear: true,
            theme: 'bootstrap-5',
            templateResult: contactTemplate,
            templateSelection: function (option) {
                if (!option || !option.id) return option.text || '';
                const role = option.element ? (option.element.getAttribute('data-role') || '') : '';
                return option.id + (role ? ' · ' + role : '');
            }
        });
    }

    // Kaskadno punjenje: Grupa → Vrsta → Pozicija
    const grupaSelect = document.getElementById('grupa_radova_id');
    const vrstaSelect = document.getElementById('vrsta_radova_id');
    const pozicijaSelect = document.getElementById('pozicija_radova_id');
    const oldVrstaId = @json((string) old('vrsta_radova_id', (string) ($prefill['vrsta_radova_id'] ?? '')));
    const oldPozicijaId = @json((string) old('pozicija_radova_id', (string) ($prefill['pozicija_radova_id'] ?? '')));

    function resetPozicija() {
        if (!pozicijaSelect) return;
        pozicijaSelect.innerHTML = '<option value="">— Prvo izaberi vrstu radova —</option>';
        pozicijaSelect.disabled = true;
    }

    function loadVrste(grupaId, preselectVrstaId, preselectPozicijaId) {
        if (!vrstaSelect) return;
        if (!grupaId) {
            vrstaSelect.innerHTML = '<option value="">— Prvo izaberi grupu radova —</option>';
            vrstaSelect.disabled = true;
            resetPozicija();
            return;
        }
        vrstaSelect.disabled = true;
        vrstaSelect.innerHTML = '<option value="">Učitavam...</option>';
        resetPozicija();

        fetch('/ajax/vrste-radova/' + encodeURIComponent(grupaId), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        })
        .then(r => r.ok ? r.json() : [])
        .then(items => {
            const opts = ['<option value="">— Izaberi vrstu radova —</option>'];
            (items || []).forEach(function (v) {
                const label = ((v.sifra || '') + ' ' + (v.naziv || '')).trim();
                const sel = (preselectVrstaId && String(v.id) === String(preselectVrstaId)) ? ' selected' : '';
                opts.push('<option value="' + v.id + '"' + sel + '>' + label + '</option>');
            });
            vrstaSelect.innerHTML = opts.join('');
            vrstaSelect.disabled = false;
            if (preselectVrstaId && vrstaSelect.value) {
                loadPozicije(vrstaSelect.value, preselectPozicijaId);
            }
        })
        .catch(function () {
            vrstaSelect.innerHTML = '<option value="">— Greška pri učitavanju —</option>';
            vrstaSelect.disabled = false;
        });
    }

    function loadPozicije(vrstaId, preselectId) {
        if (!pozicijaSelect) return;
        if (!vrstaId) {
            resetPozicija();
            return;
        }
        pozicijaSelect.disabled = true;
        pozicijaSelect.innerHTML = '<option value="">Učitavam...</option>';

        fetch('/ajax/pozicije-radova/' + encodeURIComponent(vrstaId), {
            headers: { 'Accept': 'application/json' },
            credentials: 'same-origin'
        })
        .then(r => r.ok ? r.json() : [])
        .then(items => {
            const opts = ['<option value="">— Izaberi poziciju radova —</option>'];
            (items || []).forEach(function (p) {
                const label = ((p.sifra || '') + ' ' + (p.naziv || '')).trim();
                const sel = (preselectId && String(p.id) === String(preselectId)) ? ' selected' : '';
                opts.push('<option value="' + p.id + '"' + sel + '>' + label + '</option>');
            });
            pozicijaSelect.innerHTML = opts.join('');
            pozicijaSelect.disabled = false;
        })
        .catch(function () {
            pozicijaSelect.innerHTML = '<option value="">— Greška pri učitavanju —</option>';
            pozicijaSelect.disabled = false;
        });
    }

    if (grupaSelect) {
        grupaSelect.addEventListener('change', function () {
            loadVrste(this.value, null, null);
        });
        if (grupaSelect.value) {
            loadVrste(grupaSelect.value, oldVrstaId, oldPozicijaId);
        }
    }

    if (vrstaSelect) {
        vrstaSelect.addEventListener('change', function () {
            loadPozicije(this.value, null);
        });
    }

    const roleFilter = document.getElementById('roleFilter');
    if (roleFilter && window.jQuery) {
        roleFilter.addEventListener('change', function () {
            const selectedRole = this.value || '';
            jQuery('.contact-email-select').each(function () {
                const $select = jQuery(this);
                $select.find('option').each(function () {
                    if (!this.value) return;
                    const role = this.getAttribute('data-role') || '';
                    const visible = !selectedRole || role === selectedRole;
                    this.disabled = !visible;
                    this.hidden = !visible;
                    if (!visible && this.selected) {
                        this.selected = false;
                    }
                });
                $select.trigger('change.select2');
            });
        });
    }
});
</script>
@endpush
@endsection
