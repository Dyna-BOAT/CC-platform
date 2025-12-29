@extends('layouts.app')
@include('layouts.navigation')

@section('content')

<div class="p-5 container" style="padding-top:5px !important;">
    <h3>Upit za ponudu - tender: {{ $tender->name }}</h3>
    <a href="{{ route('lista-upita-ponuda', $tender->id) }}" class="btn btn-light btn-outline-dark btn-sm">
        <small>Lista upita i ponuda</small>
    </a>

    <form method="POST" action="{{ route('upit.sendMail', $tender) }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="user_id" value="{{ auth()->user()->id }}">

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
                <ul id="partnerResults" class="list-group position-absolute mt-1"></ul>
                <div id="selectedPartners" class="mt-2"></div>
                <div id="partnersHiddenWrapper"></div>
            </div>

            <!-- Tekst email upita -->
            <div class="col-12 mt-3">
                <label for="email_body">Tekst email poruke</label>
                <textarea id="email_body" name="email_body" class="form-control"></textarea>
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

                                {{-- Ako postoje folderi (v1, v2...) --}}
                                @if($documentsByFolder->keys()->count() > 1 || !$documentsByFolder->has('root'))

                                <label class="mb-1">Izaberite verziju</label>
                                <select id="docFolderSelect" class="form-select mb-3">
                                    @foreach($documentsByFolder as $folder => $docs)
                                    <option value="{{ $folder }}">
                                        {{ $folder === 'root' ? 'Osnovni dokumenti' : strtoupper($folder) }}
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
</div>

@push('scripts')
@include('includes.scripts.radovi-autocomplete')
<!-- Place the first <script> tag in your HTML's <head> -->
<script src="https://cdn.tiny.cloud/1/uxcbkkd84gkezhv955lsmofhsybpealkml61yuzubtrn6d06/tinymce/8/tinymce.min.js" referrerpolicy="origin" crossorigin="anonymous"></script>

<!-- Place the following <script> and <textarea> tags your HTML's <body> -->
<script>
  tinymce.init({
    selector: 'textarea',
    plugins: [
      // Core editing features
      'anchor', 'autolink', 'charmap', 'codesample', 'emoticons', 'link', 'lists', 'media', 'searchreplace', 'table', 'visualblocks', 'wordcount',
      // Your account includes a free trial of TinyMCE premium features
      // Try the most popular premium features until Jan 12, 2026:
      'checklist', 'mediaembed', 'casechange', 'formatpainter', 'pageembed', 'a11ychecker', 'tinymcespellchecker', 'permanentpen', 'powerpaste', 'advtable', 'advcode', 'advtemplate', 'ai', 'uploadcare', 'mentions', 'tinycomments', 'tableofcontents', 'footnotes', 'mergetags', 'autocorrect', 'typography', 'inlinecss', 'markdown','importword', 'exportword', 'exportpdf'
    ],
    toolbar: 'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | link media table mergetags | addcomment showcomments | spellcheckdialog a11ycheck typography uploadcare | align lineheight | checklist numlist bullist indent outdent | emoticons charmap | removeformat',
    tinycomments_mode: 'embedded',
    tinycomments_author: 'Author name',
    mergetags_list: [
      { value: 'First.Name', title: 'First Name' },
      { value: 'Email', title: 'Email' },
    ],
    ai_request: (request, respondWith) => respondWith.string(() => Promise.reject('See docs to implement AI Assistant')),
    uploadcare_public_key: '936043cab49df4e63d08',
  });
</script>

    document.addEventListener('DOMContentLoaded', function () {

    const folderSelect = document.getElementById('docFolderSelect');

    if (folderSelect) {
        folderSelect.addEventListener('change', function () {
            document.querySelectorAll('.doc-folder').forEach(div => {
                div.style.display = div.dataset.folder === this.value ? 'block' : 'none';
            });
        });
    }

    document.querySelectorAll('.addDocLinkBtn').forEach(btn => {
        btn.addEventListener('click', function () {
            const emailBody = document.getElementById('email_body');
            emailBody.value += `\n${this.dataset.name}: ${this.dataset.link}`;

            const modal = bootstrap.Modal.getInstance(
                document.getElementById('tenderDocsModal')
            );
            modal.hide();
        });
    });

});
    document.addEventListener('DOMContentLoaded', function() {
        const emailBody = document.getElementById('email_body');

        // ===== Tenderska dokumentacija: ubacivanje u textarea =====
        document.querySelectorAll('.addDocLinkBtn').forEach(btn => {
            btn.addEventListener('click', function() {
                const link = this.dataset.link;
                const name = this.dataset.name;

                emailBody.value += `\n${name}: ${link}`;

                // Zatvori modal
                const modalEl = document.getElementById('tenderDocsModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                modal.hide();
            });
        });

        // ===== Pretraga partnera =====
        const partnerInput = document.getElementById('poslovniPartnerSearch');
        const partnerResults = document.getElementById('partnerResults');
        const partnerSelectedContainer = document.getElementById('selectedPartners');
        const partnerHiddenWrapper = document.getElementById('partnersHiddenWrapper');
        let selectedPartners = [];
        let partnerTimeout = null;

        partnerInput.addEventListener('input', function() {
            const query = this.value.trim();
            clearTimeout(partnerTimeout);
            partnerResults.innerHTML = '';
            if (query.length < 2) return;

            partnerTimeout = setTimeout(() => {
                fetch(`/partners/search?q=${encodeURIComponent(query)}`)
                    .then(res => res.json())
                    .then(data => {
                        partnerResults.innerHTML = '';
                        if (!data.length) {
                            partnerResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                            return;
                        }
                        data.forEach(partner => {
                            const li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action';
                            li.textContent = partner.naziv + (partner.email ? ` (${partner.email})` : '');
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

        function addPartnerTag(partner) {
            if (selectedPartners.find(p => p.id === partner.id)) return;

            selectedPartners.push(partner);

            const container = document.createElement('div');
            container.className = 'border p-2 mb-2 bg-light';

            // Partner name and remove button
            const header = document.createElement('div');
            header.className = 'd-flex justify-content-between align-items-center mb-2';

            const nameLink = document.createElement('a');
            nameLink.href = `/poslovni-partner/${partner.id}`;
            nameLink.target = '_blank';
            nameLink.className = 'text-dark text-decoration-none';
            nameLink.textContent = partner.naziv + (partner.drzava ? ` - ${partner.drzava}` : '');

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

            // Emails
            if (partner.emails && partner.emails.length > 0) {
                const emailLabel = document.createElement('small');
                emailLabel.textContent = 'Izaberite email adrese:';
                emailLabel.className = 'text-muted d-block mb-1';
                container.appendChild(emailLabel);

                partner.emails.forEach(email => {
                    const emailDiv = document.createElement('div');
                    emailDiv.className = 'form-check';

                    const checkbox = document.createElement('input');
                    checkbox.type = 'checkbox';
                    checkbox.className = 'form-check-input';
                    checkbox.id = `email-${partner.id}-${email}`;
                    checkbox.value = email;
                    checkbox.checked = true; // Default checked

                    const label = document.createElement('label');
                    label.className = 'form-check-label';
                    label.htmlFor = `email-${partner.id}-${email}`;
                    label.textContent = email;

                    emailDiv.appendChild(checkbox);
                    emailDiv.appendChild(label);
                    container.appendChild(emailDiv);
                });
            }

            partnerSelectedContainer.appendChild(container);
            updatePartnerHiddenInputs();
        }

        function updatePartnerHiddenInputs() {
            partnerHiddenWrapper.innerHTML = '';
            selectedPartners.forEach(p => {
                // Partner ID
                const idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.name = 'poslovni_partneri_id[]';
                idInput.value = p.id;
                partnerHiddenWrapper.appendChild(idInput);

                // Selected emails
                const checkedEmails = Array.from(document.querySelectorAll(`input[id^="email-${p.id}-"]:checked`))
                    .map(cb => cb.value);
                checkedEmails.forEach(email => {
                    const emailInput = document.createElement('input');
                    emailInput.type = 'hidden';
                    emailInput.name = `partner_emails[${p.id}][]`;
                    emailInput.value = email;
                    partnerHiddenWrapper.appendChild(emailInput);
                });
            });
        }

        // ===== Dodavanje fajlova (attachments) =====
        document.querySelectorAll('.add-doc-btn').forEach(btn => {
            btn.addEventListener('click', function() {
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

        document.getElementById('newDocsWrapper').addEventListener('click', function(e) {
            if (e.target.classList.contains('removeDocBtn')) {
                e.target.closest('.input-group').remove();
            }
        });

    });
</script>
@endpush

@endsection