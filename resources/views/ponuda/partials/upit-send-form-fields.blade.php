@php
    $formId = $formId ?? null;
    $formIdAttribute = !empty($formId) ? 'id="' . e($formId) . '"' : '';
    $brandName = $companyBrandName ?? 'Structura Concept';
    $defaultSubject = $brandName.' - Upit za ponudu';
    $defaultEmailBody = filled($prefillEmailBody ?? null)
        ? $prefillEmailBody
        : '<p>Poštovani,</p><p>'.e($brandName).'</p>';
@endphp

<form method="POST" action="{{ route('upit.sendMail', $tender) }}" enctype="multipart/form-data" {!! $formIdAttribute !!}>
    @csrf
    <input type="hidden" name="user_id" value="{{ auth()->user()->id }}">
    @if(!empty($project))
    <input type="hidden" name="project_id" value="{{ $project->id }}">
    @endif
    @if(!empty($resendLista))
    <input type="hidden" name="lista_ponuda_id" value="{{ $resendLista->id }}">
    @endif
    @foreach($prefillDinamikaIds ?? [] as $dinId)
    <input type="hidden" name="dinamika_ids[]" value="{{ (int) $dinId }}">
    @endforeach

    @include('ponuda.partials.upit-tip-checkboxes', [
        'resendLista' => $resendLista ?? null,
        'prefillMaterijali' => $prefillMaterijali ?? [],
    ])

    <div class="row g-3">
        @include('ponuda.partials.upit-kategorije-fields', [
            'project' => $project ?? null,
            'resendLista' => $resendLista ?? null,
            'prefillMaterijali' => $prefillMaterijali ?? [],
        ])

        @php
            $predlogDrzava = trim((string) (
                (($project->drzava ?? '') !== '')
                    ? $project->drzava
                    : ($tender->drzava ?? '')
            ));
        @endphp
        <div class="col-12" id="predlozeniPartneriBlock" data-predlog-drzava="{{ $predlogDrzava }}">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <label class="form-label fw-semibold mb-0">Predloženi partneri</label>
                <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="predlozeniPartneriAddSafe">
                    Dodaj sve bez skorašnjeg kontakta
                </button>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3 mb-2">
                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="predlozeniPartneriDrzavaOn" @checked($predlogDrzava !== '')>
                    <label class="form-check-label" for="predlozeniPartneriDrzavaOn">Filtriraj po zemlji partnera</label>
                </div>
                <select class="form-select form-select-sm" id="predlozeniPartneriDrzava" style="max-width: 16rem;" @disabled($predlogDrzava === '')>
                    <option value="">Izaberite zemlju</option>
                    @if($predlogDrzava !== '')
                        <option value="{{ $predlogDrzava }}" selected>{{ $predlogDrzava }}</option>
                    @endif
                </select>
            </div>
            <div id="predlozeniPartneriEmpty" class="form-text">
                Izaberite grupu ili vrstu radova da vidite predlog.
            </div>
            <div id="predlozeniPartneriLoading" class="form-text d-none">Učitavanje predloga…</div>
            <div id="predlozeniPartneriList" class="list-group d-none"></div>
        </div>

        <div class="col-md-12 position-relative">
            <label for="poslovniPartnerSearch">Pretrazi poslovnog partnera</label>
            <input type="text" name="poslovni_partner_search" id="poslovniPartnerSearch" class="form-control" autocomplete="off">
            <ul id="partnerResults" class="list-group position-absolute mt-1 w-100"></ul>
            <div id="selectedPartners" class="mt-2"></div>
            <div id="partnersHiddenWrapper"></div>
        </div>

        <div class="col-12 mt-4" style="background-color: #f8f9fa; padding: 15px; border-radius: 5px; border: 1px solid #dee2e6;">
            <label for="email_subject" class="form-label fw-bold">Predmet email poruke</label>
            <input type="text" id="email_subject" name="email_subject" class="form-control form-control-lg @error('email_subject') is-invalid @enderror"
                   value="{{ old('email_subject', !empty($resendLista) && $resendLista->email_subject ? $resendLista->email_subject : $defaultSubject) }}"
                   placeholder="{{ $defaultSubject }}"
                   autocomplete="off"
                   maxlength="500"
                   required
                   style="background-color: white;">
            <div class="invalid-feedback">Predmet email poruke je obavezan.</div>
            @error('email_subject')
                <div class="text-danger small mt-1">{{ $message }}</div>
            @enderror
        </div>
        <div class="col-12 mt-3">
            <label for="email_body" class="form-label fw-bold">Tekst email poruke</label>
            <textarea id="email_body" name="email_body" class="form-control">{{ old('email_body', !empty($resendLista) ? ($resendLista->email_body ?? '') : $defaultEmailBody) }}</textarea>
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
                            <h5 class="modal-title">
                                Tenderska dokumentacija
                                @if(!empty($tender->name))
                                    — {{ $tender->name }}
                                @endif
                            </h5>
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

        @php
            $tenderDocAccessRecipients = $tenderDocAccessRecipients ?? [];
        @endphp
        @if(!empty($project))
        <div class="col-12 mt-3">
            <label class="form-label fw-semibold">Pristup tenderskoj dokumentaciji</label>
            @if(count($tenderDocAccessRecipients) > 0)
                <div class="form-text mb-2">
                    Pri slanju upita, dokumenta na Drive-u dobijaju pristup samo članovi tenderskog tima i rukovodioci na projektu <strong>{{ $project->name }}</strong>. Koordinator radova nema pristup.
                </div>
                <ul class="list-group list-group-flush border rounded mb-0">
                    @foreach($tenderDocAccessRecipients as $person)
                    <li class="list-group-item py-2 d-flex flex-wrap justify-content-between gap-2">
                        <span>{{ $person['name'] }}</span>
                        <span class="text-muted small">
                            {{ $person['position'] ?: '—' }}
                            @if(!empty($person['email']))
                                · {{ $person['email'] }}
                            @endif
                        </span>
                    </li>
                    @endforeach
                </ul>
            @else
                <div class="alert alert-warning small mb-0">
                    Niko od članova tenderskog tima ni rukovodilaca na projektu <strong>{{ $project->name }}</strong> ne dobija pristup. Koordinator radova i ostali van tenderskog tima ostaju bez dokumentacije.
                </div>
            @endif
        </div>
        @endif

        <div class="col-12 mt-3">
            <button type="button" class="btn btn-light btn-outline-dark btn-sm add-doc-btn mt-2">Dodaj fajl</button>
            <div class="form-text small text-muted mt-1">
                Prilog max <strong>20 MB</strong> po fajlu (Gmail limit). Veće dokumente dodajte kao <strong>Drive link</strong> u tekst poruke, ne kao attachment.
                @if(!empty($resendLista))
                    <br>Pri ponovnom slanju izaberite priloge ispočetka (prethodni preveliki fajlovi nisu sačuvani u poruci).
                @endif
            </div>
            <div id="newDocsWrapper" class="mt-2"></div>

            @php
                $tenderDriveName = $tender->name ?? 'Tender';
                $defaultUpitDriveHint = 'Podrazumevano: Tenderi / '.$tenderDriveName.' / Upiti za ponudu / …';
                $upitDriveListUrl = route('upit.drive-list', $tender);
            @endphp
            <div class="mt-3 p-3 border rounded bg-light" id="upitDriveSaveFolderBlock"
                 data-drive-list-url="{{ $upitDriveListUrl }}">
                <label class="form-label fw-semibold mb-1">Folder na Drive-u za čuvanje lokalnih priloga</label>
                <input type="hidden" name="attachment_drive_path" id="attachmentDrivePath" value="{{ old('attachment_drive_path', '') }}">
                <div class="input-group input-group-sm">
                    <input type="text" class="form-control" id="attachmentDrivePathDisplay" readonly
                           value="{{ old('attachment_drive_path', '') }}"
                           placeholder="{{ $defaultUpitDriveHint }}">
                    <button type="button" class="btn btn-outline-dark" data-bs-toggle="modal" data-bs-target="#driveSaveFolderModal">
                        Izaberi folder
                    </button>
                    <button type="button" class="btn btn-outline-secondary" id="btnClearSaveFolder" title="Vrati podrazumevanu putanju">
                        Podrazumevano
                    </button>
                </div>
                <div class="small text-muted mt-1">
                    Maks <strong>20 MB</strong> po fajlu (ukupno do 20 MB). Lokalni prilozi se arhiviraju u folder tendera
                    <strong>Tenderi / {{ $tenderDriveName }}</strong>. Ako ne izaberete folder, koristi se
                    <strong>Upiti za ponudu</strong>.
                </div>
            </div>
        </div>
    </div>

    <!-- Izbor foldera gde se čuvaju lokalni prilozi -->
    <div class="modal fade" id="driveSaveFolderModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Folder za čuvanje priloga</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3">
                        Izaberite folder unutar tenderske dokumentacije
                        (<strong>Tenderi / {{ $tenderDriveName }}</strong>). Lokalni prilozi sa forme biće uploadovani u taj folder.
                    </p>
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-6 col-xl">
                            <label class="form-label small mb-1">Folder (prvi nivo)</label>
                            <select class="form-select form-select-sm" id="saveDriveBase">
                                <option value="">Učitavam...</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6 col-xl">
                            <label class="form-label small mb-1">Podfolder (drugi nivo)</label>
                            <select class="form-select form-select-sm" id="saveDriveSub" disabled>
                                <option value="">Prvo izaberi folder</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6 col-xl">
                            <label class="form-label small mb-1">Podfolder (treći nivo)</label>
                            <select class="form-select form-select-sm" id="saveDriveSubSub" disabled>
                                <option value="">Prvo izaberi podfolder</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-6 col-xl">
                            <label class="form-label small mb-1">Podfolder (četvrti nivo)</label>
                            <select class="form-select form-select-sm" id="saveDriveSubSubSub" disabled>
                                <option value="">Prvo izaberi 3. nivo</option>
                            </select>
                        </div>
                        <div class="col-12 col-xl-auto">
                            <button class="btn btn-outline-primary btn-sm w-100" type="button" id="btnSaveDriveRefresh">Osveži</button>
                        </div>
                    </div>
                    <hr>
                    <div class="small mb-1"><strong>Izabrana putanja:</strong></div>
                    <div class="border rounded p-2 bg-light small" id="saveDriveCurrentPath">—</div>
                    <div class="small text-muted mt-2" id="saveDriveDirsHint">Podfolderi u ovom nivou učitavaju se u padajuće liste iznad.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Otkaži</button>
                    <button type="button" class="btn btn-primary btn-sm" id="btnConfirmSaveFolder" disabled>Koristi ovaj folder</button>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 mt-3">
        <button type="submit" class="btn btn-warning btn-outline-dark col-12">
            @if(!empty($resendLista))
                Pošalji ponovo
            @else
                Pošalji upite
            @endif
        </button>
        @if(!empty($resendLista))
            <a href="{{ route('lista-upita-ponuda', $tender->id) }}" class="btn btn-outline-secondary col-12 mt-2">Nazad na listu</a>
        @endif
    </div>
</form>
