@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $showUpitForm = empty($globalUpit) || !empty($project);
@endphp

<div class="p-5 container upit-mail-container" style="padding-top:5px !important;">
    <h3 @if(!empty($globalUpit)) id="globalUpitTitle" @endif>
        @if(!empty($globalUpit))
            Upit za ponudu
            @if(!empty($project))
                — {{ $project->name }}
            @endif
        @else
            Upit za ponudu - tender: {{ $tender->name }}
        @endif
    </h3>

    @if(!empty($globalUpit))
        <div class="card mb-4 border-primary shadow-sm">
            <div class="card-body py-3">
                <label for="globalProjectSelect" class="form-label fw-semibold mb-2">Aktivan projekat</label>
                <select id="globalProjectSelect" class="form-select">
                    <option value="">— Izaberite projekat —</option>
                    @foreach($projects as $p)
                        <option value="{{ $p->id }}" @selected(!empty($project) && $project->id === $p->id)>{{ $p->name }}</option>
                    @endforeach
                </select>
                <div class="form-text">Izbor projekta učitava formu, tendersku dokumentaciju i podatke tendera za taj projekat.</div>
                @if($projects->isEmpty())
                    <div class="alert alert-warning mt-3 mb-0 small">
                        Trenutno nema aktivnih projekata sa povezanim tenderom za slanje upita.
                    </div>
                @endif
            </div>
        </div>

        <div id="globalUpitFormSection" class="mb-4">
            @if(!empty($project) && !empty($tender))
                @include('ponuda.partials.send-upit-form-global', compact('tender', 'project', 'documentsByFolder'))
            @else
                <div class="alert alert-info mb-0" id="globalUpitPlaceholder">
                    Izaberite projekat iz liste da biste otvorili formu za slanje upita za ponudu.
                </div>
            @endif
        </div>
    @endif

    @if(!empty($globalUpit))
        @include('ponuda.partials.global-pretraga-ponuda', [
            'idPrefix' => 'Global',
            'ponudePretraga' => $ponudePretraga ?? null,
            'posiljaociPretraga' => $posiljaociPretraga ?? collect(),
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
    <form method="POST" action="{{ route('upit.sendMail', $tender) }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="user_id" value="{{ auth()->user()->id }}">
        @if(isset($project) && $project)
        <input type="hidden" name="project_id" value="{{ $project->id }}">
        @endif
        <div class="row mb-3">
            <div class="col-3" style="background-color: lightgrey; padding: 3px; border-radius: 5px; margin: 3px; text-align:center;">
                <label>Materijal</label>
                <input type="checkbox" name="materijal" class="btn btn-sm btn-success" />
            </div>
            <div class="col-3" style="background-color: lightgrey; padding: 3px; border-radius: 5px; margin: 3px; text-align:center;">
                <label>Rad i Materijal</label>
                <input type="checkbox" name="radimaterijal" class="btn btn-sm btn-success" />
            </div>
            <div class="col-3" style="background-color: lightgrey; padding: 3px; border-radius: 5px; margin: 3px; text-align:center;">
                <label>Rad/Usluge</label>
                <input type="checkbox" name="rad" class="btn btn-sm btn-success" />
            </div>
        </div>
        <div class="row g-3">
            <!-- Grupa radova -->
            <div class="col-md-12 position-relative">
                <label>Grupa radova</label>
                <input type="text" id="grupaRadovaSearch" class="form-control" autocomplete="off">
                <ul id="grupaRadovaResults" class="list-group position-absolute mt-1 w-50"></ul>
                <div id="selectedGrupe" class="mt-2"></div>
            </div>
            <!-- Vrsta radova -->
            <div class="col-md-12 position-relative">
                <label>Vrsta radova</label>
                <input type="text" id="vrstaRadovaSearch" class="form-control" autocomplete="off" disabled>
                <ul id="vrstaRadovaResults" class="list-group position-absolute mt-1 w-50"></ul>
                <div id="selectedVrste" class="mt-2"></div>
                <div id="vrstaHiddenWrapper"></div>
            </div>

            <!-- Pozicija radova -->
            <div class="col-md-12 position-relative">
                <label>Pozicija radova</label>
                <input type="text" id="pozicijaRadovaSearch" class="form-control" autocomplete="off" disabled>
                <ul id="pozicijaRadovaResults" class="list-group position-absolute mt-1 w-50"></ul>
                <div id="selectedPozicije" class="mt-2"></div>
                <div id="pozicijaHiddenWrapper"></div>
            </div>

            <!-- Pretraga partnera -->
            <div class="col-md-12 position-relative">
                <label for="poslovniPartnerSearch">Pretrazi poslovnog partnera</label>
                <input type="text" name="poslovni_partner_search" id="poslovniPartnerSearch" class="form-control" autocomplete="off">
                <ul id="partnerResults" class="list-group position-absolute mt-1 w-100"></ul>
                <div id="selectedPartners" class="mt-2"></div>
                <div id="partnersHiddenWrapper"></div>
            </div>

            <!-- Tekst email upita -->
            <div class="col-12 mt-4" style="background-color: #f8f9fa; padding: 15px; border-radius: 5px; border: 1px solid #dee2e6;">
                <label for="email_subject" class="form-label fw-bold">Predmet email poruke</label>
                <input type="text" id="email_subject" name="email_subject" class="form-control form-control-lg" value="Upit za ponudu" required style="background-color: white;">
            </div>
            <div class="col-12 mt-3">
                <label for="email_body" class="form-label fw-bold">Tekst email poruke</label>
                <textarea id="email_body" name="email_body" class="form-control"></textarea>
                <div class="form-text">
                    Pozdrav i potpis se automatski dodaju iz tvog naloga, a ispod njih ide aktivan kompanijski šablon (logo, mesečni paragraf, donja slika).
                </div>
            </div>
            <!-- Tenderska dokumentacija -->
            @if(count($tender->documents) > 0)
            <div class="col-12 mt-3">
                <label>Tenderska dokumentacija</label>
                <button type="button" class="btn btn-light btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#tenderDocsModal">
                    Dodaj tendersku dokumentaciju
                </button>
                <!-- Modal -->
                <div class="modal fade" id="tenderDocsModal" tabindex="-1">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">

                            <div class="modal-header">
                                <h5 class="modal-title">Tenderska dokumentacija</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">

                                {{-- Lista svih foldera tenderske dokumentacije --}}
                                @if($documentsByFolder->keys()->count() > 1 || !$documentsByFolder->has('root'))

                                <label class="mb-1">Izaberite folder iz tenderske dokumentacije</label>
                                <select id="docFolderSelect" class="form-select mb-3">
                                    @foreach($documentsByFolder as $folder => $docs)
                                    <option value="{{ $folder }}">
                                        {{ $folder === 'root' ? 'Osnovni dokumenti' : $folder }}
                                    </option>
                                    @endforeach
                                </select>

                                @endif

                                {{-- Dokumenti --}}
                                @foreach($documentsByFolder as $folder => $docs)
                                <div class="doc-folder"
                                    data-folder="{{ $folder }}"
                                    style="display: {{ $loop->first ? 'block' : 'none' }}">

                                    <ul class="list-group">
                                        @foreach($docs as $doc)
                                        <li class="list-group-item d-flex justify-content-between">
                                            <span>{{ $doc->name }}</span>
                                            <button type="button"
                                                class="btn btn-sm btn-outline-primary addDocLinkBtn"
                                                data-link="{{ $doc->link }}"
                                                data-name="{{ $doc->name }}">
                                                Dodaj
                                            </button>
                                        </li>
                                        @endforeach
                                    </ul>
                                </div>
                                @endforeach

                            </div>

                            <div class="modal-footer">
                                <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
                            </div>

                        </div>
                    </div>
                </div>

            </div>
            @endif

            <!-- Dodavanje fajlova (attachment) -->
            <div class="col-12 mt-3">
                <button type="button" class="btn btn-light btn-outline-dark btn-sm add-doc-btn mt-2">Dodaj fajl</button>
                <div id="newDocsWrapper" class="mt-2"></div>
            </div>

        </div>

        <!-- Submit -->
        <div class="col-12 mt-3">
            <button type="submit" class="btn btn-warning btn-outline-dark col-12">Pošalji upite</button>
        </div>
    </form>
    @endif
</div>

@if($showUpitForm || !empty($globalUpit))
@push('scripts')
@if($showUpitForm && empty($globalUpit))
@include('includes.scripts.radovi-autocomplete')
@endif
@if($showUpitForm || !empty($globalUpit))
<script src="https://cdn.ckeditor.com/ckeditor5/39.0.1/classic/ckeditor.js"></script>
@endif

<script>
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
        })
        .then(editor => {
            window.emailEditor = editor;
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
                        partnerResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                        return;
                    }
                    data.forEach(partner => {
                        const li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        li.textContent = partner.naziv
                            + (partner.pib ? ` (PIB: ${partner.pib})` : '')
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
        if(selectedPartners.find(p => p.id === partner.id)) return;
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
            + (partner.pib ? ` - PIB: ${partner.pib}` : '')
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

                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox';
                checkbox.className = 'form-check-input';
                checkbox.id = `email-${partner.id}-${email}`;
                checkbox.value = email;
                checkbox.checked = true;
                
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
                if (email === partner.emails[0]) {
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
};

document.addEventListener('DOMContentLoaded', function () {
    if (document.querySelector('#email_body')) {
        window.initSendUpitForm();
    }
});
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
    const placeholderHtml = @json('<div class="alert alert-info mb-0">Izaberite projekat iz liste da biste otvorili formu za slanje upita za ponudu.</div>');

    function updateGlobalTitle(projectId) {
        const title = document.getElementById('globalUpitTitle');
        if (!title) return;
        if (!projectId) {
            title.textContent = 'Upit za ponudu';
            return;
        }
        const opt = document.querySelector('#globalProjectSelect option[value="' + projectId + '"]');
        title.textContent = 'Upit za ponudu — ' + (opt ? opt.textContent.trim() : '');
    }

    function syncUrlProject(projectId) {
        const url = new URL(window.location.href);
        if (projectId) {
            url.searchParams.set('project', projectId);
        } else {
            url.searchParams.delete('project');
        }
        window.history.replaceState({}, '', url.toString());
    }

    async function loadGlobalUpitForm(projectId) {
        const section = document.getElementById('globalUpitFormSection');
        if (!section) return;

        updateGlobalTitle(projectId);
        syncUrlProject(projectId);

        if (!projectId) {
            section.innerHTML = placeholderHtml;
            if (window.emailEditor) {
                try { await window.emailEditor.destroy(); } catch (e) {}
                window.emailEditor = null;
            }
            return;
        }

        section.innerHTML = '<div class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm me-2"></span>Učitavam tender i dokumentaciju...</div>';

        if (window.emailEditor) {
            try { await window.emailEditor.destroy(); } catch (e) {}
            window.emailEditor = null;
        }

        try {
            const res = await fetch(formUrlBase + '/' + encodeURIComponent(projectId), {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html',
                },
                credentials: 'same-origin',
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            section.innerHTML = await res.text();
            if (typeof window.initSendUpitForm === 'function') {
                window.initSendUpitForm();
            }
            if (typeof window.initRadoviAutocomplete === 'function') {
                window.initRadoviAutocomplete();
            }
        } catch (e) {
            section.innerHTML = '<div class="alert alert-danger mb-0">Greška pri učitavanju podataka za izabrani projekat.</div>';
        }
    }

    document.getElementById('globalProjectSelect')?.addEventListener('change', function () {
        loadGlobalUpitForm(this.value);
    });
})();
</script>
@endpush
@endif

@endsection