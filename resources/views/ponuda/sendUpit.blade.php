@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $showUpitForm = empty($globalUpit) || !empty($project);
@endphp

<div class="p-5 container upit-mail-container" style="padding-top:5px !important;">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-2">
    <h3 @if(!empty($globalUpit)) id="globalUpitTitle" @endif>
        @if(!empty($resendLista))
            Ponovno slanje upita - tender: {{ $tender->name }}
        @elseif(!empty($globalUpit))
            Upit za ponudu
            @if(!empty($tender))
                — {{ $tender->name }}
            @elseif(!empty($project))
                — {{ $project->name }}
            @endif
        @else
            Upit za ponudu - tender: {{ $tender->name }}
        @endif
    </h3>
        <div class="d-flex gap-2">
            <a href="{{ route('uputstvo.pracenje-ponuda') }}" class="btn btn-sm btn-outline-info" target="_blank" rel="noopener">Uputstvo: praćenje ponuda</a>
            <a href="{{ route('uputstvo.slanje-upita-ponudu') }}" class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener">Uputstvo: slanje upita</a>
        </div>
    </div>

    @if(!empty($prefillDinamikaRadovi))
        <div class="alert alert-info">
            <div class="fw-semibold mb-1">Upit iz dinamike izvođenja</div>
            <div class="small mb-0">
                @if(!empty($prefillFromPreviousUpit))
                    Novi upit nosi iste stavke kao prethodni mail.
                @endif
                Izaberite partnera kome šaljete upit, pa kliknite Pošalji upite.
                Mail se ne šalje: upit se označi kao poslat i dobije fiktivan odgovor tog partnera.
                Radovi: {{ implode('; ', $prefillDinamikaRadovi) }}.
            </div>
        </div>
    @endif

    @if(!empty($prefillMaterijali) && empty($resendLista))
        <div class="alert alert-info">
            <div class="fw-semibold mb-1">Upit iz plana nabavke</div>
            <div class="small mb-0">
                Predpopunjeno {{ count($prefillMaterijali) }} materijal(a) sa veze na stavke plana.
                Izaberite partnere i pošaljite — status na planu će preći u <strong>U toku</strong>.
            </div>
        </div>
    @endif

    @if(!empty($resendLista))
        <div class="alert alert-warning">
            <div class="fw-semibold mb-1">Ponovno slanje (isti upis na listi #{{ $resendLista->id }})</div>
            <div class="small mb-2">
                <strong>Status:</strong> {{ $resendLista->emailStatusLabel() }}
                @if($resendLista->email_sent_at)
                    · <strong>Poslednji pokušaj:</strong> {{ $resendLista->email_sent_at->format('d.m.Y H:i') }}
                @endif
                @if((int) ($resendLista->emails_sent_count ?? 0) > 0)
                    · <strong>Poslato partnera:</strong> {{ (int) $resendLista->emails_sent_count }}
                @endif
            </div>
            @if($resendLista->displayEmailError())
                <div class="small mb-2"><strong>Prethodna greška:</strong> <span class="text-danger" style="white-space: pre-wrap;">{{ $resendLista->displayEmailError() }}</span></div>
            @endif
            @php $resendRecipients = $resendLista->emailDeliveryRecipients(); @endphp
            @if($resendRecipients !== [])
                <div class="small mb-2">
                    <strong>Primaoci (poslednji pokušaj):</strong>
                    <ul class="mb-0 mt-1">
                        @foreach($resendRecipients as $row)
                            <li>
                                {{ $row['partner_naziv'] }} — {{ $row['send_status_label'] }}
                                @if($row['actual_to'] ?? $row['planned_to'])
                                    · TO: {{ $row['actual_to'] ?? $row['planned_to'] }}
                                @endif
                                @if(filled($row['send_error']))
                                    · <span class="text-danger">{{ $row['send_error'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="small mb-0">
                Ispravite uzrok (npr. uklonite prevelik prilog, dodajte Drive link, proverite Gmail nalog / email adrese) pa kliknite <strong>Pošalji ponovo</strong>.
                Predmet i tekst maila su sačuvani i unapred popunjeni. Neće se kreirati novi red na listi — ažurira se postojeći status.
            </div>
        </div>
    @endif

    @auth
        @if(empty(auth()->user()->google_refresh_token))
            <div class="alert alert-danger">
                <strong>Gmail nije povezan.</strong>
                Email se šalje preko vašeg Gmail naloga. Idite na
                <a href="{{ route('profile.edit') }}">Profil</a>
                → <strong>Poveži Gmail nalog</strong>, pa pokušajte ponovo.
            </div>
        @else
            <div class="alert alert-success py-2 small mb-3">
                Gmail nalog je povezan ({{ auth()->user()->email }}). Mailovi se šalju sa vaše adrese.
            </div>
        @endif
    @endauth

    @if(!empty($globalUpit))
        <div class="card mb-4 border-primary shadow-sm">
            <div class="card-body py-3">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="globalTenderSelect" class="form-label fw-semibold mb-2">Tender</label>
                        <input type="text" id="globalTenderSearch" class="form-control mb-2" placeholder="Pretraga tendera po nazivu...">
                        <select id="globalTenderSelect" class="form-select">
                            <option value="">— Izaberite tender —</option>
                            @foreach($tenders ?? [] as $t)
                                <option
                                    value="{{ $t->id }}"
                                    data-project-id="{{ $t->project?->id ?? '' }}"
                                    @selected(!empty($tender) && $tender->id === $t->id)
                                >{{ $t->name }}{{ !$t->project ? ' [bez projekta]' : '' }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">Svi tenderi na koje imate pristup — uključujući one bez povezanog projekta.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="globalProjectSelect" class="form-label fw-semibold mb-2">Projekat (opciono)</label>
                        <input type="text" id="globalProjectSearch" class="form-control mb-2" placeholder="Pretraga projekta po nazivu...">
                        <select id="globalProjectSelect" class="form-select">
                            <option value="">— Izaberite projekat —</option>
                            @foreach($projects as $p)
                                <option
                                    value="{{ $p->id }}"
                                    data-status="{{ $p->status }}"
                                    data-tender-id="{{ $p->tender_id ?? '' }}"
                                    data-has-tender="{{ $p->tender_id ? '1' : '0' }}"
                                    @selected(!empty($project) && $project->id === $p->id)
                                >{{ $p->name }}{{ $p->status === 'neaktivan' ? ' [neaktivan]' : '' }}{{ !$p->tender_id ? ' [bez tendera]' : '' }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">Aktivni i neaktivni projekti. Ako projekat ima tender, forma se otvara preko tendera.</div>
                    </div>
                </div>
                <div class="alert alert-info mt-3 mb-0 small">
                    Izaberite <strong>tender</strong> za slanje upita (preporučeno) ili <strong>projekat</strong> koji ima povezan tender.
                </div>
                @if(($tenders ?? collect())->isEmpty() && $projects->isEmpty())
                    <div class="alert alert-warning mt-3 mb-0 small">
                        Trenutno nema tendera ni projekata na listi.
                    </div>
                @endif
            </div>
        </div>

        <div id="globalUpitFormSection" class="mb-4">
            @if(!empty($tender))
                @include('ponuda.partials.send-upit-form-global', compact('tender', 'project', 'documentsByFolder', 'tenderDocAccessRecipients'))
            @else
                <div class="alert alert-info mb-0" id="globalUpitPlaceholder">
                    Izaberite tender ili projekat da biste otvorili formu za slanje upita za ponudu.
                </div>
            @endif
        </div>
    @endif

    @if(!empty($globalUpit))
        @include('ponuda.partials.global-pretraga-ponuda', [
            'idPrefix' => 'Global',
            'ponudePretraga' => $ponudePretraga ?? null,
            'posiljaociPretraga' => $posiljaociPretraga ?? collect(),
            'tenders' => $tenders ?? collect(),
        ])
    @endif

    @if(empty($globalUpit) && !empty($tender))
    <a href="{{ route('lista-upita-ponuda', $tender->id) }}" class="btn btn-light btn-outline-dark btn-sm">
        <small>Lista upita i ponuda</small>
    </a>
    @endif
    {{-- Flash messages / errors --}}
    <div class="mt-3">
        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif

        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        @if(session('warning'))
            <div class="alert alert-warning">{{ session('warning') }}</div>
        @endif

        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    @if(!$showUpitForm && empty($globalUpit))
        <div class="alert alert-info mb-0">
            Izaberite projekat iz liste da biste otvorili formu za slanje upita za ponudu.
        </div>
    @elseif(empty($globalUpit))
    @include('ponuda.partials.upit-send-form-fields', [
        'tender' => $tender,
        'project' => $project ?? null,
        'documentsByFolder' => $documentsByFolder,
        'tenderDocAccessRecipients' => $tenderDocAccessRecipients ?? [],
        'formId' => null,
        'resendLista' => $resendLista ?? null,
        'prefillMaterijali' => $prefillMaterijali ?? [],
    ])
    @endif
</div>

@if($showUpitForm || !empty($globalUpit))
@push('scripts')
@include('ponuda.partials.upit-tip-kategorije-scripts')
@if($showUpitForm && empty($globalUpit))
@include('includes.scripts.radovi-autocomplete')
@endif
@if($showUpitForm || !empty($globalUpit))
<script src="https://cdn.ckeditor.com/ckeditor5/39.0.1/classic/ckeditor.js"></script>
@endif

<script>
window.resendPartnersPrefill = @json($resendPartnersPrefill ?? []);
window.resendEmailBodyPrefill = @json(
    old('email_body', !empty($resendLista) ? ($resendLista->email_body ?? '') : '')
);

window.initSendUpitForm = function () {
    const emailBody = document.querySelector('#email_body');
    if (!emailBody) return;

    if (window.emailEditor) {
        window.emailEditor.destroy().catch(() => {});
        window.emailEditor = null;
    }

    // ===== Inicijalizacija CKEditora =====
    ClassicEditor
        .create(document.querySelector('#email_body'), {
            toolbar: [
                'bold', 'italic', 'underline', 'strikethrough', '|',
                'link', 'bulletedList', 'numberedList', '|',
                'undo', 'redo'
            ],
            removePlugins: ['Table', 'TableToolbar'], // uklanja tabele
            initialData: window.resendEmailBodyPrefill || emailBody.value || '',
        })
        .then(editor => {
            window.emailEditor = editor;
            if (window.resendEmailBodyPrefill && !editor.getData()) {
                editor.setData(window.resendEmailBodyPrefill);
            }
            try {
                const root = editor.editing.view.document.getRoot();
                editor.editing.view.change(writer => {
                    writer.setStyle('font-family', '"Segoe UI", Tahoma, Arial, "Helvetica Neue", Helvetica, sans-serif', root);
                    writer.setStyle('font-size', '14px', root);
                    writer.setStyle('line-height', '1.5', root);
                    writer.setStyle('color', '#212529', root);
                });
            } catch (e) { /* CKEditor stil — fallback na CSS .ck-content */ }
        })
        .catch(error => console.error(error));

    const upitFormForSubject = emailBody.closest('form');
    if (upitFormForSubject && !upitFormForSubject.dataset.subjectValidationBound) {
        upitFormForSubject.dataset.subjectValidationBound = '1';
        const subjectInputEarly = upitFormForSubject.querySelector('[name="email_subject"]');
        const validateEmailSubject = function () {
            if (!subjectInputEarly) return true;
            subjectInputEarly.value = (subjectInputEarly.value || '').trim();
            const ok = subjectInputEarly.value !== '';
            if (!ok) {
                subjectInputEarly.setCustomValidity('Unesite predmet email poruke.');
                subjectInputEarly.classList.add('is-invalid');
                return false;
            }
            subjectInputEarly.setCustomValidity('');
            subjectInputEarly.classList.remove('is-invalid');
            return true;
        };
        subjectInputEarly?.addEventListener('input', validateEmailSubject);
        upitFormForSubject.addEventListener('submit', function (e) {
            if (!validateEmailSubject()) {
                e.preventDefault();
                e.stopImmediatePropagation();
                subjectInputEarly.classList.add('is-invalid');
                subjectInputEarly.reportValidity();
                subjectInputEarly.focus();
            }
        }, true);
    }

    // ===== Tenderska dokumentacija: dodavanje linka u CKEditor =====
    document.querySelectorAll('.addDocLinkBtn').forEach(btn => {
        btn.addEventListener('click', function () {
            const name = this.dataset.name;
            const link = this.dataset.link;

            if(window.emailEditor){
                const currentData = window.emailEditor.getData();
                window.emailEditor.setData(currentData + `<p>${name}: <a href="${link}" target="_blank">${link}</a></p>`);
            }

            // zatvori modal
            const modal = bootstrap.Modal.getInstance(document.getElementById('tenderDocsModal'));
            modal.hide();
        });
    });

    // ===== Selektovanje foldera dokumenata =====
    const folderSelect = document.getElementById('docFolderSelect');
    if(folderSelect){
        folderSelect.addEventListener('change', function(){
            document.querySelectorAll('.doc-folder').forEach(div => {
                div.style.display = div.dataset.folder === this.value ? 'block' : 'none';
            });
        });
    }

    // ===== Pretraga partnera =====
    const partnerInput = document.getElementById('poslovniPartnerSearch');
    const partnerResults = document.getElementById('partnerResults');
    const partnerSelectedContainer = document.getElementById('selectedPartners');
    const partnerHiddenWrapper = document.getElementById('partnersHiddenWrapper');
    if (!partnerInput || !partnerResults || !partnerSelectedContainer || !partnerHiddenWrapper) {
        return;
    }

    let selectedPartners = [];
    let partnerTimeout = null;

    partnerInput.addEventListener('input', function() {
        const query = this.value.trim();
        clearTimeout(partnerTimeout);
        partnerResults.innerHTML = '';
        if(query.length < 2) return;

        partnerTimeout = setTimeout(() => {
            fetch(`/partners/search?q=${encodeURIComponent(query)}`)
                .then(res => res.json())
                .then(data => {
                    partnerResults.innerHTML = '';
                    if(!data.length){
                        partnerResults.innerHTML = '<li class="list-group-item d-flex justify-content-between align-items-center gap-2"><span>Nema rezultata</span><a href="{{ route('partners.create') }}" target="_blank" class="btn btn-sm btn-outline-primary">Dodaj poslovnog partnera</a></li>';
                        return;
                    }
                    data.forEach(partner => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        const mesto = [partner.mesto, partner.drzava].filter(Boolean).join(', ');
                        li.textContent = partner.naziv
                            + (partner.pib ? ` (${window.partnerPoreznaOznaka(partner)}: ${partner.pib})` : '')
                            + (mesto ? ` · ${mesto}` : '')
                            + (partner.email ? ` (${partner.email})` : '');
                        li.addEventListener('click', () => {
                            addPartnerTag(partner);
                            partnerResults.innerHTML = '';
                            partnerInput.value = '';
                        });
                        partnerResults.appendChild(li);
                    });
                });
        }, 300);
    });

    function addPartnerTag(partner){
        if(selectedPartners.find(p => String(p.id) === String(partner.id))) return;
        selectedPartners.push(partner);

        const container = document.createElement('div');
        container.className = 'border p-2 mb-2 bg-light';

        const header = document.createElement('div');
        header.className = 'd-flex justify-content-between align-items-center mb-2';

        const nameLink = document.createElement('a');
        nameLink.href = `{{ url('/poslovni-partner') }}/${partner.id}`;
        nameLink.target = '_blank';
        nameLink.className = 'text-dark text-decoration-none';
        nameLink.textContent = partner.naziv
            + (partner.pib ? ` - ${window.partnerPoreznaOznaka(partner)}: ${partner.pib}` : '')
            + (partner.drzava ? ` - ${partner.drzava}` : '');

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'btn-close btn-sm';
        removeBtn.addEventListener('click', () => {
            selectedPartners = selectedPartners.filter(p => p.id !== partner.id);
            updatePartnerHiddenInputs();
            container.remove();
        });

        header.appendChild(nameLink);
        header.appendChild(removeBtn);
        container.appendChild(header);

        if(!partner.emails || partner.emails.length === 0){
            const noEmailWarn = document.createElement('div');
            noEmailWarn.className = 'alert alert-danger py-1 px-2 mb-0 small';
            noEmailWarn.innerHTML = 'Ovaj partner nema unetu nijednu email adresu — email mu <strong>neće biti poslat</strong>. '
                + `<a href="{{ url('/partners') }}/${partner.id}/edit" target="_blank">Dodaj email na kartici partnera</a>, pa ga ponovo izaberi.`;
            container.appendChild(noEmailWarn);
        }

        if(partner.emails && partner.emails.length > 0){
            const emailLabel = document.createElement('small');
            emailLabel.textContent = 'Izaberite email adrese (označite glavnog primaoca):';
            emailLabel.className = 'text-muted d-block mb-1';
            container.appendChild(emailLabel);

            partner.emails.forEach(email => {
                const emailDiv = document.createElement('div');
                emailDiv.className = 'border rounded p-2 mb-1 bg-white';

                const row = document.createElement('div');
                row.className = 'd-flex align-items-center justify-content-between gap-2';

                const left = document.createElement('div');
                left.className = 'form-check m-0';

                const selectedEmails = Array.isArray(partner.selected_emails) && partner.selected_emails.length
                    ? partner.selected_emails
                    : partner.emails;
                const primaryEmail = partner.primary || selectedEmails[0] || partner.emails[0];

                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.className = 'form-check-input';
                checkbox.id = `email-${partner.id}-${email}`;
                checkbox.value = email;
                checkbox.checked = selectedEmails.includes(email);
                
                // Add event listener to update hidden inputs when checkbox changes
                checkbox.addEventListener('change', () => {
                    // Ako je glavni primalac odčekiran, prebaci na prvi čekiran
                    const primary = container.querySelector(`input[name="primary-${partner.id}"]:checked`);
                    if (primary && !document.getElementById(`email-${partner.id}-${primary.value}`)?.checked) {
                        const firstChecked = container.querySelector(`input[id^="email-${partner.id}-"]:checked`);
                        if (firstChecked) {
                            const fallbackRadio = container.querySelector(`input[name="primary-${partner.id}"][value="${firstChecked.value}"]`);
                            if (fallbackRadio) fallbackRadio.checked = true;
                        }
                    }
                    updatePartnerHiddenInputs();
                });

                const label = document.createElement('label');
                label.className = 'form-check-label';
                label.htmlFor = checkbox.id;
                label.textContent = email;

                left.appendChild(checkbox);
                left.appendChild(label);

                const right = document.createElement('div');
                right.className = 'form-check m-0';
                const primaryRadio = document.createElement('input');
                primaryRadio.type = 'radio';
                primaryRadio.className = 'form-check-input';
                primaryRadio.name = `primary-${partner.id}`;
                primaryRadio.value = email;
                if (email === primaryEmail) {
                    primaryRadio.checked = true;
                }
                primaryRadio.addEventListener('change', () => {
                    const linkedCheckbox = document.getElementById(`email-${partner.id}-${email}`);
                    if (linkedCheckbox) linkedCheckbox.checked = true;
                    updatePartnerHiddenInputs();
                });

                const primaryLabel = document.createElement('label');
                primaryLabel.className = 'form-check-label small ms-1';
                primaryLabel.textContent = 'Glavni (TO)';

                right.appendChild(primaryRadio);
                right.appendChild(primaryLabel);

                const badgeWrap = document.createElement('div');
                badgeWrap.className = 'mt-1';
                const roleBadge = document.createElement('span');
                roleBadge.className = 'badge text-bg-primary';
                roleBadge.style.fontSize = '0.7rem';
                roleBadge.textContent = 'TO';
                badgeWrap.appendChild(roleBadge);

                row.appendChild(left);
                row.appendChild(right);
                emailDiv.appendChild(row);
                emailDiv.appendChild(badgeWrap);
                container.appendChild(emailDiv);

                function syncRoleBadge() {
                    const isChecked = checkbox.checked;
                    const isPrimary = primaryRadio.checked;
                    if (!isChecked) {
                        roleBadge.className = 'badge text-bg-secondary';
                        roleBadge.textContent = 'Nije u slanju';
                        return;
                    }
                    if (isPrimary) {
                        roleBadge.className = 'badge text-bg-primary';
                        roleBadge.textContent = 'TO';
                    } else {
                        roleBadge.className = 'badge text-bg-info';
                        roleBadge.textContent = 'CC';
                    }
                }

                checkbox.addEventListener('change', syncRoleBadge);
                primaryRadio.addEventListener('change', function() {
                    container.querySelectorAll(`input[name="primary-${partner.id}"]`).forEach(function(r) {
                        const emailVal = r.value;
                        const block = r.closest('.border');
                        if (!block) return;
                        const b = block.querySelector('.badge');
                        const linked = document.getElementById(`email-${partner.id}-${emailVal}`);
                        if (!b || !linked) return;
                        if (!linked.checked) {
                            b.className = 'badge text-bg-secondary';
                            b.textContent = 'Nije u slanju';
                        } else if (r.checked) {
                            b.className = 'badge text-bg-primary';
                            b.textContent = 'TO';
                        } else {
                            b.className = 'badge text-bg-info';
                            b.textContent = 'CC';
                        }
                    });
                });
                syncRoleBadge();
            });
        }

        partnerSelectedContainer.appendChild(container);
        updatePartnerHiddenInputs();
    }

    function updatePartnerHiddenInputs(){
        partnerHiddenWrapper.innerHTML = '';
        selectedPartners.forEach(p => {
            const idInput = document.createElement('input');
            idInput.type = 'hidden';
            idInput.name = 'poslovni_partneri_id[]';
            idInput.value = p.id;
            partnerHiddenWrapper.appendChild(idInput);

            const checkedEmails = Array.from(document.querySelectorAll(`input[id^="email-${p.id}-"]:checked`))
                .map(cb => cb.value);
            checkedEmails.forEach(email => {
                const emailInput = document.createElement('input');
                emailInput.type = 'hidden';
                emailInput.name = `partner_emails[${p.id}][]`;
                emailInput.value = email;
                partnerHiddenWrapper.appendChild(emailInput);
            });

            const checkedPrimary = document.querySelector(`input[name="primary-${p.id}"]:checked`);
            const primaryValue = checkedPrimary ? checkedPrimary.value : (checkedEmails[0] || null);
            if (primaryValue && checkedEmails.includes(primaryValue)) {
                const primaryInput = document.createElement('input');
                primaryInput.type = 'hidden';
                primaryInput.name = `partner_primary_email[${p.id}]`;
                primaryInput.value = primaryValue;
                partnerHiddenWrapper.appendChild(primaryInput);
            }
        });
    }

    const newDocsWrapper = document.getElementById('newDocsWrapper');
    if (newDocsWrapper) {
        document.querySelectorAll('.add-doc-btn').forEach(btn => {
            btn.addEventListener('click', function(){
                const wrapper = document.getElementById('newDocsWrapper');
                const div = document.createElement('div');
                div.className = 'input-group mb-2';
                div.innerHTML = `
                <input type="file" name="dokumenti_upit[]" class="form-control form-control-sm">
                <button type="button" class="btn btn-danger btn-sm removeDocBtn">-</button>
            `;
                wrapper.appendChild(div);
            });
        });

        newDocsWrapper.addEventListener('click', function(e){
            if(e.target.classList.contains('removeDocBtn')){
                e.target.closest('.input-group').remove();
            }
        });
    }

    const upitForm = partnerInput.closest('form');
    if (upitForm) {
        upitForm.addEventListener('submit', function (e) {
            updatePartnerHiddenInputs();

            const subjectInput = upitForm.querySelector('[name="email_subject"]');
            if (subjectInput) {
                subjectInput.value = (subjectInput.value || '').trim();
                if (!subjectInput.value) {
                    e.preventDefault();
                    alert('Unesite predmet email poruke.');
                    subjectInput.focus();
                    return;
                }
            }

            if (selectedPartners.length === 0) {
                e.preventDefault();
                alert('Izaberite bar jednog poslovnog partnera pre slanja.');
                return;
            }

            const partnersWithoutEmail = [];
            selectedPartners.forEach(function (p) {
                const checked = document.querySelectorAll('input[id^="email-' + p.id + '-"]:checked');
                if (checked.length === 0) {
                    partnersWithoutEmail.push(p.naziv || ('Partner #' + p.id));
                }
            });

            if (partnersWithoutEmail.length > 0) {
                e.preventDefault();
                alert(
                    'Nijedan email neće biti poslat — sledeći partneri nemaju označenu email adresu:\n\n'
                    + partnersWithoutEmail.join('\n')
                    + '\n\nDodajte email na kartici partnera, označite ga čekiranjem (TO), pa pokušajte ponovo.'
                );
            }
        });
    }

    window.addUpitPartnerFromSuggestion = addPartnerTag;

    // Prefill partnera / primalaca pri ponovnom slanju
    const resendPartners = Array.isArray(window.resendPartnersPrefill) ? window.resendPartnersPrefill : [];
    resendPartners.forEach(function (partner) {
        if (partner && partner.id) addPartnerTag(partner);
    });
};

window.initPredlozeniPartneri = function () {
    const emptyEl = document.getElementById('predlozeniPartneriEmpty');
    const loadingEl = document.getElementById('predlozeniPartneriLoading');
    const listEl = document.getElementById('predlozeniPartneriList');
    const addSafeBtn = document.getElementById('predlozeniPartneriAddSafe');
    if (!emptyEl || !loadingEl || !listEl) {
        return;
    }

    let timer = null;
    let latest = [];

    function readCategoryParams() {
        const params = new URLSearchParams();
        const grupa = document.querySelector('input[name="grupa_radova_id"]');
        if (grupa && grupa.value) {
            params.set('grupa_radova_id', grupa.value);
        }
        document.querySelectorAll('input[name="vrste_radova_id[]"]').forEach(function (el) {
            if (el.value) params.append('vrste_radova_id[]', el.value);
        });
        document.querySelectorAll('input[name="pozicije_radova_id[]"]').forEach(function (el) {
            if (el.value) params.append('pozicije_radova_id[]', el.value);
        });
        const drzavaOn = document.getElementById('predlozeniPartneriDrzavaOn');
        const drzavaSelect = document.getElementById('predlozeniPartneriDrzava');
        if (drzavaOn && drzavaOn.checked && drzavaSelect && drzavaSelect.value) {
            params.set('drzava', drzavaSelect.value);
        }
        return params;
    }

    function fillDrzave(drzave) {
        const select = document.getElementById('predlozeniPartneriDrzava');
        const block = document.getElementById('predlozeniPartneriBlock');
        if (!select) {
            return;
        }
        const preferred = (block?.dataset.predlogDrzava || '').trim();
        const current = select.value || preferred;
        const labels = Array.isArray(drzave) ? drzave.filter(Boolean) : [];
        const seen = new Set(labels.map(function (label) { return label.toLocaleLowerCase(); }));
        if (preferred && !seen.has(preferred.toLocaleLowerCase())) {
            labels.unshift(preferred);
        }
        labels.sort(function (a, b) { return a.localeCompare(b, 'sr'); });
        select.innerHTML = '<option value="">Izaberite zemlju</option>';
        labels.forEach(function (label) {
            const option = document.createElement('option');
            option.value = label;
            option.textContent = label;
            if (current && current.toLocaleLowerCase() === label.toLocaleLowerCase()) {
                option.selected = true;
            }
            select.appendChild(option);
        });
    }

    function setState(mode, message) {
        emptyEl.classList.toggle('d-none', mode !== 'empty');
        loadingEl.classList.toggle('d-none', mode !== 'loading');
        listEl.classList.toggle('d-none', mode !== 'list');
        if (mode === 'empty') {
            emptyEl.textContent = message || 'Izaberite grupu ili vrstu radova da vidite predlog.';
        }
        if (addSafeBtn) {
            addSafeBtn.classList.toggle('d-none', mode !== 'list');
        }
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;');
    }

    function render(rows) {
        latest = Array.isArray(rows) ? rows : [];
        listEl.innerHTML = '';
        if (!latest.length) {
            const drzavaOn = document.getElementById('predlozeniPartneriDrzavaOn');
            const drzavaSelect = document.getElementById('predlozeniPartneriDrzava');
            const filtered = drzavaOn && drzavaOn.checked && drzavaSelect && drzavaSelect.value;
            setState('empty', filtered
                ? 'Nema partnera u izabranoj zemlji.'
                : 'Nema partnera za izabrane kategorije.');
            return;
        }

        latest.forEach(function (partner) {
            const item = document.createElement('div');
            item.className = 'list-group-item';

            const reasons = Array.isArray(partner.reasons) ? partner.reasons.join(' · ') : '';
            const email = partner.email || (Array.isArray(partner.emails) && partner.emails[0]) || '';
            const mesto = [partner.mesto, partner.drzava].filter(Boolean).join(', ');
            const warn = partner.recently_contacted
                ? '<span class="badge text-bg-warning ms-1">Skorašnji kontakt</span>'
                : '';

            item.innerHTML =
                '<div class="d-flex flex-wrap justify-content-between align-items-start gap-2">' +
                    '<div>' +
                        '<div class="fw-semibold">' + escapeHtml(partner.naziv) +
                            ' <span class="badge text-bg-light border">' + escapeHtml(partner.score) + '</span>' +
                            warn +
                        '</div>' +
                        '<div class="small text-muted">' + escapeHtml(reasons) + '</div>' +
                        (mesto ? '<div class="small">' + escapeHtml(mesto) + '</div>' : '') +
                        (email ? '<div class="small">' + escapeHtml(email) + '</div>' : '') +
                    '</div>' +
                    '<button type="button" class="btn btn-sm btn-outline-primary js-predlozeni-add">Dodaj</button>' +
                '</div>';

            item.querySelector('.js-predlozeni-add')?.addEventListener('click', function () {
                if (typeof window.addUpitPartnerFromSuggestion === 'function') {
                    window.addUpitPartnerFromSuggestion(partner);
                }
            });
            listEl.appendChild(item);
        });

        setState('list');
    }

    function loadSuggestions() {
        const params = readCategoryParams();
        if (![...params.keys()].length) {
            latest = [];
            listEl.innerHTML = '';
            setState('empty');
            return;
        }

        setState('loading');
        clearTimeout(timer);
        timer = setTimeout(function () {
            fetch(@json(route('partners.suggestions')) + '?' + params.toString(), {
                headers: { 'Accept': 'application/json' },
            })
                .then(function (res) { return res.ok ? res.json() : { data: [] }; })
                .then(function (payload) {
                    fillDrzave(payload.drzave || []);
                    const on = document.getElementById('predlozeniPartneriDrzavaOn');
                    const sel = document.getElementById('predlozeniPartneriDrzava');
                    if (on && on.checked && sel && !sel.value) {
                        latest = [];
                        listEl.innerHTML = '';
                        setState('empty', 'Izaberite zemlju da suzite predlog.');
                        return;
                    }
                    render(payload.data || []);
                })
                .catch(function () { setState('empty', 'Predlog trenutno nije dostupan.'); });
        }, 250);
    }

    if (addSafeBtn) {
        addSafeBtn.addEventListener('click', function () {
            latest.filter(function (p) { return !p.recently_contacted; }).forEach(function (partner) {
                if (typeof window.addUpitPartnerFromSuggestion === 'function') {
                    window.addUpitPartnerFromSuggestion(partner);
                }
            });
        });
    }

    const drzavaOn = document.getElementById('predlozeniPartneriDrzavaOn');
    const drzavaSelect = document.getElementById('predlozeniPartneriDrzava');
    if (drzavaOn && drzavaSelect && drzavaOn.dataset.bound !== '1') {
        drzavaOn.dataset.bound = '1';
        drzavaOn.addEventListener('change', function () {
            drzavaSelect.disabled = !drzavaOn.checked;
            loadSuggestions();
        });
        drzavaSelect.addEventListener('change', loadSuggestions);
    }

    $(document).off('upit:kategorije-changed.predlozeni').on('upit:kategorije-changed.predlozeni', loadSuggestions);
    loadSuggestions();
};

window.initUpitDriveFolderPicker = function () {
    const block = document.getElementById('upitDriveSaveFolderBlock');
    const saveBaseEl = document.getElementById('saveDriveBase');
    const saveSubEl = document.getElementById('saveDriveSub');
    const saveSubSubEl = document.getElementById('saveDriveSubSub');
    const saveSubSubSubEl = document.getElementById('saveDriveSubSubSub');
    const savePathEl = document.getElementById('saveDriveCurrentPath');
    const btnConfirmSaveFolder = document.getElementById('btnConfirmSaveFolder');
    const btnSaveDriveRefresh = document.getElementById('btnSaveDriveRefresh');
    const attachmentDrivePath = document.getElementById('attachmentDrivePath');
    const attachmentDrivePathDisplay = document.getElementById('attachmentDrivePathDisplay');
    const modalEl = document.getElementById('driveSaveFolderModal');

    if (!block || !saveBaseEl || !modalEl) return;

    const listUrl = block.dataset.driveListUrl || '';
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        || document.querySelector('input[name="_token"]')?.value
        || '';

    function buildDrivePath(base, sub = '', subSub = '', subSubSub = '') {
        return [base, sub, subSub, subSubSub]
            .map(part => (part || '').trim().replace(/^\/+|\/+$/g, ''))
            .filter(Boolean)
            .join('/');
    }

    function currentSaveFolderPath() {
        return buildDrivePath(
            saveBaseEl?.value || '',
            saveSubEl?.value || '',
            saveSubSubEl?.value || '',
            saveSubSubSubEl?.value || ''
        );
    }

    function updateSaveFolderUi() {
        const path = currentSaveFolderPath();
        if (savePathEl) savePathEl.textContent = path || '— (izaberite bar prvi nivo)';
        if (btnConfirmSaveFolder) btnConfirmSaveFolder.disabled = !path;
    }

    async function loadDrivePath(base, sub = '', subSub = '', subSubSub = '') {
        const path = buildDrivePath(base, sub, subSub, subSubSub);
        const url = new URL(listUrl, window.location.origin);
        url.searchParams.set('path', path);
        const res = await fetch(url.toString(), {
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
        });
        const data = await res.json();
        if (!res.ok) {
            throw new Error(data?.message || 'Greška pri učitavanju sa Drive-a.');
        }
        return { dirs: data.dirs || [], files: data.files || [], path };
    }

    async function loadSaveSecondLevel() {
        if (!saveSubEl || !saveBaseEl?.value) return;
        saveSubEl.innerHTML = '<option value="">Učitavam...</option>';
        saveSubEl.disabled = true;
        if (saveSubSubEl) {
            saveSubSubEl.innerHTML = '<option value="">Prvo izaberi podfolder</option>';
            saveSubSubEl.disabled = true;
            saveSubSubEl.value = '';
        }
        if (saveSubSubSubEl) {
            saveSubSubSubEl.innerHTML = '<option value="">Prvo izaberi 3. nivo</option>';
            saveSubSubSubEl.disabled = true;
            saveSubSubSubEl.value = '';
        }
        try {
            const data = await loadDrivePath(saveBaseEl.value, '');
            const folderNames = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            saveSubEl.innerHTML = [
                '<option value="">(ovaj nivo — bez podfoldera)</option>',
                ...folderNames.map(n => {
                    const safe = n.replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    return `<option value="${safe}">${safe}</option>`;
                }),
            ].join('');
            saveSubEl.disabled = false;
        } catch (e) {
            saveSubEl.innerHTML = `<option value="">${(e && e.message) ? e.message : 'Greška'}</option>`;
        }
        updateSaveFolderUi();
    }

    async function loadSaveThirdLevel() {
        if (!saveSubSubEl || !saveBaseEl?.value) return;
        if (!saveSubEl?.value) {
            saveSubSubEl.innerHTML = '<option value="">Prvo izaberi podfolder</option>';
            saveSubSubEl.disabled = true;
            if (saveSubSubSubEl) {
                saveSubSubSubEl.innerHTML = '<option value="">Prvo izaberi 3. nivo</option>';
                saveSubSubSubEl.disabled = true;
                saveSubSubSubEl.value = '';
            }
            updateSaveFolderUi();
            return;
        }
        saveSubSubEl.innerHTML = '<option value="">Učitavam...</option>';
        saveSubSubEl.disabled = true;
        if (saveSubSubSubEl) {
            saveSubSubSubEl.innerHTML = '<option value="">Prvo izaberi 3. nivo</option>';
            saveSubSubSubEl.disabled = true;
            saveSubSubSubEl.value = '';
        }
        try {
            const data = await loadDrivePath(saveBaseEl.value, saveSubEl.value, '');
            const folderNames = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            saveSubSubEl.innerHTML = [
                '<option value="">(ovaj nivo — bez podfoldera)</option>',
                ...folderNames.map(n => {
                    const safe = n.replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    return `<option value="${safe}">${safe}</option>`;
                }),
            ].join('');
            saveSubSubEl.disabled = false;
        } catch (e) {
            saveSubSubEl.innerHTML = `<option value="">${(e && e.message) ? e.message : 'Greška'}</option>`;
        }
        updateSaveFolderUi();
    }

    async function loadSaveFourthLevel() {
        if (!saveSubSubSubEl || !saveBaseEl?.value) return;
        if (!saveSubSubEl?.value) {
            saveSubSubSubEl.innerHTML = '<option value="">Prvo izaberi 3. nivo</option>';
            saveSubSubSubEl.disabled = true;
            updateSaveFolderUi();
            return;
        }
        saveSubSubSubEl.innerHTML = '<option value="">Učitavam...</option>';
        saveSubSubSubEl.disabled = true;
        try {
            const data = await loadDrivePath(saveBaseEl.value, saveSubEl?.value || '', saveSubSubEl.value, '');
            const folderNames = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            saveSubSubSubEl.innerHTML = [
                '<option value="">(ovaj nivo — bez podfoldera)</option>',
                ...folderNames.map(n => {
                    const safe = n.replace(/</g, '&lt;').replace(/>/g, '&gt;');
                    return `<option value="${safe}">${safe}</option>`;
                }),
            ].join('');
            saveSubSubSubEl.disabled = false;
        } catch (e) {
            saveSubSubSubEl.innerHTML = `<option value="">${(e && e.message) ? e.message : 'Greška'}</option>`;
        }
        updateSaveFolderUi();
    }

    async function initSaveFolderBases() {
        if (!listUrl) {
            saveBaseEl.innerHTML = '<option value="">Drive lista nije dostupna</option>';
            return;
        }
        try {
            const data = await loadDrivePath('', '');
            const dirs = (data.dirs || []).map(d => (d.name || '').trim()).filter(Boolean);
            if (!dirs.length) {
                saveBaseEl.innerHTML = '<option value="">Nema foldera</option>';
                updateSaveFolderUi();
                return;
            }
            saveBaseEl.innerHTML = dirs.map(name => {
                const safe = name.replace(/</g, '&lt;').replace(/>/g, '&gt;');
                return `<option value="${safe}">${safe}</option>`;
            }).join('');
            await loadSaveSecondLevel();
        } catch (e) {
            saveBaseEl.innerHTML = `<option value="">${(e && e.message) ? e.message : 'Greška'}</option>`;
        }
        updateSaveFolderUi();
    }

    saveBaseEl.onchange = () => loadSaveSecondLevel();
    if (saveSubEl) saveSubEl.onchange = () => loadSaveThirdLevel();
    if (saveSubSubEl) saveSubSubEl.onchange = () => loadSaveFourthLevel();
    if (saveSubSubSubEl) saveSubSubSubEl.onchange = () => updateSaveFolderUi();
    if (btnSaveDriveRefresh) {
        btnSaveDriveRefresh.onclick = () => {
            if (saveBaseEl?.value) loadSaveSecondLevel();
            else initSaveFolderBases();
        };
    }
    if (modalEl._upitDriveShowHandler) {
        modalEl.removeEventListener('show.bs.modal', modalEl._upitDriveShowHandler);
    }
    modalEl._upitDriveShowHandler = function () {
        initSaveFolderBases();
    };
    modalEl.addEventListener('show.bs.modal', modalEl._upitDriveShowHandler);
    if (btnConfirmSaveFolder) {
        btnConfirmSaveFolder.onclick = function () {
            const path = currentSaveFolderPath();
            if (!path) return;
            const pathInput = document.getElementById('attachmentDrivePath');
            const pathDisplay = document.getElementById('attachmentDrivePathDisplay');
            if (pathInput) pathInput.value = path;
            if (pathDisplay) pathDisplay.value = path;
            if (typeof bootstrap !== 'undefined') {
                (bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl)).hide();
            }
        };
    }
    const btnClear = document.getElementById('btnClearSaveFolder');
    if (btnClear) {
        btnClear.onclick = function () {
            const pathInput = document.getElementById('attachmentDrivePath');
            const pathDisplay = document.getElementById('attachmentDrivePathDisplay');
            if (pathInput) pathInput.value = '';
            if (pathDisplay) pathDisplay.value = '';
        };
    }
};

window.initUpitFormPage = function () {
    if (typeof window.initUpitTipKategorijeToggle === 'function') {
        window.initUpitTipKategorijeToggle();
    }
    if (typeof window.initRadoviAutocomplete === 'function' && document.querySelector('#grupaRadovaSearch')) {
        window.initRadoviAutocomplete();
    }
    if (document.querySelector('#email_body') || document.querySelector('#poslovniPartnerSearch')) {
        window.initSendUpitForm();
    }
    if (typeof window.initPredlozeniPartneri === 'function') {
        window.initPredlozeniPartneri();
    }
    if (typeof window.initUpitDriveFolderPicker === 'function') {
        window.initUpitDriveFolderPicker();
    }
};

document.addEventListener('DOMContentLoaded', window.initUpitFormPage);
</script>

<style>
/* Srpska latinica - dosledan font stack na celoj formi i u CK editoru */
.upit-mail-container,
.upit-mail-container input,
.upit-mail-container select,
.upit-mail-container textarea,
.upit-mail-container .form-control,
.upit-mail-container .form-select,
.upit-mail-container .form-label,
.upit-mail-container .btn,
.upit-mail-container .list-group-item,
.upit-mail-container .modal,
.upit-mail-container .ck-editor__editable_inline,
.upit-mail-container .ck.ck-content {
    font-family: "Segoe UI", Tahoma, Arial, "Helvetica Neue", Helvetica, sans-serif;
}

.upit-mail-container .ck-editor__editable_inline,
.upit-mail-container .ck.ck-content {
    font-size: 14px;
    line-height: 1.5;
    color: #212529;
}

/* stretchable textarea */
.ck-editor__editable_inline {
    min-height: 150px;
    resize: vertical;
}

/* keep autocomplete lists above form controls */
#partnerResults,
#grupaRadovaResults,
#vrstaRadovaResults,
#pozicijaRadovaResults {
    z-index: 2000;
    max-height: 260px;
    overflow-y: auto;
    box-shadow: 0 6px 18px rgba(0,0,0,0.12);
}
</style>
@endpush
@endif

@if(!empty($globalUpit))
@push('scripts')
@include('includes.scripts.radovi-autocomplete')
<script>
(function () {
    const formUrlBase = @json(url('/posalji-upit-ponudu/forma'));
    const tenderFormUrlBase = @json(url('/posalji-upit-ponudu/forma-tender'));
    const placeholderHtml = @json('<div class="alert alert-info mb-0">Izaberite tender ili projekat da biste otvorili formu za slanje upita za ponudu.</div>');
    const noTenderHtml = @json('<div class="alert alert-warning mb-0">Izabrani projekat je na listi, ali još nema povezan tender. Izaberite tender direktno ili povežite tender na projekat.</div>');

    function updateGlobalTitle(label) {
        const title = document.getElementById('globalUpitTitle');
        if (!title) return;
        title.textContent = label ? ('Upit za ponudu — ' + label) : 'Upit za ponudu';
    }

    function syncUrlParams({ tenderId, projectId }) {
        const url = new URL(window.location.href);
        url.searchParams.delete('tender');
        url.searchParams.delete('project');
        if (tenderId) {
            url.searchParams.set('tender', tenderId);
        } else if (projectId) {
            url.searchParams.set('project', projectId);
        }
        window.history.replaceState({}, '', url.toString());
    }

    async function destroyEditor() {
        if (window.emailEditor) {
            try { await window.emailEditor.destroy(); } catch (e) {}
            window.emailEditor = null;
        }
    }

    async function loadFormHtml(section, url) {
        section.innerHTML = '<div class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Učitavam tender i dokumentaciju...</div>';
        await destroyEditor();
        const res = await fetch(url, {
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'text/html',
            },
            credentials: 'same-origin',
        });
        if (!res.ok) {
            const errText = await res.text();
            console.error('Upit forma fragment:', res.status, errText.slice(0, 500));
            throw new Error('HTTP ' + res.status);
        }
        section.innerHTML = await res.text();
        if (typeof window.initUpitFormPage === 'function') {
            window.initUpitFormPage();
        }
    }

    async function loadGlobalUpitFormByTender(tenderId) {
        const section = document.getElementById('globalUpitFormSection');
        if (!section) return;

        const tenderSelect = document.getElementById('globalTenderSelect');
        const projectSelect = document.getElementById('globalProjectSelect');
        const opt = tenderSelect?.querySelector('option[value="' + tenderId + '"]');
        const label = opt ? opt.textContent.trim() : '';

        updateGlobalTitle(label);
        syncUrlParams({ tenderId: tenderId || null, projectId: null });

        if (projectSelect) {
            projectSelect.value = opt?.dataset.projectId || '';
        }

        if (!tenderId) {
            section.innerHTML = placeholderHtml;
            await destroyEditor();
            return;
        }

        try {
            await loadFormHtml(section, tenderFormUrlBase + '/' + encodeURIComponent(tenderId));
        } catch (e) {
            console.error('loadGlobalUpitFormByTender failed:', e);
            section.innerHTML = '<div class="alert alert-danger mb-0">Greška pri učitavanju podataka za izabrani tender.</div>';
        }
    }

    async function loadGlobalUpitFormByProject(projectId) {
        const section = document.getElementById('globalUpitFormSection');
        if (!section) return;

        const projectSelect = document.getElementById('globalProjectSelect');
        const tenderSelect = document.getElementById('globalTenderSelect');
        const opt = projectSelect?.querySelector('option[value="' + projectId + '"]');
        const label = opt ? opt.textContent.trim() : '';

        updateGlobalTitle(label);
        syncUrlParams({ tenderId: null, projectId: projectId || null });

        if (!projectId) {
            if (tenderSelect?.value) {
                return;
            }
            section.innerHTML = placeholderHtml;
            await destroyEditor();
            return;
        }

        if (opt && opt.dataset.hasTender !== '1') {
            section.innerHTML = noTenderHtml;
            if (tenderSelect) tenderSelect.value = '';
            await destroyEditor();
            return;
        }

        if (tenderSelect && opt?.dataset.tenderId) {
            tenderSelect.value = opt.dataset.tenderId;
        }

        try {
            await loadFormHtml(section, formUrlBase + '/' + encodeURIComponent(projectId));
        } catch (e) {
            console.error('loadGlobalUpitFormByProject failed:', e);
            section.innerHTML = '<div class="alert alert-danger mb-0">Greška pri učitavanju podataka za izabrani projekat.</div>';
        }
    }

    document.getElementById('globalTenderSelect')?.addEventListener('change', function () {
        const projectSelect = document.getElementById('globalProjectSelect');
        if (projectSelect) {
            const opt = this.options[this.selectedIndex];
            projectSelect.value = opt?.dataset.projectId || '';
        }
        loadGlobalUpitFormByTender(this.value);
    });

    document.getElementById('globalProjectSelect')?.addEventListener('change', function () {
        loadGlobalUpitFormByProject(this.value);
    });

    document.getElementById('globalTenderSearch')?.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        const select = document.getElementById('globalTenderSelect');
        if (!select) return;
        Array.from(select.options).forEach((opt, idx) => {
            if (idx === 0) {
                opt.hidden = false;
                return;
            }
            opt.hidden = q !== '' && !opt.textContent.toLowerCase().includes(q);
        });
    });

    document.getElementById('globalProjectSearch')?.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        const select = document.getElementById('globalProjectSelect');
        if (!select) return;

        Array.from(select.options).forEach((opt, idx) => {
            if (idx === 0) {
                opt.hidden = false;
                return;
            }
            opt.hidden = q !== '' && !opt.textContent.toLowerCase().includes(q);
        });
    });
})();
</script>
@endpush
@endif

@endsection