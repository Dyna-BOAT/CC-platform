@extends('layouts.app')
@section('content')
@php $canSeeMoney = auth()->user()?->canSeeFinanceSensitiveValues() ?? false; @endphp
<div class="container-fluid mt-3">
    <h4>Stavke dinamike za plan #{{ $plan->id }}</h4>
    <p class="text-muted mb-1">
        Projekat: <strong>{{ $project->name }}</strong>
        @if($plan->grupaRadova)
            — Grupa: {{ $plan->grupaRadova->sifra }} {{ $plan->grupaRadova->naziv }}
        @endif
        @if($plan->vrstaRadova)
            — Vrsta: {{ $plan->vrstaRadova->sifra }} {{ $plan->vrstaRadova->naziv }}
        @endif
        @if($plan->pozicijaRadova)
            — Pozicija: {{ $plan->pozicijaRadova->sifra }} {{ $plan->pozicijaRadova->naziv }}
        @endif
    </p>

    <a href="{{ route('plan-ugovaranja-projekta', $project) }}" class="btn btn-sm btn-outline-secondary mb-3">
        ← Nazad na plan ugovaranja
    </a>

    @if(session('success'))
        <div class="alert alert-success py-2">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger py-2">{{ session('error') }}</div>
    @endif

    @if(!empty($canUnlinkDinamika))
        <div class="card mb-3 border-primary border-opacity-25">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <h6 class="mb-0">Kategorije radova na planu #{{ $plan->id }}</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#planKategorijeForm">
                        Izmeni kategorije plana
                    </button>
                </div>
                <div class="small text-muted mb-2">
                    Trenutno:
                    <strong>
                        {{ trim(implode(' / ', array_filter([
                            $plan->grupaRadova ? ($plan->grupaRadova->sifra . ' ' . $plan->grupaRadova->naziv) : null,
                            $plan->vrstaRadova ? ($plan->vrstaRadova->sifra . ' ' . $plan->vrstaRadova->naziv) : null,
                            $plan->pozicijaRadova ? ($plan->pozicijaRadova->sifra . ' ' . $plan->pozicijaRadova->naziv) : null,
                            $plan->podpozicijaRadova ? ($plan->podpozicijaRadova->sifra . ' ' . $plan->podpozicijaRadova->naziv) : null,
                        ]))) ?: '—' }}
                    </strong>
                </div>
                <div class="collapse" id="planKategorijeForm">
                    <form method="POST" action="{{ route('plan-ugovaranja.update-kategorije', $plan) }}" class="js-cat-form" data-prefix="plan_">
                        @csrf
                        @method('PATCH')
                        @include('plan.ugovaranja.partials.kategorije-selects', [
                            'prefix' => 'plan_',
                            'selectedGrupa' => $plan->grupa_radova_id,
                            'selectedVrsta' => $plan->vrsta_radova_id,
                            'selectedPozicija' => $plan->pozicija_radova_id,
                            'selectedPodpozicija' => $plan->podpozicija_radova_id ?? null,
                            'grupe' => $grupe,
                            'vrste' => $vrste,
                            'pozicije' => $pozicije,
                            'podpozicije' => $podpozicije,
                            'grupaRequired' => false,
                        ])
                        <button type="submit" class="btn btn-sm btn-primary mt-2">Sačuvaj kategorije plana</button>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-body p-2">
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Verzija</th>
                            <th>Šifra</th>
                            <th>Opis radova</th>
                            <th>Kategorija</th>
                            <th>Podpozicija</th>
                            <th>Napomena</th>
                            <th>Početak IR</th>
                            <th>Kraj IR</th>
                            <th>Realni početak</th>
                            <th>Realni kraj</th>
                            <th>Jedinica</th>
                            <th>Količina</th>
                            <th>@if($canSeeMoney) Planirana vrednost @else Vrednost @endif</th>
                            <th>Status aktivnosti</th>
                            <th>Status ugovaranja</th>
                            <th>U odobrenoj ponudi</th>
                            @if(!empty($canUnlinkDinamika))
                                <th style="min-width: 7rem;">Akcije</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($dinamike as $din)
                            <tr>
                                <td class="small">
                                    <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $din, 'compact' => true])</div>
                                    v{{ $din->verzija_br ?? '-' }}
                                </td>
                                <td class="small">{{ $din->sifra ?? $din->sifra_ugovaranja ?? '-' }}</td>
                                <td class="small">{{ \Illuminate\Support\Str::limit($din->opis_radova, 80) }}</td>
                                <td class="small">
                                    @php
                                        $k = implode(' / ', array_filter([
                                            $din->grupaRadova ? ($din->grupaRadova->sifra . ' ' . $din->grupaRadova->naziv) : null,
                                            $din->vrstaRadova ? ($din->vrstaRadova->sifra . ' ' . $din->vrstaRadova->naziv) : null,
                                            $din->pozicijaRadova ? ($din->pozicijaRadova->sifra . ' ' . $din->pozicijaRadova->naziv) : null,
                                        ]));
                                    @endphp
                                    {{ $k ?: '-' }}
                                </td>
                                <td class="small">
                                    @if($din->podpozicijaRadova)
                                        {{ $din->podpozicijaRadova->sifra }} {{ $din->podpozicijaRadova->naziv }}
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="small">{{ $din->napomene ? \Illuminate\Support\Str::limit($din->napomene, 80) : '-' }}</td>
                                <td class="small">{{ $din->pocetak_ir ? $din->pocetak_ir->format('d.m.Y') : '-' }}</td>
                                <td class="small">{{ $din->kraj_ir ? $din->kraj_ir->format('d.m.Y') : '-' }}</td>
                                <td class="small">{{ $din->realni_pocetak ? $din->realni_pocetak->format('d.m.Y') : '-' }}</td>
                                <td class="small">{{ $din->realni_kraj ? $din->realni_kraj->format('d.m.Y') : '-' }}</td>
                                <td class="small">{{ $din->jedinica_mere ?? '-' }}</td>
                                <td class="small">{{ $din->kolicina ?? '-' }}</td>
                                <td class="small">
                                    @if($canSeeMoney)
                                        {{ $din->planirana_vrednost_radova ? number_format($din->planirana_vrednost_radova, 2, ',', '.') : '-' }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="small">
                                    @php
                                        $status = $din->status_aktivnosti ?? 'planirano';
                                        $label = $status;
                                        if ($status === 'planirano') $label = 'Planirano';
                                        elseif ($status === 'u_toku') $label = 'U toku';
                                        elseif ($status === 'zavrseno') $label = 'Završeno';
                                        elseif ($status === 'odlozeno') $label = 'Odloženo';
                                        $badgeClass = 'bg-secondary';
                                        if ($status === 'zavrseno') $badgeClass = 'bg-success';
                                        elseif ($status === 'u_toku') $badgeClass = 'bg-warning text-dark';
                                        elseif ($status === 'odlozeno') $badgeClass = 'bg-danger';
                                    @endphp
                                    <span class="badge {{ $badgeClass }}">{{ $label }}</span>
                                </td>
                                <td class="small">
                                    @php
                                        $hasPlanContract = (bool) ($plan->poslednjiUgovorPodizvodjac
                                            && (
                                                !empty($plan->poslednjiUgovorPodizvodjac->google_file_id)
                                                || (float) ($plan->poslednjiUgovorPodizvodjac->vrednost ?? 0) > 0
                                            ));
                                        $planStatusNorm = mb_strtolower(trim((string) ($plan->status ?? '')));
                                        $ugStatusKey = $hasPlanContract || $planStatusNorm === 'ugovoreno'
                                            ? 'ugovoreno'
                                            : ((int) ($din->plan_ugovaranja_id ?? 0) === (int) $plan->id ? 'na_planu' : 'nije');
                                    @endphp
                                    @if($ugStatusKey === 'ugovoreno')
                                        <span class="badge bg-success">Ugovoreno</span>
                                    @elseif($ugStatusKey === 'na_planu')
                                        <span class="badge bg-warning text-dark">Na planu</span>
                                    @else
                                        <span class="badge bg-secondary">Nije ugovoreno</span>
                                    @endif
                                </td>
                                <td class="small">
                                    @if($plan->odobrena_lista_ponuda_id && (int) $din->odobrena_lista_ponuda_id === (int) $plan->odobrena_lista_ponuda_id)
                                        <span class="badge bg-success">da</span>
                                    @else
                                        <span class="badge bg-light text-muted border">ne</span>
                                    @endif
                                </td>
                                @if(!empty($canUnlinkDinamika))
                                    <td class="text-nowrap">
                                        <div class="d-flex flex-column gap-1">
                                            <button type="button"
                                                class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editDinKatModal-{{ $din->id }}">
                                                Izmeni kategoriju
                                            </button>
                                            <form method="POST"
                                                  action="{{ route('plan-ugovaranja.unlink-dinamika', [$plan, $din]) }}"
                                                  onsubmit="return confirm('Skinuti stavku dinamike #{{ $din->id }} sa ovog plana? Stavka dinamike ostaje u sistemu, samo se skida veza sa planom.');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger w-100">
                                                    Skini sa plana
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ !empty($canUnlinkDinamika) ? 17 : 16 }}" class="text-center text-muted small">
                                    Nema stavki dinamike povezanih sa ovim planom.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($dinamike->isNotEmpty() && $canSeeMoney)
                        @php
                            $val = $plan->valuta ?? 'RSD';
                        @endphp
                        <tfoot class="table-secondary">
                            <tr>
                                <td colspan="12" class="text-end small fw-bold">
                                    Zbir planirane vrednosti — stavke <strong>uključene u odobrenu ponudu</strong>
                                    <span class="text-muted fw-normal">({{ (int) $dinamikaBrojUOdnosiUOdobrenojPonudi }} st.)</span>
                                </td>
                                <td class="small fw-bold text-nowrap">
                                    {{ number_format($dinamikaZbirUOdnosiUOdobrenojPonudi, 2, ',', '.') }} {{ $val }}
                                </td>
                                <td colspan="3" class="small text-muted">—</td>
                                @if(!empty($canUnlinkDinamika))
                                    <td></td>
                                @endif
                            </tr>
                            <tr>
                                <td colspan="12" class="text-end small fw-bold">
                                    Zbir planirane vrednosti — stavke sa <strong>potpisivanjem ugovora</strong> (podizvođač)
                                    <span class="text-muted fw-normal">({{ (int) $dinamikaBrojSaUgovoromPodizvodjaca }} st.)</span>
                                </td>
                                <td class="small fw-bold text-nowrap">
                                    {{ number_format($dinamikaZbirSaUgovoromPodizvodjaca, 2, ',', '.') }} {{ $val }}
                                </td>
                                <td colspan="3" class="small text-muted">—</td>
                                @if(!empty($canUnlinkDinamika))
                                    <td></td>
                                @endif
                            </tr>
                            @if($ugovorPodizvodjacVrednost !== null && (float) $ugovorPodizvodjacVrednost > 0)
                                <tr>
                                    <td colspan="12" class="text-end small">
                                        <strong>Ugovor sa podizvođačem</strong> (vrednost na stavci plana / dokument)
                                    </td>
                                    <td class="small fw-bold text-nowrap">
                                        {{ number_format((float) $ugovorPodizvodjacVrednost, 2, ',', '.') }} {{ $val }}
                                    </td>
                                    <td colspan="3" class="small text-muted">—</td>
                                    @if(!empty($canUnlinkDinamika))
                                        <td></td>
                                    @endif
                                </tr>
                            @endif
                        </tfoot>
                    @endif
                </table>
            </div>
            @if($dinamike->isNotEmpty())
                <p class="small text-muted mb-0 mt-2 px-1">
                    <strong>U odobrenoj ponudi:</strong> stavke čiji je <code>odobrena_lista_ponuda_id</code> isti kao na planu.
                    <strong>Sa ugovorom (dinamika):</strong> stavke sa unetim datumom <strong>Potpisivanje ugovora</strong>.
                    Treći red (ako postoji) je vrednost sa poslednjeg <strong>UgovorPodizvodjac</strong> zapisa na ovoj stavci plana.
                </p>
            @endif
        </div>
    </div>
</div>

@if(!empty($canUnlinkDinamika))
    @foreach($dinamike as $din)
        <div class="modal fade" id="editDinKatModal-{{ $din->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <form method="POST"
                      action="{{ route('plan-ugovaranja.update-dinamika-kategorije', [$plan, $din]) }}"
                      class="modal-content js-cat-form"
                      data-prefix="din{{ $din->id }}_">
                    @csrf
                    @method('PATCH')
                    <div class="modal-header">
                        <h5 class="modal-title">Izmeni kategoriju — dinamika #{{ $din->id }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted">{{ \Illuminate\Support\Str::limit((string) $din->opis_radova, 120) }}</p>
                        @include('plan.ugovaranja.partials.kategorije-selects', [
                            'prefix' => 'din' . $din->id . '_',
                            'selectedGrupa' => $din->grupa_radova_id,
                            'selectedVrsta' => $din->vrsta_radova_id,
                            'selectedPozicija' => $din->pozicija_radova_id,
                            'selectedPodpozicija' => $din->podpozicija_radova_id,
                            'grupe' => $grupe,
                            'vrste' => $vrste,
                            'pozicije' => $pozicije,
                            'podpozicije' => $podpozicije,
                            'grupaRequired' => true,
                        ])
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                        <button type="submit" class="btn btn-primary">Sačuvaj kategoriju</button>
                    </div>
                </form>
            </div>
        </div>
    @endforeach

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const vrste = @json($vrste);
        const pozicije = @json($pozicije);
        const podpozicije = @json($podpozicije);

        function fillSelect(select, items, selectedId, placeholder) {
            if (!select) return;
            const cur = selectedId != null ? String(selectedId) : '';
            select.innerHTML = '';
            const empty = document.createElement('option');
            empty.value = '';
            empty.textContent = placeholder;
            select.appendChild(empty);
            items.forEach(function (item) {
                const opt = document.createElement('option');
                opt.value = String(item.id);
                opt.textContent = ((item.sifra ? (item.sifra + ' ') : '') + (item.naziv || '')).trim();
                if (cur && String(item.id) === cur) opt.selected = true;
                select.appendChild(opt);
            });
            select.disabled = items.length === 0;
            if (cur && items.some(function (item) { return String(item.id) === cur; })) {
                select.disabled = false;
            }
        }

        function bindCascade(root) {
            const prefix = root.getAttribute('data-prefix') || '';
            const grupaEl = root.querySelector('.js-cat-grupa') || document.getElementById(prefix + 'grupa_radova_id');
            const vrstaEl = root.querySelector('.js-cat-vrsta') || document.getElementById(prefix + 'vrsta_radova_id');
            const pozEl = root.querySelector('.js-cat-pozicija') || document.getElementById(prefix + 'pozicija_radova_id');
            const podEl = root.querySelector('.js-cat-podpozicija') || document.getElementById(prefix + 'podpozicija_radova_id');
            if (!grupaEl || !vrstaEl) return;

            grupaEl.addEventListener('change', function () {
                const gid = this.value ? Number(this.value) : 0;
                const filtered = vrste.filter(function (v) { return Number(v.grupa_radova_id) === gid; });
                fillSelect(vrstaEl, filtered, null, '— Izaberi vrstu —');
                fillSelect(pozEl, [], null, '— Izaberi poziciju —');
                fillSelect(podEl, [], null, '— Izaberi podpoziciju —');
            });
            vrstaEl.addEventListener('change', function () {
                const vid = this.value ? Number(this.value) : 0;
                const filtered = pozicije.filter(function (p) { return Number(p.vrsta_radova_id) === vid; });
                fillSelect(pozEl, filtered, null, '— Izaberi poziciju —');
                fillSelect(podEl, [], null, '— Izaberi podpoziciju —');
            });
            if (pozEl) {
                pozEl.addEventListener('change', function () {
                    const pid = this.value ? Number(this.value) : 0;
                    const filtered = podpozicije.filter(function (p) { return Number(p.pozicija_radova_id) === pid; });
                    fillSelect(podEl, filtered, null, '— Izaberi podpoziciju —');
                });
            }

            bindKategorijaSearch(root, prefix, grupaEl, vrstaEl, pozEl, podEl);
        }

        function bindKategorijaSearch(root, prefix, grupaEl, vrstaEl, pozEl, podEl) {
            const input = root.querySelector('.js-cat-kategorija-search')
                || document.getElementById(prefix + 'kategorija_search');
            const resultsEl = document.getElementById(prefix + 'kategorija_results')
                || root.querySelector('.js-cat-kategorija-results');
            if (!input || !resultsEl || input.dataset.kategorijaSearchBound === '1') return;
            input.dataset.kategorijaSearchBound = '1';
            const searchUrl = @json(route('ajax.search-kategorije'));
            let timer = null;

            function applyItem(item) {
                if (!item || !grupaEl) return;
                if (item.grupa_radova_id) {
                    grupaEl.value = String(item.grupa_radova_id);
                }
                const gid = grupaEl.value ? Number(grupaEl.value) : 0;
                fillSelect(
                    vrstaEl,
                    vrste.filter(function (v) { return Number(v.grupa_radova_id) === gid; }),
                    item.vrsta_radova_id || null,
                    '— Izaberi vrstu —'
                );
                const vid = vrstaEl && vrstaEl.value ? Number(vrstaEl.value) : 0;
                fillSelect(
                    pozEl,
                    pozicije.filter(function (p) { return Number(p.vrsta_radova_id) === vid; }),
                    item.pozicija_radova_id || null,
                    '— Izaberi poziciju —'
                );
                const pid = pozEl && pozEl.value ? Number(pozEl.value) : 0;
                fillSelect(
                    podEl,
                    podpozicije.filter(function (p) { return Number(p.pozicija_radova_id) === pid; }),
                    item.podpozicija_radova_id || null,
                    '— Izaberi podpoziciju —'
                );
                input.value = item.label || '';
                resultsEl.innerHTML = '';
            }

            resultsEl.addEventListener('mousedown', function (e) {
                const li = e.target.closest('li[data-kategorija-payload]');
                if (!li) return;
                e.preventDefault();
                try {
                    applyItem(JSON.parse(decodeURIComponent(li.dataset.kategorijaPayload)));
                } catch (err) {
                    console.error(err);
                }
            });

            input.addEventListener('input', function () {
                const q = this.value.trim();
                clearTimeout(timer);
                resultsEl.innerHTML = '';
                if (q.length < 1) return;
                timer = setTimeout(function () {
                    fetch(searchUrl + '?q=' + encodeURIComponent(q), {
                        headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                    })
                        .then(function (r) { return r.json(); })
                        .then(function (data) {
                            resultsEl.innerHTML = '';
                            if (!data || !data.length) {
                                resultsEl.innerHTML = '<li class="list-group-item text-muted small">Nema rezultata</li>';
                                return;
                            }
                            data.forEach(function (item) {
                                const li = document.createElement('li');
                                li.className = 'list-group-item list-group-item-action py-1';
                                li.style.cursor = 'pointer';
                                li.dataset.kategorijaPayload = encodeURIComponent(JSON.stringify(item));
                                const typeLabel = item.type
                                    ? String(item.type).charAt(0).toUpperCase() + String(item.type).slice(1)
                                    : '';
                                li.innerHTML = '<div class="fw-semibold">' + (item.label || '') + '</div>'
                                    + (typeLabel ? '<div class="small text-muted">' + typeLabel + '</div>' : '');
                                resultsEl.appendChild(li);
                            });
                        })
                        .catch(function (err) { console.error(err); });
                }, 250);
            });
        }

        document.addEventListener('mousedown', function (e) {
            if (e.target.closest('.js-cat-kategorija-search') || e.target.closest('.js-cat-kategorija-results')) {
                return;
            }
            document.querySelectorAll('.js-cat-kategorija-results').forEach(function (el) {
                el.innerHTML = '';
            });
        });

        document.querySelectorAll('.js-cat-form').forEach(bindCascade);
    });
    </script>
@endif
@endsection

