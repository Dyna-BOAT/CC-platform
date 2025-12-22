@extends('layouts.app')
@include('layouts.navigation')

@section('content')

<div class="p-5 container" style="padding-top:5px !important;">
    <h3>Upit za ponudu - tender: {{ $tender->name }}</h3>
    <!-- proveri da li je ulogovan user ima ulogu referenet tehnicke pripreme i da li ne na communicationPlanu   -->
    <a href="{{ route('lista-upita-ponuda', $tender->id) }}" class="btn btn-light btn-outline-dark btn-sm"><small>Lista upita i ponuda</small></a>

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
                <textarea id="email_body" name="email_body" class=" form-control"></textarea>
            </div>

            <!-- Tenderska dokumentacija -->
            @if(count($tender->documents) > 0)
            <!-- Tenderska dokumentacija -->
            <div class="col-12 mt-3">
                <label>Tenderska dokumentacija</label>
               <button type="button" class="btn btn-light btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#tenderDocsModal">
                    Dodaj tendersku dokumentaciju
                </button>
                <!-- Modal za tendersku dokumentaciju -->
                <div class="modal fade" id="tenderDocsModal" tabindex="-1" aria-labelledby="tenderDocsModalLabel" aria-hidden="true">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="tenderDocsModalLabel">Tenderska dokumentacija</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                    </div>
                    <div class="modal-body">
                        <ul class="list-group">
                        @foreach($tender->documents as $doc)
                            <li class="list-group-item d-flex justify-content-between align-items-center">
                            <span>{{ $doc->name }}</span>
                            <button type="button" class="btn btn-sm btn-outline-primary addDocLinkBtn" data-link="{{ $doc->link }}" data-name="{{ $doc->name }}">
                                Dodaj u poruku
                            </button>
                            </li>
                        @endforeach
                        </ul>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
                    </div>
                    </div>
                </div>
                </div>
                <div id="dokumentiContainerWrapper" style="display: none;">
                    <div id="dokumentiContainer"></div>
                    <div id="newDocsWrapper" class="mt-2"></div>
                    <button type="button" id="addDocBtn" class="btn btn-light btn-outline-dark btn-sm mt-2">Dodaj fajl</button>
                </div>
            </div>
            @endif
            <div class="col-12 mt-3">
                <button type="button" id="addDocBtn" class="btn btn-light btn-outline-dark btn-sm mt-2">Dodaj fajl</button>
                <div id="newDocsWrapper" class="mt-2"></div>
            </div>
        </div>

        <!-- Submit -->
        <div class="col-12 mt-3">
            <button type="submit" class="btn btn-warning btn-outline-dark col-12">Pošalji upite</button>
        </div>
</div>
</form>
</div>

@push('scripts')
@include('includes.scripts.radovi-autocomplete')
<script>
    document.addEventListener('DOMContentLoaded', function() {
    const emailBody = document.getElementById('email_body');

        document.querySelectorAll('.addDocLinkBtn').forEach(btn => {
            btn.addEventListener('click', function() {
                const link = this.dataset.link;
                const name = this.dataset.name;

                // Ubaci link u textarea na kraju
                emailBody.value += `\n${name}: ${link}`;

                // Opcionalno zatvori modal
                const modalEl = document.getElementById('tenderDocsModal');
                const modal = bootstrap.Modal.getInstance(modalEl);
                modal.hide();
            });
        });
    });

    document.addEventListener('DOMContentLoaded', function() {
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

            const tag = document.createElement('div');
            tag.className = 'btn btn-sm btn-secondary bg-lightgrey me-1 mb-1 w-100 d-flex justify-content-between align-items-center';

            let shortName = partner.naziv.length > 120 ? partner.naziv.substring(0, 120) + '...' : partner.naziv;
            tag.textContent = shortName + (partner.email ? ` (${partner.email})` : '') + (partner.drzava ? ` - ${partner.drzava}` : '');

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn-close btn-close-white btn-sm ms-1';
            removeBtn.addEventListener('click', () => {
                selectedPartners = selectedPartners.filter(p => p.id !== partner.id);
                updatePartnerHiddenInputs();
                tag.remove();
            });

            tag.appendChild(removeBtn);
            partnerSelectedContainer.appendChild(tag);
            updatePartnerHiddenInputs();
        }

        function updatePartnerHiddenInputs() {
            partnerHiddenWrapper.innerHTML = ''; // obriši stare inpute
            selectedPartners.forEach(p => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'poslovni_partneri_id[]';
                input.value = p.id;
                partnerHiddenWrapper.appendChild(input);
            });
        }


        // ===== Upload dokumenata =====
        const addDocBtn = document.getElementById('addDocBtn');
        const newDocsWrapper = document.getElementById('newDocsWrapper');
        const existingContainer = document.getElementById('dokumentiContainer');

        addDocBtn.addEventListener('click', function() {
            const div = document.createElement('div');
            div.className = 'input-group mb-2';
            div.innerHTML = `
            <input type="file" name="dokumenti_upit[]" class="form-control form-control-sm">
            <button type="button" class="btn btn-danger btn-sm removeDocBtn">-</button>
        `;
            newDocsWrapper.appendChild(div);
        });

        newDocsWrapper.addEventListener('click', function(e) {
            if (e.target.classList.contains('removeDocBtn')) {
                e.target.closest('.input-group').remove();
            }
        });

        existingContainer.addEventListener('click', function(e) {
            if (e.target.classList.contains('removeExistingDoc')) {
                e.target.closest('.existing-doc').remove();
            }
        });

    });
</script>

@endpush
@endsection