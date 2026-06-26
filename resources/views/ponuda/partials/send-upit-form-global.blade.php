<div class="mb-2">
    <span class="badge bg-light text-dark border">
        Tender: <strong>{{ $tender->name }}</strong>
    </span>
</div>
<a href="{{ route('lista-upita-ponuda', $tender->id) }}" class="btn btn-light btn-outline-dark btn-sm mb-3">
    <small>Lista upita i ponuda za ovaj tender</small>
</a>

<form method="POST" action="{{ route('upit.sendMail', $tender) }}" enctype="multipart/form-data" id="globalUpitSendForm">
    @csrf
    <input type="hidden" name="user_id" value="{{ auth()->user()->id }}">
    <input type="hidden" name="project_id" value="{{ $project->id }}">
    <div class="row mb-3 upit-tip-checkboxes">
        <div class="col-3" style="background-color: lightgrey; padding: 3px; border-radius: 5px; margin: 3px; text-align:center;">
            <label>Materijal</label>
            <input type="checkbox" name="materijal" class="upit-tip-materijal" value="1" />
        </div>
        <div class="col-3" style="background-color: lightgrey; padding: 3px; border-radius: 5px; margin: 3px; text-align:center;">
            <label>Rad i Materijal</label>
            <input type="checkbox" name="radimaterijal" class="upit-tip-radimaterijal" value="1" />
        </div>
        <div class="col-3" style="background-color: lightgrey; padding: 3px; border-radius: 5px; margin: 3px; text-align:center;">
            <label>Rad/Usluge</label>
            <input type="checkbox" name="rad" class="upit-tip-rad" value="1" />
        </div>
    </div>
    <div class="row g-3">
        @include('ponuda.partials.upit-kategorije-fields', ['project' => $project])

        <div class="col-md-12 position-relative">
            <label for="poslovniPartnerSearch">Pretrazi poslovnog partnera</label>
            <input type="text" name="poslovni_partner_search" id="poslovniPartnerSearch" class="form-control" autocomplete="off">
            <ul id="partnerResults" class="list-group position-absolute mt-1 w-100"></ul>
            <div id="selectedPartners" class="mt-2"></div>
            <div id="partnersHiddenWrapper"></div>
        </div>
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
        @if(count($tender->documents) > 0)
        <div class="col-12 mt-3">
            <label>Tenderska dokumentacija</label>
            <button type="button" class="btn btn-light btn-outline-dark btn-sm" data-bs-toggle="modal" data-bs-target="#tenderDocsModal">
                Dodaj tendersku dokumentaciju
            </button>
            <div class="modal fade" id="tenderDocsModal" tabindex="-1">
                <div class="modal-dialog modal-lg">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">Tenderska dokumentacija — {{ $tender->name }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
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
                            @foreach($documentsByFolder as $folder => $docs)
                            <div class="doc-folder" data-folder="{{ $folder }}" style="display: {{ $loop->first ? 'block' : 'none' }}">
                                <ul class="list-group">
                                    @foreach($docs as $doc)
                                    <li class="list-group-item d-flex justify-content-between">
                                        <span>{{ $doc->name }}</span>
                                        <button type="button" class="btn btn-sm btn-outline-primary addDocLinkBtn" data-link="{{ $doc->link }}" data-name="{{ $doc->name }}">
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
        <div class="col-12 mt-3">
            <button type="button" class="btn btn-light btn-outline-dark btn-sm add-doc-btn mt-2">Dodaj fajl</button>
            <div id="newDocsWrapper" class="mt-2"></div>
        </div>
    </div>
    <div class="col-12 mt-3">
        <button type="submit" class="btn btn-warning btn-outline-dark col-12">Pošalji upite</button>
    </div>
</form>
