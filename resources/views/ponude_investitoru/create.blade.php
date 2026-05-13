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

    <form action="{{ route('ponude-investitoru.store', $project->id) }}" method="POST" enctype="multipart/form-data" class="card shadow-sm">
        @csrf
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Investitor (poslovni partner)</label>
                    <select name="investitor_partner_id" id="investitor_partner_id" class="form-select select2-partner">
                        <option value="">— Bez veze sa partnerom —</option>
                        @php $defaultInvestitorId = $defaultInvestitor ? (int) $defaultInvestitor->id : null; @endphp
                        @foreach($investitori as $p)
                            @php
                                $isSelected = ($defaultInvestitorId !== null && (int) $p->id === $defaultInvestitorId);
                                $pibPart = $p->pib ? ' (PIB ' . $p->pib . ')' : '';
                                $tipPart = $p->tip ? ' · ' . ucfirst($p->tip) : '';
                            @endphp
                            <option value="{{ $p->id }}"
                                    data-email="{{ $p->email }}"
                                    data-naziv="{{ $p->naziv }}"
                                    {{ $isSelected ? 'selected' : '' }}>
                                {{ $p->naziv }}{{ $pibPart }}{{ $tipPart }}
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text">Default: investitor sa ugovora projekta (ako postoji).</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Grupa radova</label>
                    <select name="grupa_radova_id" class="form-select">
                        <option value="">— Nije izabrano —</option>
                        @foreach($grupeRadova as $g)
                            <option value="{{ $g->id }}">{{ trim(($g->sifra ?? '') . ' ' . ($g->naziv ?? '')) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-8">
                    <label class="form-label">Naslov ponude <span class="text-danger">*</span></label>
                    <input type="text" name="naslov" value="{{ old('naslov') }}" class="form-control" placeholder="npr. Ponuda za dopunske radove – elektroinstalacije" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Rok važenja</label>
                    <input type="date" name="rok_vazenja" value="{{ old('rok_vazenja') }}" class="form-control">
                </div>

                <div class="col-12">
                    <label class="form-label">Predmet / opis dopunskih radova</label>
                    <textarea name="predmet" rows="3" class="form-control" placeholder="Kratak opis obuhvata dopunskih radova...">{{ old('predmet') }}</textarea>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Vrednost</label>
                    <input type="text" name="vrednost" value="{{ old('vrednost') }}" class="form-control text-end" placeholder="npr. 1.234,56" inputmode="decimal">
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
                <div class="col-md-6">
                    <label class="form-label">Napomene (interno)</label>
                    <input type="text" name="napomene" value="{{ old('napomene') }}" class="form-control" placeholder="Interne napomene (ne idu u email)">
                </div>
            </div>

            <hr class="my-4">
            <h6 class="text-uppercase text-muted mb-3">📨 Slanje emaila</h6>

            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label">Primalac (email) <span class="text-danger">*</span></label>
                    <input type="email" name="email_to" id="email_to" value="{{ old('email_to', $defaultInvestitor->email ?? '') }}" class="form-control" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label">CC (više email-ova razdvoji zarezom)</label>
                    <input type="text" name="email_cc" value="{{ old('email_cc') }}" class="form-control" placeholder="copija@example.com, druga@example.com">
                </div>

                <div class="col-12">
                    <label class="form-label">Naslov emaila <span class="text-danger">*</span></label>
                    <input type="text" name="email_subject" value="{{ old('email_subject', 'Ponuda za dopunske radove – ' . $project->name) }}" class="form-control" required>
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
    // Auto-popuni email kada se promeni partner
    const partnerSelect = document.getElementById('investitor_partner_id');
    const emailInput = document.getElementById('email_to');
    if (partnerSelect && emailInput) {
        partnerSelect.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            const email = opt ? opt.getAttribute('data-email') : '';
            if (email && !emailInput.value) {
                emailInput.value = email;
            }
        });
    }

    if (window.jQuery && typeof jQuery().select2 === 'function') {
        jQuery('.select2-partner').select2({
            width: '100%',
            placeholder: '— Izaberi —',
            allowClear: true,
            theme: 'bootstrap-5'
        });
    }
});
</script>
@endpush
@endsection
