@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="lg-container">

    <!-- Filter Forma -->
    <div class="card">
        <div class="p-2">
            <form method="GET" action="{{ route('analiza.ponuda', $tender->id) }}" class="row g-3">
                <div class="col-md-6">
                    <label for="grupa" class="form-label">Filtriraj po grupi radova</label>
                    <select name="grupa" id="grupa" class="form-select">
                        <option value="">Sve grupe</option>
                        <option value="null" {{ request('grupa') == 'null' ? 'selected' : '' }}>Nema kategorije</option>
                        @foreach($grupeRadova as $grupa)
                        <option value="{{ $grupa->id }}" {{ request('grupa') == $grupa->id ? 'selected' : '' }}>{{ $grupa->sifra }} - {{ $grupa->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="col-md-12 btn btn-outline-dark">Filtriraj</button>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <a href="{{ route('uputstvo.analiza-ponuda-stampa') }}"
                       class="btn btn-outline-info w-100"
                       target="_blank" rel="noopener">
                        Uputstvo
                    </a>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <a href="{{ route('offer-comparison.create', ['tender_id' => $tender->id]) }}"
                       class="btn btn-primary w-100"
                       title="Uporedi Excel predmer sa pristiglim Excel ponudama">
                        Poređenje Excel
                    </a>
                </div>
            </form>
        </div>
    </div>
    @if($ponude->isEmpty())
    <div class="alert alert-info mt-3">
        Nema ponuda za izabranu grupu radova.
    </div>
    @else
    <!-- GRUPISANE PONUDE PO GRUPAMA RADOVA -->
    @foreach($ponude->groupBy('grupa_radova_id') as $grupaId => $grupaPonude)
    @php
    $grupa = $grupaId ? $grupeRadova->firstWhere('id', $grupaId) : null;
    $grupaAnaliza = isset($analizaFiles[$grupaId]) ? $analizaFiles[$grupaId] : collect();
    $grupaPlanItems = $grupaId ? $planItems->where('grupa_radova_id', $grupaId)->values() : collect();
    $currentOdobrena = $grupaPlanItems->first()?->odobrena_document_id;
    @endphp

    <div class="card mb-4 shadow-sm">
        <div class="card-header bg-dark text-white">
            <strong>
                @if($grupa)
                {{ $grupa->sifra }} - {{ $grupa->naziv }} - {{ $grupa->vrsta}}
                @else
                &#10071; Nema kategorije
                @endif
                &mdash; Saglasnosti na ponude
            </strong>
        </div>

        <div class="card-body p-0">
            <form method="POST" action="{{ $grupaId ? route('link.analiza.ponuda', [$tender->id, $grupaId]) : route('analiza.ponuda.sacuvaj', $tender->id) }}">
                @csrf
                <div class="table-responsive analiza-table-scroll">
                <table class="table table-bordered m-0 analiza-ponuda-table">
                    <thead class="table-secondary">
                        <tr>
                            <th class="col-ponudjac">Ponudjač</th>
                            <th class="col-datum">Datum</th>
                            <th class="vrednost-col">Vrednost</th>
                            <th class="col-tip">Tip</th>
                            <th class="col-revidovanje">Status ponude</th>
                            <th class="kategorije-radova-col">Kategorije</th>
                            <th class="col-fajlovi">Dokumenti ponude</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($grupaPonude as $ponuda)
                        <tr>
                            <td class="col-ponudjac">
                                <div class="fw-semibold">{{ $ponuda->poslovniPartner?->naziv ?: $ponuda->naziv_ponudjaca ?: $ponuda->poslovni_partner_name ?: '-' }}</div>
                                <button type="button"
                                        class="btn btn-sm btn-outline-secondary mt-2 btn-ponuda-istorija"
                                        data-ponuda-id="{{ $ponuda->id }}"
                                        title="Ko je šta evidentirao na ovoj ponudi">
                                    <i class="bi bi-clock-history me-1"></i>Istorija
                                </button>
                            </td>
                            <td>{{ $ponuda->created_at->format('d.m.Y') }}</td>
                            <td class="kategorije-radova-col vrednost-col">
                                <div class="d-flex align-items-center gap-2">
                                    <span>{{ $ponuda->vrednost_radova ? number_format($ponuda->vrednost_radova, 2, ',', '.') : '-' }}</span>
                                    <button type="button"
                                        class="btn btn-sm btn-outline-secondary btn-edit-vrednost icon-btn"
                                        data-ponuda-id="{{ $ponuda->id }}"
                                        data-vrednost="{{ $ponuda->vrednost_radova ? number_format($ponuda->vrednost_radova, 2, ',', '.') : '' }}"
                                        title="Izmeni vrednost">
                                        ✎
                                    </button>
                                </div>
                            </td>
                            <td>
                                @php
                                    $trenutniTip = 'rad';
                                    if($ponuda->radimaterijal) $trenutniTip = 'radimaterijal';
                                    elseif($ponuda->materijal) $trenutniTip = 'materijal';
                                @endphp
                                <div class="d-flex align-items-center gap-1">
                                    <select class="form-select form-select-sm tip-angazovanja-select" data-ponuda-id="{{ $ponuda->id }}">
                                        <option value="rad" {{ $trenutniTip === 'rad' ? 'selected' : '' }}>Rad</option>
                                        <option value="materijal" {{ $trenutniTip === 'materijal' ? 'selected' : '' }}>Materijal</option>
                                        <option value="radimaterijal" {{ $trenutniTip === 'radimaterijal' ? 'selected' : '' }}>Rad i Materijal</option>
                                    </select>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-dark btn-save-tip-angazovanja icon-btn"
                                            data-ponuda-id="{{ $ponuda->id }}"
                                            title="Izmeni">
                                        ✎
                                    </button>
                                </div>
                            </td>
                            <td class="col-revidovanje">
                                <div class="analiza-status-stack">
                                    <div class="form-check form-switch mb-1">
                                        <input type="checkbox"
                                               class="form-check-input revidovanje-checkbox"
                                               id="revidovanje-{{ $grupaId }}-{{ $ponuda->id }}"
                                               form=""
                                               data-ponuda-id="{{ $ponuda->id }}"
                                               data-revidovanje-comment="{{ $ponuda->revidovanje_comment }}"
                                               @checked((bool)($ponuda->revidovanje ?? false))>
                                        <label class="form-check-label small" for="revidovanje-{{ $grupaId }}-{{ $ponuda->id }}">Revizija</label>
                                    </div>
                                    @if((bool)($ponuda->revidovanje ?? false) && (
                                        (int)($ponuda->revidovanje_comment_user_id ?? 0) === (int)auth()->id()
                                        || \App\Support\PonudaOdobravanjeAccess::isAdmin(auth()->user())
                                    ))
                                        <button type="button"
                                                class="btn btn-sm btn-outline-secondary mb-1 btn-edit-revidovanje-comment icon-btn"
                                                data-ponuda-id="{{ $ponuda->id }}"
                                                data-revidovanje-comment="{{ e((string)($ponuda->revidovanje_comment ?? '')) }}"
                                                title="Izmeni komentar">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                    @endif
                                    @if(!empty($ponuda->revidovanje_comment))
                                        <div class="small text-muted mb-2 analiza-status-comment">{{ $ponuda->revidovanje_comment }}</div>
                                    @endif

                                    <div class="form-check form-switch">
                                        <input type="checkbox"
                                               class="form-check-input btn-odustali"
                                               id="odustali-{{ $grupaId }}-{{ $ponuda->id }}"
                                               data-ponuda-id="{{ $ponuda->id }}"
                                               data-partner="{{ $ponuda->poslovniPartner?->naziv ?: $ponuda->naziv_ponudjaca ?: $ponuda->poslovni_partner_name ?: 'Ponuda' }}"
                                               data-odustali="{{ $ponuda->odustali ? '1' : '0' }}"
                                               data-komentar="{{ $ponuda->odustali_komentar }}"
                                               @checked((bool) $ponuda->odustali)
                                               @disabled(! $canMarkOdustali)>
                                        <label class="form-check-label small {{ $ponuda->odustali ? 'fw-semibold text-danger' : '' }}" for="odustali-{{ $grupaId }}-{{ $ponuda->id }}">Odustali</label>
                                    </div>
                                    @if($ponuda->odustali && $ponuda->odustali_komentar)
                                        <div class="small text-muted mt-1 analiza-status-comment">
                                            {{ $ponuda->odustali_komentar }}
                                            @if($ponuda->odustaliUser)
                                                <div class="mt-1">{{ $ponuda->odustaliUser->name }}@if($ponuda->odustali_at) · {{ $ponuda->odustali_at->format('d.m.Y H:i') }}@endif</div>
                                            @endif
                                        </div>
                                    @endif

                                    @php
                                        $isOdobrenaZaPoruceno = in_array(strtolower(trim((string) ($ponuda->finalna ?? ''))), ['da', 'yes', '1'], true)
                                            || ($ponuda->documents && $ponuda->documents->contains(fn ($d) => (bool) $d->approved));
                                        $canMarkPorucenoAnaliza = empty($ponuda->poruceno_at)
                                            && $isOdobrenaZaPoruceno
                                            && (
                                                (auth()->user() && $ponuda->userCanManageDocuments(auth()->user()))
                                                || (auth()->user() && auth()->user()->hasAnyRole(['admin', 'superadmin', 'nabavka']))
                                            );
                                    @endphp
                                    @if(!empty($ponuda->poruceno_at))
                                        <span class="badge bg-primary mt-2 d-inline-block" title="{{ $ponuda->poruceno_at->format('d.m.Y H:i') }}">Poručeno</span>
                                    @elseif($canMarkPorucenoAnaliza)
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary mt-2"
                                                data-bs-toggle="modal"
                                                data-bs-target="#porucenoAnalizaModal{{ $ponuda->id }}">
                                            Poručeno
                                        </button>
                                    @endif
                                </div>
                            </td>
                            <td>
                                @php
                                    $trenutniTipKat = 'rad';
                                    if ($ponuda->radimaterijal) {
                                        $trenutniTipKat = 'radimaterijal';
                                    } elseif ($ponuda->materijal) {
                                        $trenutniTipKat = 'materijal';
                                    }
                                    $hasKat = $ponuda->grupaRadova
                                        || $ponuda->vrstaRadova->isNotEmpty()
                                        || ($ponuda->pozicijaRadova && $ponuda->pozicijaRadova->isNotEmpty())
                                        || $ponuda->materijali->isNotEmpty();
                                    $buttonGrupe = ($ponuda->grupeRadova?->count()
                                        ? $ponuda->grupeRadova
                                        : ($ponuda->grupaRadova ? collect([$ponuda->grupaRadova]) : collect([])))
                                        ->map(function ($g) {
                                            return ['id' => $g->id, 'sifra' => $g->sifra, 'naziv' => $g->naziv];
                                        })
                                        ->values();
                                    $buttonVrste = $ponuda->vrstaRadova
                                        ->map(function ($v) {
                                            return [
                                                'id' => $v->id,
                                                'sifra' => $v->sifra,
                                                'naziv' => $v->naziv,
                                                'grupa_radova_id' => $v->grupa_radova_id,
                                            ];
                                        })
                                        ->values();
                                    $buttonPozicije = ($ponuda->pozicijaRadova ?? collect([]))
                                        ->map(function ($p) {
                                            return [
                                                'id' => $p->id,
                                                'sifra' => $p->sifra,
                                                'naziv' => $p->naziv,
                                                'vrsta_radova_id' => $p->vrsta_radova_id,
                                            ];
                                        })
                                        ->values();
                                    $buttonMaterijali = $ponuda->materijali
                                        ->map(function ($m) {
                                            return [
                                                'naziv' => $m->naziv,
                                                'plan_nabavka_id' => $m->plan_nabavka_id,
                                            ];
                                        })
                                        ->values();
                                @endphp
                                @if($hasKat)
                                <div class="small mb-1">
                                    @if($ponuda->grupaRadova)
                                    <span class="badge bg-secondary">{{ $ponuda->grupaRadova->sifra }} {{ $ponuda->grupaRadova->naziv }}</span>
                                    @endif
                                    @foreach($ponuda->vrstaRadova as $v)
                                    <span class="badge bg-info text-dark">{{ $v->sifra }} {{ $v->naziv }}</span>
                                    @endforeach
                                    @foreach($ponuda->pozicijaRadova ?? [] as $p)
                                    <span class="badge bg-warning text-dark">{{ $p->sifra }} {{ $p->naziv }}</span>
                                    @endforeach
                                    @foreach($ponuda->materijali as $mat)
                                    <span class="badge bg-primary">{{ $mat->naziv }}</span>
                                    @endforeach
                                </div>
                                @endif
                                <button type="button"
                                    class="btn btn-sm {{ $hasKat ? 'btn-outline-secondary' : 'btn-outline-dark' }} btn-edit-kategorije icon-btn"
                                    data-ponuda-id="{{ $ponuda->id }}"
                                    data-tip-angazovanja="{{ $trenutniTipKat }}"
                                    data-project-id="{{ $ponuda->project_id ?? ($tender->project?->id ?? '') }}"
                                    data-grupa-id="{{ $ponuda->grupa_radova_id ?? '' }}"
                                    data-grupe='@json($buttonGrupe)'
                                    data-vrste='@json($buttonVrste)'
                                    data-pozicije='@json($buttonPozicije)'
                                    data-materijali='@json($buttonMaterijali)'
                                    data-vrsta-ids="{{ $ponuda->vrstaRadova->pluck('id')->implode(',') }}"
                                    data-pozicija-ids="{{ $ponuda->pozicijaRadova ? $ponuda->pozicijaRadova->pluck('id')->implode(',') : '' }}">
                                    ✎
                                </button>
                            </td>
                            <td class="col-fajlovi">
                                @if($ponuda->documents->count())
                                @php
                                    $docCount = $ponuda->documents->count();
                                @endphp
                                @if($docCount > 1)
                                <div class="small text-muted mb-2">{{ $docCount }} dokumenta — saglasnost po fajlu</div>
                                @endif
                                <ul class="list-unstyled m-0 p-0 analiza-doc-list">
                                    @foreach($ponuda->documents as $doc)
                                    @php
                                        $canApproveDoc = \App\Support\PonudaOdobravanjeAccess::canApproveDokument(auth()->user(), $doc);
                                        $canDeleteDoc = $docCount > 1 && (
                                            $ponuda->userCanManageDocuments(auth()->user())
                                            || (int) ($doc->user_id ?? 0) === (int) auth()->id()
                                        );
                                        $docNameLower = strtolower((string) ($doc->filename ?? ''));
                                        $docIsInlinePreview = (bool) preg_match('/\.(pdf|png|jpe?g|webp|gif)$/i', $docNameLower);
                                        $docIsLocal = \App\Services\Ponude\LocalPonudaFileStore::isLocalId($doc->google_file_id);
                                        $docPreviewUrl = $doc->google_file_id
                                            ? (($docIsInlinePreview || $docIsLocal)
                                                ? url('/analiza-ponuda/anotacija/'.$doc->id.'/preview')
                                                : 'https://drive.google.com/file/d/'.$doc->google_file_id.'/view?usp=sharing')
                                            : '#';
                                        $obradaProject = $ponuda->project ?? ($predmerProject ?? null);
                                        $obradaUrl = $obradaProject
                                            ? route('plan.odobrena-ponuda.predmer-kategorije', [$obradaProject, $ponuda], false)
                                                .'?fragment=1&dokument='.$doc->id
                                                .'&return_url='.urlencode(request()->getRequestUri())
                                            : '';
                                    @endphp
                                    <li class="analiza-doc-card analiza-file-row">
                                        <div class="analiza-doc-head">
                                            <a href="{{ $docPreviewUrl }}"
                                               target="_blank" rel="noopener"
                                               class="analiza-doc-name"
                                               title="{{ $docIsInlinePreview ? 'Pregled u pregledaču' : 'Otvori na Drive-u' }}">
                                                <i class="bi {{ $docIsInlinePreview ? 'bi-file-earmark-pdf' : 'bi-file-earmark-text' }}"></i>
                                                <span>{{ $doc->filename }}</span>
                                            </a>
                                            <div class="analiza-doc-badges">
                                                @if($doc->hasOdbijena())
                                                <span class="badge bg-danger" title="{{ $ponuda->razlog_odbijanja }}">Odbijena</span>
                                                @elseif($docCount === 1 && $ponuda->ponuda_odbijena === 'da')
                                                <span class="badge bg-danger" title="{{ $ponuda->razlog_odbijanja }}">Odbijena</span>
                                                @endif
                                                @if($doc->approved)
                                                <span class="badge {{ $doc->odobrenaBadgeClass() }}">Odobrena</span>
                                                @endif
                                            </div>
                                        </div>
                                        @if($doc->approved && $doc->odobrioLabel())
                                        <div class="small text-muted analiza-doc-meta">
                                            Odobrio {{ $doc->odobrioLabel() }}@if($doc->odobreno_at) · {{ $doc->odobreno_at->format('d.m.Y H:i') }}@endif
                                        </div>
                                        @endif

                                        <div class="analiza-doc-flags">
                                            <div class="form-check mb-0">
                                                <input type="checkbox" class="form-check-input uracunato-checkbox"
                                                    name="uracunato_documents[]" value="{{ $doc->id }}"
                                                    {{ $doc->uracunato_u_izlaznu_ponudu ? 'checked' : '' }}
                                                    id="uracunato_{{ $doc->id }}">
                                                <label class="form-check-label" for="uracunato_{{ $doc->id }}">Uračunato</label>
                                            </div>
                                            <input type="hidden"
                                                name="odobrio_by[{{ $doc->id }}]"
                                                id="odobrio_by_{{ $doc->id }}"
                                                class="odobrio-by-input"
                                                value="{{ $doc->approved ? $doc->odobrioChoiceKey() : '' }}">
                                            <div class="form-check mb-0">
                                                <input type="checkbox" class="form-check-input odobrena-checkbox"
                                                    name="odobrena_documents[]" value="{{ $doc->id }}"
                                                    {{ $doc->approved ? 'checked' : '' }}
                                                    @disabled(! $canApproveDoc)
                                                    data-doc-id="{{ $doc->id }}"
                                                    data-doc-name="{{ $doc->filename }}"
                                                    data-was-approved="{{ $doc->approved ? '1' : '0' }}"
                                                    data-odobrio-id="{{ $doc->odobrioChoiceKey() }}"
                                                    title="{{ $canApproveDoc ? 'Odobri — izaberi ko odobrava' : 'Nemate pravo da menjate odobrenje ovog dokumenta' }}"
                                                    id="odobrena_{{ $doc->id }}">
                                                <label class="form-check-label {{ $canApproveDoc ? '' : 'text-muted' }}" for="odobrena_{{ $doc->id }}">Odobrena</label>
                                            </div>
                                        </div>

                                        <div class="analiza-doc-actions">
                                            @if($doc->saglasnost_google_file_id)
                                            <a href="{{ $doc->saglasnostOpenUrl() }}" target="_blank" class="btn btn-sm btn-outline-success" title="Otvori saglasnost">
                                                <i class="bi bi-check2-circle"></i> Saglasnost
                                            </a>
                                            @else
                                            <button type="button" class="btn btn-sm btn-outline-secondary btn-upload-saglasnost" data-doc-id="{{ $doc->id }}" data-doc-filename="{{ $doc->filename }}" title="Otpremi fajl saglasnosti za ovaj dokument">
                                                <i class="bi bi-upload"></i> Saglasnost
                                            </button>
                                            @endif
                                            @if(!empty($doc->revizija_google_file_id))
                                            <a href="{{ $doc->storedFileOpenUrl($doc->revizija_google_file_id, 'revizija') }}" target="_blank" class="btn btn-sm btn-outline-warning" title="Otvori reviziju">
                                                <i class="bi bi-arrow-repeat"></i> Revizija
                                            </a>
                                            @endif
                                            @if(!empty($doc->odbijena_google_file_id))
                                            <a href="{{ $doc->storedFileOpenUrl($doc->odbijena_google_file_id, 'odbijena') }}" target="_blank" class="btn btn-sm btn-outline-danger" title="Otvori anotiranu odbijenu ponudu">
                                                <i class="bi bi-x-circle"></i> Odbijena
                                            </a>
                                            @endif
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-primary btn-nastavi-obradu"
                                                    data-url="{{ $obradaUrl }}"
                                                    data-doc-name="{{ $doc->filename }}"
                                                    title="Poveži Excel pozicije ponude sa kategorijama radova">
                                                <i class="bi bi-diagram-3"></i> Obrada
                                            </button>
                                            @if(\App\Support\PonudaOdobravanjeAccess::canAnnotateDokument(auth()->user(), $doc))
                                            <button type="button"
                                                    class="btn btn-sm {{ $doc->hasSaglasnost() ? 'btn-outline-primary' : 'btn-outline-dark' }} btn-anotiraj-dokument"
                                                    data-doc-id="{{ $doc->id }}"
                                                    data-doc-filename="{{ $doc->filename }}"
                                                    data-has-saglasnost="{{ $doc->hasSaglasnost() ? '1' : '0' }}"
                                                    data-saglasnost-filename="{{ $doc->saglasnost_filename }}"
                                                    data-saglasnost-edit-url="{{ $doc->saglasnostEditUrl() }}"
                                                    title="{{ $doc->hasSaglasnost() ? 'Nastavi saglasnost (dualni potpis)' : 'PDF/slika: anotacija · Excel/tekst: kopija na Drive' }}">
                                                <i class="bi bi-pencil-square"></i> {{ $doc->hasSaglasnost() ? 'Nastavi' : 'Anotiraj' }}
                                            </button>
                                            @endif
                                            @if($canDeleteDoc)
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger btn-delete-dokument"
                                                    data-url="{{ route('ponude.dokumenti.delete', $doc) }}"
                                                    data-doc-name="{{ $doc->filename }}"
                                                    title="Obriši ovaj dokument; ostali fajlovi ponude ostaju">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                            @endif
                                        </div>
                                    </li>
                                    @endforeach
                                </ul>
                                @else
                                <span class="text-muted">Nema fajlova</span>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>{{-- /.analiza-table-scroll --}}

                <div class="analiza-table-footer px-3 py-3 d-flex flex-wrap align-items-center gap-3 justify-content-between">
                    <div>
                        @if($grupaId)
                        <button type="button" class="btn btn-sm btn-outline-dark" data-bs-toggle="modal" data-bs-target="#uploadAnalizaModal{{ $grupaId }}">
                            <i class="bi bi-upload me-1"></i>Upload analiza
                        </button>
                        @else
                        <span class="text-muted small">Upload analiza nedostupan (nema kategorije)</span>
                        @endif
                    </div>
                    @if($grupaAnaliza->isNotEmpty())
                    <div class="small">
                        <span class="text-muted me-1">Analiza:</span>
                        @foreach($grupaAnaliza as $analiza)
                            <a href="https://drive.google.com/file/d/{{ $analiza->google_file_id }}/view" target="_blank" class="me-2">{{ $analiza->filename }}</a>
                        @endforeach
                    </div>
                    @endif
                    <button type="submit" class="btn btn-sm btn-success ms-auto">
                        Sačuvaj odobrenu ponudu
                    </button>
                </div>
            </form>

            {{-- Stavke plana ugovaranja za ovu grupu --}}
            @if($grupaPlanItems->isNotEmpty())
            <div class="border-top px-3 py-2 bg-light">
                <h6 class="mb-2">Stavke plana ugovaranja ({{ $grupaPlanItems->count() }})</h6>
                <div class="accordion" id="planAccordion{{ $grupaId }}">
                    @foreach($grupaPlanItems as $idx => $planItem)
                    @php
                        $dinamikePoslednja = $planItem->dinamike
                            ? $planItem->dinamike->where('verzija_br', $planItem->verzija_dinamike_br)
                            : collect();
                        $hasDinamike = $dinamikePoslednja->isNotEmpty();
                        $statusBadge = match($planItem->status) {
                            'u_toku_ugovaranja' => 'bg-primary',
                            'ugovoreno' => 'bg-success',
                            default => 'bg-secondary',
                        };
                        $statusLabel = match($planItem->status) {
                            'u_toku_ugovaranja' => 'U toku ugovaranja',
                            'ugovoreno' => 'Ugovoreno',
                            'nije_ugovoreno' => 'Nije ugovoreno',
                            default => $planItem->status ?? 'nepoznat',
                        };
                    @endphp
                    <div class="accordion-item">
                        <h2 class="accordion-header" id="planHead{{ $grupaId }}_{{ $planItem->id }}">
                            <button class="accordion-button {{ $idx > 0 ? 'collapsed' : '' }} py-2 small" type="button"
                                data-bs-toggle="collapse" data-bs-target="#planBody{{ $grupaId }}_{{ $planItem->id }}"
                                aria-expanded="{{ $idx === 0 ? 'true' : 'false' }}">
                                <span class="me-2 badge {{ $statusBadge }}">{{ $statusLabel }}</span>
                                {{ $planItem->sifra_ugovaranja }}
                                @if($planItem->kooperant) &mdash; <strong>{{ $planItem->kooperant }}</strong> @endif
                                @if($planItem->opis) &mdash; {{ \Illuminate\Support\Str::limit($planItem->opis, 60) }} @endif
                                @if($planItem->vrednost_radova) | {{ number_format($planItem->vrednost_radova, 2, ',', '.') }} @endif
                                @if(!$hasDinamike)
                                <span class="ms-2 badge bg-warning text-dark">Nema stavki u dinamickom planu</span>
                                @endif
                            </button>
                        </h2>
                        <div id="planBody{{ $grupaId }}_{{ $planItem->id }}" class="accordion-collapse collapse {{ $idx === 0 ? 'show' : '' }}"
                            data-bs-parent="#planAccordion{{ $grupaId }}">
                            <div class="accordion-body small p-2">
                                <div class="row mb-2">
                                    <div class="col-md-4">
                                        <strong>Grupa:</strong>
                                        {{ $planItem->grupaRadova?->sifra }} {{ $planItem->grupaRadova?->naziv ?? '-' }}
                                    </div>
                                    <div class="col-md-4">
                                        <strong>Vrsta:</strong>
                                        {{ $planItem->vrstaRadova?->sifra }} {{ $planItem->vrstaRadova?->naziv ?? '-' }}
                                    </div>
                                    <div class="col-md-4">
                                        <strong>Pozicija:</strong>
                                        {{ $planItem->pozicijaRadova?->sifra }} {{ $planItem->pozicijaRadova?->naziv ?? '-' }}
                                    </div>
                                </div>

                                @if($hasDinamike)
                                <div class="table-responsive">
                                <table class="table table-sm table-bordered mb-0 mt-1">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Sifra</th>
                                            <th>Opis</th>
                                            <th>Podpozicija</th>
                                            <th>Pocetak</th>
                                            <th>Kraj</th>
                                            <th>Vrednost</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($dinamikePoslednja as $din)
                                        <tr>
                                            <td>{{ $din->sifra ?? $din->sifra_ugovaranja ?? '-' }}</td>
                                            <td>
                                                <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $din, 'compact' => true])</div>
                                                {{ \Illuminate\Support\Str::limit($din->opis_radova, 50) }}
                                            </td>
                                            <td>
                                                @if($din->podpozicijaRadova)
                                                {{ $din->podpozicijaRadova->sifra }} {{ $din->podpozicijaRadova->naziv }}
                                                @else
                                                -
                                                @endif
                                            </td>
                                            <td>{{ $din->pocetak_ir ? $din->pocetak_ir->format('d.m.Y') : '-' }}</td>
                                            <td>{{ $din->kraj_ir ? $din->kraj_ir->format('d.m.Y') : '-' }}</td>
                                            <td>{{ $din->planirana_vrednost_radova ? number_format($din->planirana_vrednost_radova, 2, ',', '.') : '-' }}</td>
                                            <td>
                                                <span class="badge {{ $din->status_aktivnosti === 'aktivan' ? 'bg-success' : 'bg-secondary' }}">
                                                    {{ $din->status_aktivnosti ?? '-' }}
                                                </span>
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                                </div>
                                @else
                                <div class="alert alert-warning mb-0 py-2">
                                    Nema stavki u dinamickom planu za ovu stavku ugovaranja.
                                </div>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>
    </div>

    <!-- Modal za upload analiza za ovu grupu -->
    @if($grupaId)
    <div class="modal fade" id="uploadAnalizaModal{{ $grupaId }}" tabindex="-1" aria-labelledby="uploadAnalizaLabel{{ $grupaId }}" aria-hidden="true">
        <div class="modal-dialog">
            <form action="{{ route('analiza.upload', [$tender->id, $grupaId]) }}" method="POST" enctype="multipart/form-data" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="uploadAnalizaLabel{{ $grupaId }}">Upload analiza fajlova</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Izaberi fajlove</label>
                        <input type="file" name="analiza_files[]" multiple class="form-control">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-success btn-sm">Upload</button>
                    <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkazi</button>
                </div>
            </form>
        </div>
    </div>
    @endif

    <!-- Modal: Upload saglasnosti -->
    <div class="modal fade" id="uploadSaglasnostModal" tabindex="-1" aria-labelledby="uploadSaglasnostLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form id="formUploadSaglasnost" action="" method="POST" enctype="multipart/form-data" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="uploadSaglasnostLabel">Upload saglasnosti</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2" id="saglasnostDocLabel">&mdash;</p>
                    <div class="mb-3">
                        <label class="form-label">Fajl saglasnosti</label>
                        <input type="file" name="saglasnost_file" class="form-control" required accept=".pdf,.doc,.docx,.xls,.xlsx,image/*">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkazi</button>
                    <button type="submit" class="btn btn-success">Upload</button>
                </div>
            </form>
        </div>
    </div>

    @endforeach
    @endif

</div>

<!-- Modal: Dodaj ponudu na listu -->
<div class="modal fade" id="dodajPonuduModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('analiza.dodaj-ponudu', $tender->id) }}" enctype="multipart/form-data" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Dodaj ponudu na listu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Grupa radova <span class="text-danger">*</span></label>
                    <select name="grupa_radova_id" class="form-select" required>
                        <option value="">-- Izaberi grupu radova --</option>
                        @foreach($grupeRadova as $g)
                        <option value="{{ $g->id }}">{{ $g->sifra }} - {{ $g->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Ponudjac</label>
                    <input type="text" name="naziv_ponudjaca" class="form-control ponudjacSearch" placeholder="Unesi ime ponudjaca" autocomplete="off">
                    <input type="hidden" name="poslovni_partner_id" id="dodajPartnerId">
                </div>
                <div class="mb-3">
                    <label class="form-label">Vrednost ponude</label>
                    <input type="text" inputmode="decimal" name="vrednost_radova" class="form-control" placeholder="npr. 1.500.000,00">
                </div>
                <div class="mb-3">
                    <label class="form-label">Valuta</label>
                    <select name="valuta_placanja" class="form-select">
                        <option value="RSD">RSD</option>
                        <option value="EUR">EUR</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Tip angažovanja</label>
                    <select name="tip_angazovanja" class="form-select">
                        <option value="rad">Rad</option>
                        <option value="materijal">Materijal</option>
                        <option value="radimaterijal">Rad i Materijal</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Dokument ponude</label>
                    <input type="file" name="dokument_ponude" class="form-control" accept=".pdf,.doc,.docx,.xls,.xlsx">
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-success btn-sm">Dodaj</button>
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkazi</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Dodaj / Izmeni kategorije radova -->
<div class="modal fade" id="editKategorijeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="formEditKategorije" method="POST" action="" class="modal-content">
            @csrf
            <input type="hidden" name="ponuda_id" id="katPonudaId">
            <div class="modal-header">
                <h5 class="modal-title" id="katModalTitle">Kategorije radova</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="katRadoviBlock">
                    <div class="mb-3">
                        <label class="form-label">Grupa radova</label>
                        <input type="hidden" name="grupa_radova_id" id="katPrimaryGrupaId">
                        <input type="text" id="katGrupaSearch" class="form-control" autocomplete="off" placeholder="Pretraži grupu radova">
                        <ul id="katGrupaResults" class="list-group position-absolute mt-1 w-100" style="z-index: 1056;"></ul>
                        <div id="katSelectedGrupe" class="mt-2 d-flex flex-wrap gap-2"></div>
                        <div id="katGrupeHiddenWrapper"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Vrste radova</label>
                        <input type="text" id="katVrstaSearch" class="form-control" autocomplete="off" placeholder="Pretraži vrstu radova" disabled>
                        <ul id="katVrstaResults" class="list-group position-absolute mt-1 w-100" style="z-index: 1056;"></ul>
                        <div id="katSelectedVrste" class="mt-2 d-flex flex-wrap gap-2"></div>
                        <div id="katVrsteHiddenWrapper"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Pozicije radova</label>
                        <input type="text" id="katPozicijaSearch" class="form-control" autocomplete="off" placeholder="Pretraži poziciju radova" disabled>
                        <ul id="katPozicijaResults" class="list-group position-absolute mt-1 w-100" style="z-index: 1056;"></ul>
                        <div id="katSelectedPozicije" class="mt-2 d-flex flex-wrap gap-2"></div>
                        <div id="katPozicijeHiddenWrapper"></div>
                    </div>
                </div>
                <div id="katMaterijaliBlock" class="d-none" data-project-id="">
                    <div class="mb-3 position-relative">
                        <label for="katMaterijalSearch" class="form-label">Materijal (pretraga po nazivu)</label>
                        <input type="text" id="katMaterijalSearch" class="form-control" placeholder="Unesite naziv materijala..." autocomplete="off">
                        <ul id="katMaterijalResults" class="list-group position-absolute mt-1 w-100" style="z-index: 1056; max-height: 260px; overflow-y: auto;"></ul>
                        <div class="form-text">Pretraga po planu nabavke projekta i ranije unetim materijalima. Enter dodaje slobodan naziv.</div>
                        <div id="katSelectedMaterijali" class="mt-2 d-flex flex-wrap gap-2"></div>
                        <div id="katMaterijaliHiddenWrapper"></div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-success btn-sm">Sacuvaj</button>
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkazi</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Izmeni vrednost radova -->
<div class="modal fade" id="editVrednostModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="formEditVrednost" method="POST" action="" class="modal-content">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title">Izmeni vrednost radova</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label for="editVrednostInput" class="form-label">Vrednost radova</label>
                    <input type="text" inputmode="decimal" name="vrednost_radova" id="editVrednostInput" class="form-control" placeholder="npr. 1.500.000,00">
                    <div class="form-text">Možeš uneti i format sa zarezom (npr. 1.250.000,00).</div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="submit" class="btn btn-success btn-sm">Sačuvaj</button>
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkaži</button>
            </div>
        </form>
    </div>
</div>

<style>
    .lg-container { overflow-x: clip; max-width: 100%; }
    .uracunato-checkbox, .odobrena-checkbox { accent-color: #0dcaf0; border: 1px solid grey; }
    .odobrena-checkbox:checked { accent-color: #198754; }
    .revidovanje-checkbox { accent-color: #fd7e14; border: 1px solid grey; }
    .accordion-button:not(.collapsed) { background-color: #e9ecef; color: #000; }
    .accordion-button { font-size: 0.85rem; }
    .analiza-ponuda-table .vrednost-col { width: 120px; white-space: nowrap; }
    .analiza-ponuda-table .icon-btn { padding: 2px 6px; line-height: 1.1; font-size: 12px; }

    .analiza-table-scroll {
        width: 100%;
        max-width: 100%;
        overflow-x: auto;
        overflow-y: visible;
        -webkit-overflow-scrolling: touch;
        overscroll-behavior-x: contain;
    }
    .analiza-table-scroll::-webkit-scrollbar { height: 8px; }
    .analiza-table-scroll::-webkit-scrollbar-thumb {
        background: #adb5bd;
        border-radius: 4px;
    }
    .analiza-ponuda-table {
        min-width: 1080px;
        width: 100%;
        margin-bottom: 0;
        table-layout: auto;
    }
    .analiza-ponuda-table thead th {
        font-size: .72rem;
        text-transform: uppercase;
        letter-spacing: .03em;
        color: #4a5d6e;
        white-space: nowrap;
        background: #eef2f5;
        padding: .65rem .6rem;
        vertical-align: middle;
        border-bottom-width: 1px;
    }
    .analiza-ponuda-table td {
        font-size: 0.82rem;
        vertical-align: top;
        padding: .7rem .6rem;
        border-color: #e4eaef;
    }
    .analiza-ponuda-table .col-ponudjac {
        min-width: 130px;
        max-width: 180px;
        word-break: break-word;
    }
    .analiza-ponuda-table .col-datum { min-width: 88px; white-space: nowrap; }
    .analiza-ponuda-table .col-tip { min-width: 148px; }
    .analiza-ponuda-table .col-revidovanje { min-width: 132px; width: 132px; }
    .analiza-ponuda-table .kategorije-radova-col {
        min-width: 160px;
        max-width: 220px;
        overflow-wrap: anywhere;
    }
    .analiza-ponuda-table .col-fajlovi {
        min-width: 420px;
        width: 42%;
    }
    .tip-angazovanja-select { min-width: 110px; max-width: 160px; }

    .analiza-status-stack .form-switch { padding-left: 2.4rem; min-height: 1.4rem; }
    .analiza-status-comment {
        white-space: pre-wrap;
        font-size: .75rem;
        line-height: 1.35;
    }

    .analiza-doc-card {
        border: 1px solid #dce5ec;
        border-radius: 8px;
        background: #f7fafc;
        padding: .55rem .65rem .6rem;
        margin-bottom: .5rem;
    }
    .analiza-doc-card:last-child { margin-bottom: 0; }
    .analiza-doc-head {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        gap: .5rem;
        margin-bottom: .2rem;
    }
    .analiza-doc-name {
        display: flex;
        align-items: flex-start;
        gap: .35rem;
        min-width: 0;
        font-weight: 600;
        color: #1d3550;
        text-decoration: none;
        line-height: 1.3;
    }
    .analiza-doc-name:hover { text-decoration: underline; }
    .analiza-doc-name i { margin-top: .15rem; flex-shrink: 0; }
    .analiza-doc-name span { overflow-wrap: anywhere; }
    .analiza-doc-badges { display: flex; flex-wrap: wrap; gap: .25rem; flex-shrink: 0; }
    .analiza-doc-meta { margin-bottom: .35rem; }
    .analiza-doc-flags {
        display: flex;
        flex-wrap: wrap;
        gap: .15rem 1rem;
        margin: .35rem 0 .45rem;
    }
    .analiza-doc-flags .form-check-label { font-size: .75rem; }
    .analiza-doc-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .3rem;
    }
    .analiza-doc-actions .btn {
        font-size: .72rem;
        padding: .18rem .48rem;
        line-height: 1.3;
        white-space: nowrap;
    }
    .analiza-table-footer {
        border-top: 1px solid #e4eaef;
        background: #fbfcfd;
    }

    @media (max-width: 767.98px) {
        .card-header { font-size: 0.9rem; }
        .analiza-ponuda-table { min-width: 920px; }
        .analiza-ponuda-table td { font-size: 0.78rem; padding: 0.45rem; }
        .analiza-table-scroll {
            background:
                linear-gradient(90deg, #fff 30%, rgba(255,255,255,0)),
                linear-gradient(90deg, rgba(255,255,255,0), #fff 70%) 100% 0,
                radial-gradient(farthest-side at 0 50%, rgba(0,0,0,.15), transparent),
                radial-gradient(farthest-side at 100% 50%, rgba(0,0,0,.15), transparent) 100% 0;
            background-repeat: no-repeat;
            background-size: 40px 100%, 40px 100%, 14px 100%, 14px 100%;
            background-attachment: local, local, scroll, scroll;
        }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var uploadUrl = '{{ url("analiza-ponuda/saglasnost") }}';
    var tipBaseUrl = '{{ url("ponude") }}';
    var revidBaseUrl = '{{ url("analiza-ponuda/revidovanje") }}';
    var csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    document.querySelectorAll('.btn-save-tip-angazovanja').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var ponudaId = this.getAttribute('data-ponuda-id');
            var select = document.querySelector('.tip-angazovanja-select[data-ponuda-id="' + ponudaId + '"]');
            var tip = select ? select.value : null;
            if (!tip) return;

            var fd = new FormData();
            fd.append('_token', document.querySelector('meta[name="csrf-token"]').getAttribute('content'));
            fd.append('tip_angazovanja', tip);

            fetch(tipBaseUrl + '/' + ponudaId + '/tip-angazovanja', {
                method: 'POST',
                body: fd,
                credentials: 'same-origin'
            }).then(function(r) {
                if (!r.ok) throw new Error('Greška pri snimanju');
                window.location.reload();
            }).catch(function() {
                alert('Nije uspelo čuvanje tipa angažovanja.');
            });
        });
    });

    // Odobrenje ponude — popup ko odobrava (pre automatske obrade ugovaranja)
    var odobriModalEl = document.getElementById('odobriPonuduModal');
    var odobriModal = odobriModalEl ? new bootstrap.Modal(odobriModalEl) : null;
    var odobriActive = { checkbox: null, docId: null };

    function setOdobrioHidden(docId, userId) {
        var inp = document.getElementById('odobrio_by_' + docId);
        if (inp) inp.value = userId ? String(userId) : '';
    }

    document.querySelectorAll('.odobrena-checkbox').forEach(function(cb) {
        cb.addEventListener('change', function() {
            var docId = this.getAttribute('data-doc-id');
            var docName = this.getAttribute('data-doc-name') || ('#' + docId);

            if (!this.checked) {
                setOdobrioHidden(docId, '');
                return;
            }

            // Već odobreno sa poznatim odobravaocem — zadrži, ne traži ponovo
            var existing = (document.getElementById('odobrio_by_' + docId) || {}).value || '';
            var wasApproved = this.getAttribute('data-was-approved') === '1';
            if (wasApproved && existing) {
                return;
            }

            if (!odobriModal) {
                alert('Modal za odobravanje nije dostupan.');
                this.checked = false;
                return;
            }

            // Privremeno ostavi checked dok potvrdi; otkaz → uncheck
            odobriActive.checkbox = this;
            odobriActive.docId = docId;
            var label = document.getElementById('odobriPonuduDocLabel');
            if (label) label.textContent = 'Dokument: ' + docName;
            var sel = document.getElementById('odobriPonuduUserSelect');
            if (sel) {
                var preselect = this.getAttribute('data-odobrio-id') || sel.value || '';
                if (preselect) sel.value = preselect;
            }
            odobriModal.show();
        });
    });

    var odobriConfirm = document.getElementById('odobriPonuduConfirmBtn');
    if (odobriConfirm) {
        odobriConfirm.addEventListener('click', function() {
            var sel = document.getElementById('odobriPonuduUserSelect');
            var userId = sel ? String(sel.value || '') : '';
            if (!userId) {
                alert('Izaberi ko treba da odobri ponudu.');
                return;
            }
            if (odobriActive.docId) {
                setOdobrioHidden(odobriActive.docId, userId);
            }
            if (odobriActive.checkbox) {
                odobriActive.checkbox.checked = true;
                odobriActive.checkbox.setAttribute('data-was-approved', '0');
            }
            if (odobriModal) odobriModal.hide();
            odobriActive = { checkbox: null, docId: null };
        });
    }

    if (odobriModalEl) {
        odobriModalEl.addEventListener('hidden.bs.modal', function() {
            // Ako zatvoreno bez potvrde (nema odobravaoca u hidden) → skini checkbox
            if (odobriActive.checkbox && odobriActive.docId) {
                var inp = document.getElementById('odobrio_by_' + odobriActive.docId);
                if (!inp || !inp.value) {
                    odobriActive.checkbox.checked = false;
                }
            }
            odobriActive = { checkbox: null, docId: null };
        });
    }

    // Revidovanje (vraćeno na reviziju)
    var revidModalEl = document.getElementById('revidovanjeCommentModal');
    var revidModal = revidModalEl ? new bootstrap.Modal(revidModalEl) : null;
    var revidActive = { checkbox: null, ponudaId: null, mode: 'new' };

    function postRevidovanje(ponudaId, checked, comment, cb) {
        var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        var fd = new FormData();
        fd.append('_token', token);
        fd.append('revidovanje', checked ? '1' : '0');
        if (comment) fd.append('comment', comment);
        fetch(revidBaseUrl + '/' + ponudaId, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token
            },
            body: fd
        }).then(function(r) {
            return r.text().then(function(text) {
                var j = {};
                try { j = text ? JSON.parse(text) : {}; } catch (e) { j = {}; }
                return { ok: r.ok, json: j, status: r.status };
            });
        }).then(function(out) {
            if (!out.ok || !out.json || !out.json.success) {
                var msg = (out.json && (out.json.error || out.json.message)) ? (out.json.error || out.json.message) : '';
                if (!msg && out.status === 419) msg = 'Sesija je istekla. Osveži stranicu.';
                alert(msg || 'Greška pri čuvanju revidovanja.');
                if (cb) cb.checked = !checked;
                return;
            }
            window.location.reload();
        }).catch(function() {
            alert('Greška pri mreži.');
            if (cb) cb.checked = !checked;
        });
    }

    document.querySelectorAll('.revidovanje-checkbox').forEach(function(cb) {
        cb.addEventListener('click', function(e) { e.stopPropagation(); });
        cb.addEventListener('change', function(e) {
            e.stopPropagation();
            var ponudaId = this.getAttribute('data-ponuda-id');
            var checked = this.checked;

            // Uncheck = snimi bez komentara i obriši metapodatke
            if (!checked) {
                postRevidovanje(ponudaId, false, null, cb);
                return;
            }

            // Check = obavezan komentar (modal)
            if (!revidModal) {
                alert('Modal nije dostupan.');
                cb.checked = false;
                return;
            }

            revidActive.checkbox = cb;
            revidActive.ponudaId = ponudaId;
            revidActive.mode = 'new';
            var ta = document.getElementById('revidovanjeCommentInput');
            if (ta) ta.value = '';
            var title = document.getElementById('revidovanjeCommentModalTitle');
            if (title) title.textContent = 'Vraćeno na reviziju — komentar';
            var saveLabel = document.getElementById('revidovanjeCommentSave');
            if (saveLabel) saveLabel.textContent = 'Sačuvaj';
            revidModal.show();
        });
    });

    document.querySelectorAll('.btn-edit-revidovanje-comment').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (!revidModal) {
                alert('Modal nije dostupan.');
                return;
            }
            var ponudaId = this.getAttribute('data-ponuda-id');
            var existing = this.getAttribute('data-revidovanje-comment') || '';
            var cb = document.querySelector('.revidovanje-checkbox[data-ponuda-id="' + ponudaId + '"]');
            revidActive.checkbox = cb;
            revidActive.ponudaId = ponudaId;
            revidActive.mode = 'edit';
            var ta = document.getElementById('revidovanjeCommentInput');
            if (ta) ta.value = existing;
            var title = document.getElementById('revidovanjeCommentModalTitle');
            if (title) title.textContent = 'Izmeni komentar — vraćeno na reviziju';
            var saveLabel = document.getElementById('revidovanjeCommentSave');
            if (saveLabel) saveLabel.textContent = 'Sačuvaj izmenu';
            revidModal.show();
        });
    });

    var revidSaveBtn = document.getElementById('revidovanjeCommentSave');
    revidSaveBtn && revidSaveBtn.addEventListener('click', function() {
        var ta = document.getElementById('revidovanjeCommentInput');
        var comment = ta ? String(ta.value || '').trim() : '';
        if (!comment) {
            alert('Unesite komentar.');
            return;
        }
        if (!revidActive.checkbox || !revidActive.ponudaId) return;
        revidModal.hide();
        postRevidovanje(revidActive.ponudaId, true, comment, revidActive.checkbox);
    });

    revidModalEl && revidModalEl.addEventListener('hidden.bs.modal', function() {
        // Ako zatvori modal bez čuvanja — vrati checkbox na false
        if (revidActive.mode === 'new' && revidActive.checkbox && revidActive.checkbox.checked) {
            var ta = document.getElementById('revidovanjeCommentInput');
            var comment = ta ? String(ta.value || '').trim() : '';
            if (!comment) {
                revidActive.checkbox.checked = false;
            }
        }
        revidActive.checkbox = null;
        revidActive.ponudaId = null;
        revidActive.mode = 'new';
    });

    document.querySelectorAll('.btn-delete-dokument').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var url = this.getAttribute('data-url');
            var name = this.getAttribute('data-doc-name') || 'dokument';
            if (!url) return;
            if (!confirm('Obrisati dokument „' + name + '”? Ostali dokumenti ove ponude ostaju, svaki sa svojom saglasnošću.')) {
                return;
            }
            var fd = new FormData();
            fd.append('_token', csrfToken);
            fetch(url, {
                method: 'POST',
                body: fd,
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json, text/html' }
            }).then(function(r) {
                if (!r.ok) throw new Error('Greška pri brisanju');
                window.location.reload();
            }).catch(function() {
                alert('Brisanje dokumenta nije uspelo.');
            });
        });
    });

    document.querySelectorAll('.btn-upload-saglasnost').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var docId = this.getAttribute('data-doc-id');
            var label = this.getAttribute('data-doc-filename') || 'Dokument #' + docId;
            var form = document.getElementById('formUploadSaglasnost');
            form.action = uploadUrl + '/' + docId;
            document.getElementById('saglasnostDocLabel').textContent = 'Dokument: ' + label;
            var modal = new bootstrap.Modal(document.getElementById('uploadSaglasnostModal'));
            modal.show();
        });
    });

    // Localized number formatting ('.' thousands, ',' decimals) for inputs
    function parseLocalizedToPlain(val) {
        if (val === null || val === undefined) return '';
        val = String(val).trim();
        if (!val) return '';
        // Remove non-breaking spaces
        val = val.replace(/\u00A0/g, ' ');
        // Remove thousands separators and convert decimal comma to dot
        val = val.replace(/\./g, '').replace(/ /g, '').replace(/,/g, '.');
        // Keep digits, dot and minus
        val = val.replace(/[^0-9\.\-]/g, '');
        return val;
    }
    function formatPlainToLocalized(val) {
        if (val === null || val === undefined || val === '') return '';
        var n = Number(parseLocalizedToPlain(val));
        if (isNaN(n)) return String(val);
        return n.toLocaleString('de-DE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Izmena vrednosti radova
    var vrednostBaseUrl = '{{ url("ponude") }}';
    document.querySelectorAll('.btn-edit-vrednost').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            var ponudaId = this.getAttribute('data-ponuda-id');
            var vrednost = this.getAttribute('data-vrednost') || '';

            var form = document.getElementById('formEditVrednost');
            form.action = vrednostBaseUrl + '/' + ponudaId + '/vrednost';
            var input = document.getElementById('editVrednostInput');
            input.value = vrednost;
            if (input.value && input.value !== '') input.value = formatPlainToLocalized(input.value);

            var modal = new bootstrap.Modal(document.getElementById('editVrednostModal'));
            modal.show();
        });
    });

    // Apply localized-number behavior for vrednost input
    var vredInput = document.getElementById('editVrednostInput');
    if (vredInput) {
        vredInput.classList.add('localized-number');
        vredInput.addEventListener('focus', function() {
            this.value = parseLocalizedToPlain(this.value);
        });
        vredInput.addEventListener('blur', function() {
            this.value = formatPlainToLocalized(this.value);
        });
    }

    // Više odobrenih ponuda u istoj grupi je dozvoljeno (checkbox, ne radio).
    // (ranije: single-select ponašanje kao radio)

    var katBaseUrl = '{{ url("analiza-ponuda/update-kategorije") }}';
    var katMaterijalSearchUrl = @json(route('ajax.search-materijal'));

    document.querySelectorAll('.btn-edit-kategorije').forEach(function(btn) {
        btn.addEventListener('click', function(e) {
            e.preventDefault();
            var ponudaId = this.getAttribute('data-ponuda-id');
            var tip = this.getAttribute('data-tip-angazovanja') || 'rad';
            var grupe = [];
            var vrste = [];
            var pozicije = [];
            var materijali = [];
            try { grupe = JSON.parse(this.getAttribute('data-grupe') || '[]'); } catch(err) { grupe = []; }
            try { vrste = JSON.parse(this.getAttribute('data-vrste') || '[]'); } catch(err) { vrste = []; }
            try { pozicije = JSON.parse(this.getAttribute('data-pozicije') || '[]'); } catch(err) { pozicije = []; }
            try { materijali = JSON.parse(this.getAttribute('data-materijali') || '[]'); } catch(err) { materijali = []; }
            var hasKat = (grupe && grupe.length) || (vrste && vrste.length) || (pozicije && pozicije.length) || (materijali && materijali.length);

            katCurrentTip = tip;
            document.getElementById('katPonudaId').value = ponudaId;
            document.getElementById('formEditKategorije').action = katBaseUrl + '/' + ponudaId;
            document.getElementById('katMaterijaliBlock').dataset.projectId = this.getAttribute('data-project-id') || '';

            if (tip === 'materijal') {
                katState.selectedGrupe = [];
                katState.selectedVrste = [];
                katState.selectedPozicije = [];
                katState.selectedMaterijali = (materijali || []).map(function(m) {
                    return { naziv: m.naziv || '', plan_nabavka_id: m.plan_nabavka_id || null };
                });
            } else if (tip === 'rad') {
                katState.selectedMaterijali = [];
                katState.selectedGrupe = (grupe || []).map(function(g) { return { id: String(g.id), label: ((g.sifra ? (g.sifra + ' - ') : '') + g.naziv) }; });
                katState.selectedVrste = (vrste || []).map(function(v) { return { id: String(v.id), label: ((v.sifra ? (v.sifra + ' - ') : '') + v.naziv), grupaId: v.grupa_radova_id ? String(v.grupa_radova_id) : null }; });
                katState.selectedPozicije = (pozicije || []).map(function(p) { return { id: String(p.id), label: ((p.sifra ? (p.sifra + ' - ') : '') + p.naziv), vrstaId: p.vrsta_radova_id ? String(p.vrsta_radova_id) : null }; });
            } else {
                katState.selectedGrupe = (grupe || []).map(function(g) { return { id: String(g.id), label: ((g.sifra ? (g.sifra + ' - ') : '') + g.naziv) }; });
                katState.selectedVrste = (vrste || []).map(function(v) { return { id: String(v.id), label: ((v.sifra ? (v.sifra + ' - ') : '') + v.naziv), grupaId: v.grupa_radova_id ? String(v.grupa_radova_id) : null }; });
                katState.selectedPozicije = (pozicije || []).map(function(p) { return { id: String(p.id), label: ((p.sifra ? (p.sifra + ' - ') : '') + p.naziv), vrstaId: p.vrsta_radova_id ? String(p.vrsta_radova_id) : null }; });
                katState.selectedMaterijali = (materijali || []).map(function(m) {
                    return { naziv: m.naziv || '', plan_nabavka_id: m.plan_nabavka_id || null };
                });
            }

            katSyncTipBlocks(tip);
            katRenderAll();
            katRenderMaterijali();

            var title = hasKat ? 'Izmeni kategorije' : 'Dodaj kategorije';
            if (tip === 'materijal') title += ' — materijal';
            else if (tip === 'radimaterijal') title += ' — rad i materijal';
            document.getElementById('katModalTitle').textContent = title;

            var modal = new bootstrap.Modal(document.getElementById('editKategorijeModal'));
            modal.show();
        });
    });

    // ===== Kategorije modal state + autocomplete (multi grupa / multi vrste / multi pozicije / materijali) =====
    var katCurrentTip = 'rad';
    var katState = {
        selectedGrupe: [],
        selectedVrste: [],
        selectedPozicije: [],
        selectedMaterijali: []
    };

    var katPrimaryGrupaId = document.getElementById('katPrimaryGrupaId');
    var katGrupaSearch = document.getElementById('katGrupaSearch');
    var katGrupaResults = document.getElementById('katGrupaResults');
    var katSelectedGrupe = document.getElementById('katSelectedGrupe');
    var katGrupeHiddenWrapper = document.getElementById('katGrupeHiddenWrapper');

    var katVrstaSearch = document.getElementById('katVrstaSearch');
    var katVrstaResults = document.getElementById('katVrstaResults');
    var katSelectedVrste = document.getElementById('katSelectedVrste');
    var katVrsteHiddenWrapper = document.getElementById('katVrsteHiddenWrapper');

    var katPozSearch = document.getElementById('katPozicijaSearch');
    var katPozResults = document.getElementById('katPozicijaResults');
    var katSelectedPoz = document.getElementById('katSelectedPozicije');
    var katPozHiddenWrapper = document.getElementById('katPozicijeHiddenWrapper');

    var katMaterijaliBlock = document.getElementById('katMaterijaliBlock');
    var katMaterijalSearch = document.getElementById('katMaterijalSearch');
    var katMaterijalResults = document.getElementById('katMaterijalResults');
    var katSelectedMaterijali = document.getElementById('katSelectedMaterijali');
    var katMaterijaliHiddenWrapper = document.getElementById('katMaterijaliHiddenWrapper');
    var katRadoviBlock = document.getElementById('katRadoviBlock');

    var tKatGrupa = null, tKatVrsta = null, tKatPoz = null, tKatMaterijal = null;

    function katSyncTipBlocks(tip) {
        var showRadovi = tip === 'rad' || tip === 'radimaterijal';
        var showMaterijali = tip === 'materijal' || tip === 'radimaterijal';
        if (katRadoviBlock) katRadoviBlock.classList.toggle('d-none', !showRadovi);
        if (katMaterijaliBlock) katMaterijaliBlock.classList.toggle('d-none', !showMaterijali);
    }

    function katRenderMaterijali() {
        if (!katSelectedMaterijali || !katMaterijaliHiddenWrapper) return;

        katSelectedMaterijali.innerHTML = '';
        katState.selectedMaterijali.forEach(function(item) {
            var tag = document.createElement('span');
            tag.className = 'badge bg-primary d-inline-flex align-items-center gap-2';
            tag.style.padding = '0.6em 0.75em';
            var label = document.createElement('span');
            label.textContent = item.naziv;
            tag.appendChild(label);
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'btn-close btn-close-white btn-sm';
            btn.addEventListener('click', function() {
                katState.selectedMaterijali = katState.selectedMaterijali.filter(function(x) {
                    return x.naziv !== item.naziv;
                });
                katRenderMaterijali();
            });
            tag.appendChild(btn);
            katSelectedMaterijali.appendChild(tag);
        });

        katMaterijaliHiddenWrapper.innerHTML = '';
        katState.selectedMaterijali.forEach(function(item) {
            var nameInput = document.createElement('input');
            nameInput.type = 'hidden';
            nameInput.name = 'materijali_nazivi[]';
            nameInput.value = item.naziv;
            katMaterijaliHiddenWrapper.appendChild(nameInput);

            var planInput = document.createElement('input');
            planInput.type = 'hidden';
            planInput.name = 'materijali_plan_nabavka_id[]';
            planInput.value = item.plan_nabavka_id ? String(item.plan_nabavka_id) : '';
            katMaterijaliHiddenWrapper.appendChild(planInput);
        });
    }

    function katAddMaterijal(item) {
        var naziv = (item.naziv || '').trim();
        if (!naziv) return;
        if (katState.selectedMaterijali.some(function(s) { return s.naziv.toLowerCase() === naziv.toLowerCase(); })) return;

        katState.selectedMaterijali.push({
            naziv: naziv,
            plan_nabavka_id: item.plan_nabavka_id || null
        });
        katRenderMaterijali();
        if (katMaterijalSearch) katMaterijalSearch.value = '';
        if (katMaterijalResults) katMaterijalResults.innerHTML = '';
    }

    function katTag(label, onRemove) {
        var el = document.createElement('span');
        el.className = 'badge bg-secondary d-inline-flex align-items-center gap-2';
        el.style.padding = '0.6em 0.75em';
        el.innerHTML = '<span>' + label + '</span>';
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn-close btn-close-white btn-sm';
        btn.addEventListener('click', onRemove);
        el.appendChild(btn);
        return el;
    }

    function katRenderAll() {
        // primary grupa for backward compatibility
        katPrimaryGrupaId.value = katState.selectedGrupe[0]?.id || '';

        // enable/disable
        katVrstaSearch.disabled = katState.selectedGrupe.length === 0;
        katPozSearch.disabled = katState.selectedVrste.length === 0;

        // render tags
        katSelectedGrupe.innerHTML = '';
        katState.selectedGrupe.forEach(function(g) {
            katSelectedGrupe.appendChild(katTag(g.label, function() {
                katState.selectedGrupe = katState.selectedGrupe.filter(function(x) { return x.id !== g.id; });
                // Ukloni samo vrste koje pripadaju obrisanoj grupi (ako znamo grupu),
                // a pozicije koje pripadaju uklonjenim vrstama.
                var removedGrupaId = String(g.id);
                var preVrsteIds = new Set(katState.selectedVrste.map(function(v) { return String(v.id); }));
                katState.selectedVrste = katState.selectedVrste.filter(function(v) {
                    return !v.grupaId || String(v.grupaId) !== removedGrupaId;
                });
                var postVrsteIds = new Set(katState.selectedVrste.map(function(v) { return String(v.id); }));
                var removedVrsteIds = [];
                preVrsteIds.forEach(function(id) { if (!postVrsteIds.has(id)) removedVrsteIds.push(id); });
                if (removedVrsteIds.length) {
                    katState.selectedPozicije = katState.selectedPozicije.filter(function(p) {
                        return !p.vrstaId || removedVrsteIds.indexOf(String(p.vrstaId)) === -1;
                    });
                }
                katRenderAll();
            }));
        });

        katSelectedVrste.innerHTML = '';
        katState.selectedVrste.forEach(function(v) {
            katSelectedVrste.appendChild(katTag(v.label, function() {
                katState.selectedVrste = katState.selectedVrste.filter(function(x) { return x.id !== v.id; });
                if (!katState.selectedVrste.length) katState.selectedPozicije = [];
                katRenderAll();
            }));
        });

        katSelectedPoz.innerHTML = '';
        katState.selectedPozicije.forEach(function(p) {
            katSelectedPoz.appendChild(katTag(p.label, function() {
                katState.selectedPozicije = katState.selectedPozicije.filter(function(x) { return x.id !== p.id; });
                katRenderAll();
            }));
        });

        // render hidden inputs
        if (katCurrentTip === 'rad' || katCurrentTip === 'radimaterijal') {
            katGrupeHiddenWrapper.innerHTML = katState.selectedGrupe.map(function(g) {
                return '<input type="hidden" name="grupe_radova_ids[]" value="' + g.id + '">';
            }).join('');
            katVrsteHiddenWrapper.innerHTML = katState.selectedVrste.map(function(v) {
                return '<input type="hidden" name="vrsta_radova_ids[]" value="' + v.id + '">';
            }).join('');
            katPozHiddenWrapper.innerHTML = katState.selectedPozicije.map(function(p) {
                return '<input type="hidden" name="pozicija_radova_ids[]" value="' + p.id + '">';
            }).join('');
        } else {
            katGrupeHiddenWrapper.innerHTML = '';
            katVrsteHiddenWrapper.innerHTML = '';
            katPozHiddenWrapper.innerHTML = '';
        }
    }

    katGrupaSearch.addEventListener('input', function() {
        var q = this.value.trim();
        clearTimeout(tKatGrupa);
        katGrupaResults.innerHTML = '';
        if (q.length < 1) return;
        tKatGrupa = setTimeout(function() {
            fetch('/ajax/search-grupa?q=' + encodeURIComponent(q))
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    katGrupaResults.innerHTML = '';
                    if (!data || !data.length) {
                        katGrupaResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                        return;
                    }
                    data.forEach(function(g) {
                        var li = document.createElement('li');
                        li.className = 'list-group-item list-group-item-action';
                        li.textContent = (g.sifra ? (g.sifra + ' - ') : '') + g.naziv;
                        li.addEventListener('click', function() {
                            if (katState.selectedGrupe.find(function(x) { return String(x.id) === String(g.id); })) return;
                            katState.selectedGrupe.push({ id: String(g.id), label: li.textContent });
                            katGrupaSearch.value = '';
                            katGrupaResults.innerHTML = '';
                            katRenderAll();
                        });
                        katGrupaResults.appendChild(li);
                    });
                });
        }, 250);
    });

    katVrstaSearch.addEventListener('input', function() {
        var q = this.value.trim();
        clearTimeout(tKatVrsta);
        katVrstaResults.innerHTML = '';
        if (!katState.selectedGrupe.length || q.length < 1) return;
        tKatVrsta = setTimeout(function() {
            var reqs = katState.selectedGrupe.map(function(g) {
                return fetch('/ajax/vrste-radova/' + encodeURIComponent(g.id) + '?q=' + encodeURIComponent(q))
                    .then(function(r) { return r.json(); })
                    .catch(function() { return []; });
            });
            Promise.all(reqs).then(function(groupResults) {
                var map = new Map();
                groupResults.flat().forEach(function(v) {
                    if (!v || v.id == null) return;
                    map.set(String(v.id), v);
                });
                var data = Array.from(map.values());
                katVrstaResults.innerHTML = '';
                if (!data.length) {
                    katVrstaResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                    return;
                }
                data.forEach(function(v) {
                    var li = document.createElement('li');
                    li.className = 'list-group-item list-group-item-action';
                    li.textContent = (v.sifra ? (v.sifra + ' - ') : '') + v.naziv;
                    li.addEventListener('click', function() {
                        if (katState.selectedVrste.find(function(x) { return String(x.id) === String(v.id); })) return;
                        katState.selectedVrste.push({ id: String(v.id), label: li.textContent, grupaId: v.grupa_radova_id ? String(v.grupa_radova_id) : null });
                        katVrstaSearch.value = '';
                        katVrstaResults.innerHTML = '';
                        katRenderAll();
                    });
                    katVrstaResults.appendChild(li);
                });
            });
        }, 250);
    });

    katPozSearch.addEventListener('input', function() {
        var q = this.value.trim();
        clearTimeout(tKatPoz);
        katPozResults.innerHTML = '';
        if (!katState.selectedVrste.length || q.length < 1) return;
        tKatPoz = setTimeout(function() {
            var reqs = katState.selectedVrste.map(function(v) {
                return fetch('/ajax/pozicije-radova/' + encodeURIComponent(v.id))
                    .then(function(r) { return r.json(); })
                    .catch(function() { return []; });
            });
            Promise.all(reqs).then(function(arr) {
                var map = new Map();
                arr.flat().forEach(function(p) {
                    if (!p || p.id == null) return;
                    map.set(String(p.id), p);
                });
                var data = Array.from(map.values()).filter(function(p) {
                    var txt = (((p.sifra || '') + ' ' + (p.naziv || '')).toLowerCase());
                    return txt.indexOf(q.toLowerCase()) >= 0;
                });
                katPozResults.innerHTML = '';
                if (!data.length) {
                    katPozResults.innerHTML = '<li class="list-group-item">Nema rezultata</li>';
                    return;
                }
                data.forEach(function(p) {
                    var li = document.createElement('li');
                    li.className = 'list-group-item list-group-item-action';
                    li.textContent = (p.sifra ? (p.sifra + ' - ') : '') + p.naziv;
                    li.addEventListener('click', function() {
                        if (katState.selectedPozicije.find(function(x) { return String(x.id) === String(p.id); })) return;
                        // API vraća pozicija sa vrsta_radova_id, čuvamo radi čišćenja kad se ukloni vrsta/grupa
                        katState.selectedPozicije.push({ id: String(p.id), label: li.textContent, vrstaId: p.vrsta_radova_id ? String(p.vrsta_radova_id) : null });
                        katPozSearch.value = '';
                        katPozResults.innerHTML = '';
                        katRenderAll();
                    });
                    katPozResults.appendChild(li);
                });
            });
        }, 250);
    });

    // close dropdowns
    document.addEventListener('click', function(e) {
        if (!e.target.closest('#katGrupaSearch')) katGrupaResults.innerHTML = '';
        if (!e.target.closest('#katVrstaSearch')) katVrstaResults.innerHTML = '';
        if (!e.target.closest('#katPozicijaSearch')) katPozResults.innerHTML = '';
        if (!e.target.closest('#katMaterijalSearch') && !e.target.closest('#katMaterijalResults')) {
            if (katMaterijalResults) katMaterijalResults.innerHTML = '';
        }
    });

    if (katMaterijalSearch) {
        katMaterijalSearch.addEventListener('input', function() {
            var q = this.value.trim();
            clearTimeout(tKatMaterijal);
            katMaterijalResults.innerHTML = '';
            if (q.length < 1) return;

            var projectId = katMaterijaliBlock ? (katMaterijaliBlock.dataset.projectId || '') : '';
            tKatMaterijal = setTimeout(function() {
                var url = katMaterijalSearchUrl + '?q=' + encodeURIComponent(q)
                    + (projectId ? '&project_id=' + encodeURIComponent(projectId) : '');
                fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                    .then(function(r) { return r.json(); })
                    .then(function(data) {
                        katMaterijalResults.innerHTML = '';
                        (data || []).forEach(function(item) {
                            var li = document.createElement('li');
                            li.className = 'list-group-item list-group-item-action';
                            li.textContent = item.label || item.naziv;
                            li.addEventListener('click', function() { katAddMaterijal(item); });
                            katMaterijalResults.appendChild(li);
                        });
                        if (!data || !data.length) {
                            katMaterijalResults.innerHTML = '<li class="list-group-item text-muted small">Nema rezultata — Enter za slobodan unos</li>';
                        }
                    });
            }, 250);
        });

        katMaterijalSearch.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                var q = this.value.trim();
                if (q) katAddMaterijal({ naziv: q, plan_nabavka_id: null });
            }
        });
    }

    // reset after modal closes (so "edit" can prefill existing categories)
    document.getElementById('editKategorijeModal').addEventListener('hidden.bs.modal', function() {
        katCurrentTip = 'rad';
        katState.selectedGrupe = [];
        katState.selectedVrste = [];
        katState.selectedPozicije = [];
        katState.selectedMaterijali = [];
        katGrupaSearch.value = '';
        katVrstaSearch.value = '';
        katPozSearch.value = '';
        if (katMaterijalSearch) katMaterijalSearch.value = '';
        katGrupaResults.innerHTML = '';
        katVrstaResults.innerHTML = '';
        katPozResults.innerHTML = '';
        if (katMaterijalResults) katMaterijalResults.innerHTML = '';
        katSyncTipBlocks('rad');
        katRenderAll();
        katRenderMaterijali();
    });

    // Ponudjac search autocomplete
    var ponudjacInput = document.querySelector('.ponudjacSearch');
    if (ponudjacInput) {
        ponudjacInput.addEventListener('input', function() {
            var term = this.value;
            var input = this;
            document.getElementById('dodajPartnerId').value = '';
            if (term.length < 1) { removeDropdown(input); return; }
            fetch('{{ route("partners.search") }}?q=' + encodeURIComponent(term))
                .then(function(r) { return r.json(); })
                .then(function(data) {
                    removeDropdown(input);
                    var dd = document.createElement('div');
                    dd.className = 'autocomplete-dropdown';
                    dd.style.cssText = 'position:absolute;z-index:9999;background:#fff;border:1px solid #ccc;max-height:200px;overflow:auto;width:100%;';
                    data.forEach(function(item) {
                        var opt = document.createElement('div');
                        opt.className = 'autocomplete-item';
                        opt.style.cssText = 'padding:6px 10px;cursor:pointer;';
                        opt.textContent = item.naziv + (item.pib ? ` (${window.partnerPoreznaOznaka(item)}: ${item.pib})` : '');
                        opt.addEventListener('click', function() {
                            input.value = item.naziv;
                            document.getElementById('dodajPartnerId').value = item.id;
                            removeDropdown(input);
                        });
                        opt.addEventListener('mouseenter', function() { this.style.backgroundColor = '#f0f0f0'; });
                        opt.addEventListener('mouseleave', function() { this.style.backgroundColor = ''; });
                        dd.appendChild(opt);
                    });
                    input.parentElement.style.position = 'relative';
                    input.parentElement.appendChild(dd);
                });
        });
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.ponudjacSearch')) {
                document.querySelectorAll('.autocomplete-dropdown').forEach(function(d) { d.remove(); });
            }
        });
    }
    function removeDropdown(el) {
        var existing = el.parentElement.querySelector('.autocomplete-dropdown');
        if (existing) existing.remove();
    }
});
</script>

{{-- Popup: ko odobrava ponudu (pre automatske obrade ugovaranja) --}}
<div class="modal fade" id="odobriPonuduModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Odobrenje ponude</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-2 small text-muted" id="odobriPonuduDocLabel">Dokument</p>
                <p class="mb-3">
                    Izaberi ko treba da odobri ponudu da bi prešla na automatsku obradu ugovaranja
                    (status plana: <em>u toku ugovaranja</em>).
                </p>
                <label for="odobriPonuduUserSelect" class="form-label fw-semibold">Odobrava</label>
                <select id="odobriPonuduUserSelect" class="form-select">
                    <option value="">— Izaberi odobravaoca —</option>
                    @foreach(($approverUsers ?? collect()) as $approver)
                        <option value="{{ $approver->id }}" @selected((int) auth()->id() === (int) $approver->id)>
                            {{ $approver->name }}
                        </option>
                    @endforeach
                </select>
                @if(($approverUsers ?? collect())->isEmpty())
                    <div class="alert alert-warning small mt-2 mb-0">
                        Nijedan od odobrilaca izlazne ponude nije pronađen među korisnicima.
                    </div>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" id="odobriPonuduCancelBtn">Otkaži</button>
                <button type="button" class="btn btn-success" id="odobriPonuduConfirmBtn">Potvrdi odobrenje</button>
            </div>
        </div>
    </div>
</div>

<!-- Revidovanje comment modal -->
<div class="modal fade" id="revidovanjeCommentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="revidovanjeCommentModalTitle">Vraćeno na reviziju — komentar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2 text-muted small">
                    Komentar je obavezan. Biće sačuvano ko je uneo i datum/vreme.
                </div>
                <textarea id="revidovanjeCommentInput" class="form-control" rows="5" placeholder="Unesi komentar..."></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Odustani</button>
                <button type="button" class="btn btn-primary" id="revidovanjeCommentSave">Sačuvaj</button>
            </div>
        </div>
    </div>
</div>
<style>
    .kategorije-radova-col {
        max-width: 315px;
        width: auto;
        white-space: normal;
        overflow-wrap: anywhere;
    }
</style>

@foreach($ponude as $ponuda)
    @php
        $isOdobrenaZaPorucenoModal = in_array(strtolower(trim((string) ($ponuda->finalna ?? ''))), ['da', 'yes', '1'], true)
            || ($ponuda->documents && $ponuda->documents->contains(fn ($d) => (bool) $d->approved));
        $canMarkPorucenoModal = empty($ponuda->poruceno_at)
            && $isOdobrenaZaPorucenoModal
            && (
                (auth()->user() && $ponuda->userCanManageDocuments(auth()->user()))
                || (auth()->user() && auth()->user()->hasAnyRole(['admin', 'superadmin', 'nabavka']))
            );
    @endphp
    @if($canMarkPorucenoModal)
        <div class="modal fade" id="porucenoAnalizaModal{{ $ponuda->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST" action="{{ route('ponude.oznaci-poruceno', $ponuda) }}" class="modal-content">
                    @csrf
                    <input type="hidden" name="source" value="analiza">
                    <div class="modal-header">
                        <h5 class="modal-title">Označi kao poručeno</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted mb-2">
                            Partner: <strong>{{ $ponuda->poslovniPartner?->naziv ?: $ponuda->naziv_ponudjaca ?: $ponuda->poslovni_partner_name ?: '—' }}</strong>
                        </p>
                        <label class="form-label" for="porucenoAnalizaNapomena{{ $ponuda->id }}">Napomena (opciono)</label>
                        <textarea name="napomena" id="porucenoAnalizaNapomena{{ $ponuda->id }}" class="form-control" rows="4"
                                  maxlength="5000"
                                  placeholder="Npr. broj porudžbenice, rok isporuke, napomena za plan nabavke…"></textarea>
                        <div class="form-text">Čuva se na vezanim stavkama plana nabavke i u istoriji napomena.</div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Otkaži</button>
                        <button type="submit" class="btn btn-primary btn-sm"
                                onclick="return confirm('Označiti da je ponuda poručena i ažurirati vezane stavke plana nabavke?');">
                            Sačuvaj i označi poručeno
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endforeach

@include('ponuda.partials.odustali-modal')
@include('ponuda.partials.predmer-kategorije-modal')
@include('ponuda.partials.anotacija-modal')
@include('ponuda.partials.istorija-aktivnosti-modal')
@endsection
