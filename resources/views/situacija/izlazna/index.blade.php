@extends('layouts.app')
@include('layouts.navigation')
@section('content')

<div class="container">
    <div class="row">
        <h4 class="mb-4">
        Lista i unos izlaznih računa – projekat {{ $project->name }}
        <a href="{{ route('uputstvo.pravljenje-fakture') }}" class="btn btn-sm btn-outline-info ms-2" target="_blank" title="Uputstvo za pravljenje fakture">
            <i class="bi bi-journal-text"></i> Uputstvo
        </a>
    </h4>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    {{-- ================== FILTER ================== --}}
    @php
        $filterOtvoren = request()->filled('broj_projekta') || request()->filled('datum_od') || request()->filled('datum_do');
    @endphp
    <div class="accordion mb-4" id="filterRacunaAccordion">
        <div class="accordion-item">
            <h2 class="accordion-header">
                <button class="accordion-button py-2 {{ $filterOtvoren ? '' : 'collapsed' }}" type="button"
                        data-bs-toggle="collapse" data-bs-target="#filterRacunaBody"
                        aria-expanded="{{ $filterOtvoren ? 'true' : 'false' }}">
                    Filter računa
                </button>
            </h2>
            <div id="filterRacunaBody" class="accordion-collapse collapse {{ $filterOtvoren ? 'show' : '' }}"
                 data-bs-parent="#filterRacunaAccordion">
                <div class="accordion-body">
                    <form method="GET">
                        <div class="row g-3">
                            <div class="col-md-3">
                                <label class="form-label mb-1"><small>Broj projekta</small></label>
                                <input type="text" name="broj_projekta" value="{{ request('broj_projekta') }}" class="form-control" placeholder="Broj projekta">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label mb-1"><small>Od datuma</small></label>
                                <input type="date" name="datum_od" value="{{ request('datum_od') }}" class="form-control">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label mb-1"><small>Do datuma</small></label>
                                <input type="date" name="datum_do" value="{{ request('datum_do') }}" class="form-control">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-primary btn-sm w-100" style="margin-top: 24px;">Filtriraj</button>
                            </div>
                            <div class="col-md-3">
                                <a href="{{ route('lista-situacija-izlazna', $project) }}" class="btn btn-outline-secondary btn-sm w-100" style="margin-top: 24px;">Reset</a>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    @include('situacija.izlazna.partials.obracun-grid')

    {{-- ================== NOVA SITUACIJA ================== --}}
    <div class="card mb-4">
    <div class="card-body">
        <h5 class="mb-3">Nova izlazna situacija</h5>

        @if($errors->has('obracun'))
            <div class="alert alert-danger">{{ $errors->first('obracun') }}</div>
        @endif

        <form method="POST" action="{{ route('situacija-izlazna.store', $project) }}" enctype="multipart/form-data" id="novaIzlaznaForm">
            @csrf
            @php
                $kpiValuta = $ugovorenaValuta ?? ($ugovor?->valutaKod() ?? 'RSD');
                $fmtKpi = fn (float $n) => \App\Support\SituacijaObracunHelper::formatIznosValuta($n, $kpiValuta);
            @endphp
            @if(($ugovoriInvestitor ?? collect())->isNotEmpty())
                <div class="mb-2">
                    <label class="form-label mb-1 small text-muted" for="izlaznaUgovorInvestitorId">Ugovor investitora (za obračun)</label>
                    <select name="ugovor_investitor_id" id="izlaznaUgovorInvestitorId" class="form-select form-select-sm" style="max-width: 32rem;">
                        @foreach($ugovoriInvestitor as $u)
                            <option value="{{ $u->id }}" @selected(($ugovor?->id ?? null) === $u->id)>
                                Ugovor #{{ $u->id }} — {{ optional($u->poslovniPartner)->naziv ?? 'investitor' }}
                                · {{ \App\Support\SituacijaObracunHelper::formatIznosValuta((float) ($u->vrednost_ugovora ?? 0), $u->valutaKod()) }}
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="alert alert-light border mb-3" id="izlaznaKpiBox">
                <div class="row g-2 align-items-center">
                    <div class="col-12 col-md-4">
                        <div class="small text-muted">Ugovoreno</div>
                        <div class="fw-semibold" id="kpiUgovoreno">{{ $fmtKpi((float) ($ugovoreno ?? 0)) }}</div>
                        <div class="small text-muted" id="kpiAvans">
                            @if(!empty($kpi['avans_procenat']))
                                Avans {{ rtrim(rtrim(number_format((float) $kpi['avans_procenat'], 2, ',', '.'), '0'), ',') }}%
                                = {{ $fmtKpi((float) ($kpi['avans_iznos'] ?? 0)) }}
                            @endif
                        </div>
                        @if($ugovor ?? null)
                            <div class="small text-muted">Osnovni ugovor + aneksi · valuta sa ugovora investitora</div>
                        @endif
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="small text-muted">Fakturisano</div>
                        <div class="fw-semibold" id="kpiFakturisano">{{ $fmtKpi((float) ($fakturisano ?? 0)) }}</div>
                        <div id="kpiFakturisanoOther" class="small text-muted" @if(empty($fakturisanoOther)) style="display:none;" @endif>
                            @if(!empty($fakturisanoOther))
                                Ostale valute:
                                @foreach($fakturisanoOther as $cur => $sum)
                                    <span class="ms-1">{{ \App\Support\SituacijaObracunHelper::formatIznosValuta((float) $sum, $cur) }}</span>
                                @endforeach
                            @endif
                        </div>
                    </div>
                    <div class="col-12 col-md-4">
                        <div class="small text-muted">Ostalo za naplatu</div>
                        <div class="fw-bold" id="kpiOstalo">{{ $fmtKpi((float) ($ostaloZaNaplatu ?? 0)) }}</div>
                    </div>
                </div>
                <div class="small text-muted mt-2">
                    Iznos i valuta sa <strong>ugovora sa investitorom</strong> (polje <em>Valuta</em> na ugovoru, vrednost + aneksi).
                    Ostalo za naplatu = ugovoreno minus fakturisano u istoj valuti.
                    @if(($ugovorValutaIzvor ?? '') !== 'ugovor' && ($ugovor ?? null))
                        <br><span class="text-warning">Valuta {{ $kpiValuta }} učitana iz
                            @switch($ugovorValutaIzvor)
                                @case('tender_ponuda') prihvaćene ponude na tenderu.@break
                                @case('lista_ponuda') odobrene liste ponuda.@break
                                @case('valuta_placanja') polja na ugovoru.@break
                                @default podrazumevane vrednosti (RSD).@break
                            @endswitch
                            Popunite polje <em>Valuta</em> na ugovoru investitora (EUR) i sačuvajte.</span>
                    @endif
                </div>
            </div>
            <div class="row g-3">

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Tip računa</small></label>
                    <select name="tip" id="izlaznaTip" class="form-control">
                        <option value="">(nije definisano)</option>
                        <option value="racun">Račun</option>
                        <option value="avans">Avans</option>
                        <option value="privremena">Privremena</option>
                        <option value="konacna">Konačna</option>
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Naziv računa</small></label>
                    <input type="text" name="naziv" id="izlaznaNaziv" class="form-control" placeholder="Naziv računa" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Broj računa</small></label>
                    <div class="input-group input-group-sm">
                        <input type="text" name="bar" id="izlaznaBroj" class="form-control" placeholder="Broj računa" autocomplete="off" title="Tačan broj kao u PSIT-u">
                        <button type="button" id="btnPsitLookupIzlazna" class="btn btn-outline-primary" title="Učitaj iz PSIT (fd_ir)" @disabled(!$investitor)>PSIT</button>
                    </div>
                    <select id="psitInvoiceSelectIzlazna" class="form-select form-select-sm mt-1" style="display:none;">
                        <option value="">— Izaberite postojeći izlazni račun —</option>
                    </select>
                    <div id="psitLookupStatusIzlazna" class="form-text">
                        @if($investitor)
                            PSIT: unos broja ili lista računa investitora.
                        @else
                            <span class="text-danger">Projekat nema investitora na ugovoru — PSIT nije dostupan.</span>
                        @endif
                    </div>
                </div>

                <div class="col-12" id="psitPreviewIzlazna" style="display:none;">
                    <div class="card border bg-light">
                        <div class="card-body py-2 px-3">
                            <div class="small fw-semibold mb-2">Podaci iz PSIT (fd_ir)</div>
                            <dl id="psitPreviewListIzlazna" class="row g-1 mb-0 small"></dl>
                        </div>
                    </div>
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Broj projekta</small></label>
                    <input type="text" name="broj_projekta" value="{{ $project->zavodni_broj }}" class="form-control" readonly>
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Datum situacije</small></label>
                    <input type="date" name="datum" id="izlaznaDatum" class="form-control">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Datum izdavanja</small></label>
                    <input type="date" name="datum_izdavanja" id="izlaznaDatumIzdavanja" class="form-control">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Datum prometa</small></label>
                    <input type="date" name="datum_prometa" id="izlaznaDatumPrometa" class="form-control">
                    <div class="form-text text-muted" id="izlaznaValutaPlacanjaHint"></div>
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Valuta (sa ugovora)</small></label>
                    @php $defValuta = $ugovor?->valutaKod() ?? 'RSD'; @endphp
                    <input type="hidden" name="valuta" id="izlaznaValuta" value="{{ $defValuta }}">
                    <input type="text" id="izlaznaValutaPrikaz" class="form-control" value="{{ $defValuta }}" readonly style="background-color: #e9ecef;">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1" id="izlaznaProcenatLabel"><small>% izvedenih radova</small></label>
                    <input type="number" step="0.01" name="procenat_izvedenih_radova" id="izlaznaProcenat" class="form-control" placeholder="0.00" min="0" max="100">
                    <div class="form-text text-muted" id="izlaznaProcenatHint">Opciono. Bruto i za naplatu računaju se iz rekapitulacije pri čuvanju.</div>
                </div>

                <div class="col-12" id="obracunPreviewBox" style="display:none;">
                    <div class="card border-info bg-light">
                        <div class="card-body py-2 px-3">
                            <div class="small fw-semibold mb-2">Pregled obračuna (automatski)</div>
                            <div id="obracunPreviewErrors" class="small text-danger mb-2" style="display:none;"></div>
                            <div class="row g-2 small" id="obracunPreviewRows"></div>
                            <p id="obracunPreviewOpis" class="small text-muted mb-0 mt-2" style="display:none;"></p>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Investitor (sa ugovora)</small></label>
                    <input type="text" class="form-control" value="{{ $investitor ? $investitor->naziv : 'Nije određen investitor' }}" readonly style="background-color: #e9ecef;">
                    @if(!$investitor)
                        <small class="text-danger">Projekat nema povezan ugovor investitora</small>
                    @endif
                </div>

                @include('situacija.izlazna.partials.tip-racuna-fields', ['prefix' => ''])

                <!-- <div class="col-md-4">
                    <label class="form-label mb-1"><small>Grupa radova</small></label>
                    <select name="grupa_radova_id" class="form-control">
                        <option value="">Grupa radova</option>
                        @foreach($grupe as $g)
                        <option value="{{ $g->id }}">{{ $g->naziv }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Vrsta radova</small></label>
                    <select name="vrsta_radova_id" class="form-control">
                        <option value="">Vrsta radova</option>
                        @foreach($vrste as $v)
                        <option value="{{ $v->id }}">{{ $v->naziv }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Pozicija radova</small></label>
                    <select name="pozicija_radova_id" class="form-control">
                        <option value="">Pozicija radova</option>
                        @foreach($pozicije as $p)
                        <option value="{{ $p->id }}">{{ $p->naziv }}</option>
                        @endforeach
                    </select>
                </div> -->

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Napomena/Opis</small></label>
                    <textarea name="opis" rows="2" class="form-control" placeholder="Napomena"></textarea>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Datoteka</small></label>
                    <input type="file" name="file" class="form-control">
                    <div class="form-text text-muted">Maks. 100 MB (PDF, Excel, Word, slike…)</div>
                </div>

                @php
                    $rekapitulacijaFormRows = old('rekapitulacija_stavke')
                        ? \App\Support\ProjectRekapitulacijaStavkeSync::normalizeFormInput(old('rekapitulacija_stavke'))
                        : ($projectRekapitulacijaFormRows ?? []);
                    $prethodnaKumulativNova = \App\Support\SituacijaRekapitulacijaStavkeSync::prethodnaKumulativ($situacije);
                @endphp
                @include('situacija.izlazna.partials.rekapitulacija-stavke-fields', [
                    'prefix' => '',
                    'ugovorGrupeRadova' => $ugovorGrupeRadova ?? collect(),
                    'initialRows' => $rekapitulacijaFormRows,
                    'prethodnaKumulativ' => $prethodnaKumulativNova,
                    'valutaRekap' => $kpiValuta ?? ($ugovor?->valutaKod() ?? 'EUR'),
                    'ugovor' => $ugovor ?? null,
                    'obracunSaldo' => $obracunSaldo ?? null,
                ])

                <div class="col-md-4" id="izlaznaVrednostBox">
                    <label class="form-label mb-1" for="izlaznaVrednost" id="izlaznaVrednostLabel"><small>Vrednost situacije</small></label>
                    <input type="text" inputmode="decimal" name="vrednost" id="izlaznaVrednost" class="form-control" placeholder="0">
                    <div class="form-text text-muted" id="izlaznaVrednostHint">Unesite vrednost situacije. Procenat je opciono — služi kao predlog ili informativni kumulativ.</div>
                </div>

                <div class="col-md-4" id="izlaznaKursBox" style="display:none;">
                    <label class="form-label mb-1"><small>Kurs NBS (EUR→RSD)</small></label>
                    <input type="text" inputmode="decimal" name="kurs_eur_rsd" id="izlaznaKursEurRsd" class="form-control"
                           placeholder="{{ \App\Support\SituacijaObracunHelper::formatIznos((float) config('situacija-obracun.default_kurs_eur_rsd', 117.0), 4) }}">
                    <div class="form-text text-muted">
                        Avans: kurs na dan profakture (N12). Privremena: kurs ove situacije (D49); odbitak avansa u RSD i dalje ide po N12.
                        <span id="izlaznaKursRsdPreview" class="d-block mt-1"></span>
                    </div>
                </div>

                <div class="col-md-12 text-end">
                    <button class="btn btn-success">Sačuvaj račun i obračun</button>
                </div>
            </div>
        </form>
    </div>
    </div>

    {{-- ================== LISTA SITUACIJA ================== --}}
    @php
        $projectRekapitulacijaJson = collect($projectRekapitulacijaFormRows ?? [])->map(fn ($r) => [
            'naziv' => $r['naziv'] ?? '',
            'locked' => true,
        ])->values();
        $rekapitulacijaIznosiPoSituaciji = $situacije->mapWithKeys(function ($s) {
            return [(string) $s->id => $s->rekapitulacijaStavke->map(fn ($st) => [
                'naziv' => $st->naziv,
                'iznos' => (float) $st->iznos,
            ])->values()->all()];
        });
    @endphp
    <script type="application/json" id="projectRekapitulacijaJson">@json($projectRekapitulacijaJson)</script>
    <script type="application/json" id="situacijeRekapitulacijaIznosiJson">@json($rekapitulacijaIznosiPoSituaciji)</script>
    <script type="application/json" id="privremeneSplitsJson">@json(\App\Support\SituacijaRekapitulacijaStavkeSync::runningSplits($situacije))</script>

    <h5 class="mb-3">Postojeći izlazni računi</h5>
    <table class="table table-sm table-bordered">
        <thead class="table-light">
            <tr>
                <th>Datum</th>
                <th>Tip računa</th>
                <th>Tip obligacije</th>
                <th>Naziv</th>
                <th>Broj projekta</th>
                <th>Investitor</th>
                <th>% Radova</th>
                <th>Datum prometa</th>
                <th>Valuta</th>
                <th>Vrednost situacije</th>
                <th>Rekapitulacija</th>
                <th>Kategorija</th>
                <th>Dokument</th>
                <th>Excel obračun</th>
                <th>Akcije</th>
            </tr>
        </thead>
        <tbody>
            @forelse($situacije as $s)
            @php
                $valutaSituacije = $s->ugovor_investitor_id
                    ? ($ugovoriInvestitor->firstWhere('id', $s->ugovor_investitor_id)?->valutaKod() ?? ($s->valuta ?: 'RSD'))
                    : ($s->valuta ?: ($ugovor?->valutaKod() ?? 'RSD'));
                $obrJson = is_array($s->obracun_json) ? $s->obracun_json : [];
                $imaObracun = in_array($s->tip ?? '', ['avans', 'privremena', 'konacna'], true);
                $opisObracuna = $obrJson['opis'] ?? null;
                if (!$opisObracuna && $imaObracun && !empty($obracunSaldo['columns'])) {
                    foreach ($obracunSaldo['columns'] as $obrCol) {
                        if ((int) ($obrCol['id'] ?? 0) === (int) $s->id) {
                            $opisObracuna = $obrCol['opis'] ?? null;
                            break;
                        }
                    }
                }
            @endphp
            <tr>
                <td>{{ $s->datum?->format('d.m.Y') ?? 'N/A' }}</td>
                <td>{{ $s->tip ?? '—' }}</td>
                <td>
                    {{ $s->tipRacunaLabel() }}
                    @if($s->resolvedTipRacuna() === 'ugovor' && $s->ugovor_investitor_id)
                        <br><small class="text-muted">#{{ $s->ugovor_investitor_id }}</small>
                    @elseif($s->resolvedTipRacuna() === 'anex' && $s->anex_ugovor_investitor_id)
                        <br><small class="text-muted">aneks #{{ $s->anex_ugovor_investitor_id }}</small>
                    @elseif($s->resolvedTipRacuna() === 'dopunska_ponuda' && $s->dinamikaIzvodjenja)
                        <br><small class="text-muted">{{ $s->dinamikaIzvodjenja->sifra ?? ('#' . $s->dinamika_izvodjenja_id) }}</small>
                    @endif
                </td>
                <td>{{ $s->naziv }}</td>
                <td>{{ $s->broj_projekta ?? ($project->zavodni_broj ?? '-') }}</td>
                <td>{{ $s->investitor?->naziv ?? 'N/A' }}</td>
                <td>{{ $s->procenat_izvedenih_radova ? $s->procenat_izvedenih_radova . '%' : 'N/A' }}</td>
                <td>{{ $s->datum_prometa?->format('d.m.Y') ?? 'N/A' }}</td>
                <td>{{ $valutaSituacije }}</td>
                <td>
                    @php
                        $vrednostBruto = isset($obrJson['bruto']) ? (float) $obrJson['bruto'] : ($s->vrednost !== null ? (float) $s->vrednost : null);
                        $zaNaplatuPrikaz = (float) ($obrJson['za_naplatu'] ?? 0);
                    @endphp
                    @if($vrednostBruto !== null)
                        {{ \App\Support\SituacijaObracunHelper::formatIznosValuta($vrednostBruto, $valutaSituacije) }}
                        @if($imaObracun && abs($zaNaplatuPrikaz) > 0.0001 && abs($zaNaplatuPrikaz - $vrednostBruto) > 0.01)
                            <div class="small text-muted">za naplatu: {{ \App\Support\SituacijaObracunHelper::formatIznosValuta($zaNaplatuPrikaz, $valutaSituacije) }}</div>
                        @endif
                    @else
                        N/A
                    @endif
                </td>
                <td class="small">
                    @php
                        $rekapStavke = $s->rekapitulacijaStavke
                            ->filter(fn ($st) => trim((string) $st->naziv) !== '' && (float) $st->iznos != 0.0)
                            ->values();
                        $rekapCount = $rekapStavke->count();
                        $rekapSum = (float) $rekapStavke->sum('iznos');
                        $rekapDetailsId = 'rekapDetalj' . $s->id;
                    @endphp
                    @if($rekapCount > 0)
                        <button class="btn btn-link btn-sm p-0 text-decoration-none" type="button"
                                data-bs-toggle="collapse" data-bs-target="#{{ $rekapDetailsId }}"
                                aria-expanded="false">
                            {{ $rekapCount }} {{ $rekapCount === 1 ? 'stavka' : 'stavke' }}
                            @if($rekapSum != 0.0)
                                · {{ \App\Support\SituacijaObracunHelper::formatIznosValuta($rekapSum, $valutaSituacije) }}
                            @endif
                        </button>
                        <div class="collapse" id="{{ $rekapDetailsId }}">
                            <ul class="list-unstyled mb-0 mt-1">
                                @foreach($rekapStavke as $st)
                                    <li>{{ $st->naziv }}: {{ \App\Support\SituacijaObracunHelper::formatIznosValuta((float) $st->iznos, $valutaSituacije) }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td>
                    {{ $s->grupaRadova?->naziv ?? '' }}
                    / {{ $s->vrstaRadova?->naziv ?? '' }}
                    / {{ $s->pozicijaRadova?->naziv ?? '' }}
                </td>
                <td>
                    @if($s->file_path)
                    <a href="{{ Storage::url($s->file_path) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                        Preuzmi
                    </a>
                    @else
                    <span class="text-muted">-</span>
                    @endif
                </td>
                <td>
                    @if(in_array($s->tip ?? '', ['privremena', 'konacna'], true))
                        <a href="{{ route('situacija-izlazna.obracun-excel-download', [$project, $s]) }}"
                           class="btn btn-sm btn-outline-success"
                           title="{{ $s->obracun_excel_drive_path ? 'Drive: ' . $s->obracun_excel_drive_path : 'Generiši i preuzmi Excel' }}">
                            Excel
                        </a>
                        @if($s->obracun_excel_drive_path)
                            <div class="small text-muted text-truncate" style="max-width:8rem;" title="{{ $s->obracun_excel_drive_path }}">Drive</div>
                        @endif
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td class="text-nowrap">
                    <button type="button"
                        class="btn btn-sm btn-outline-warning edit-izlazna-btn mb-1"
                        data-bs-toggle="modal"
                        data-bs-target="#editIzlaznaModal"
                        data-id="{{ $s->id }}"
                        data-tip="{{ $s->tip ?? '' }}"
                        data-tip-racuna="{{ $s->resolvedTipRacuna() ?? '' }}"
                        data-naziv="{{ e($s->naziv) }}"
                        data-bar="{{ e($s->bar ?? '') }}"
                        data-datum="{{ $s->datum?->format('Y-m-d') ?? '' }}"
                        data-datum-izdavanja="{{ $s->datum_izdavanja?->format('Y-m-d') ?? '' }}"
                        data-datum-prometa="{{ $s->datum_prometa?->format('Y-m-d') ?? '' }}"
                        data-valuta="{{ $valutaSituacije }}"
                        data-procenat="{{ $s->procenat_izvedenih_radova ?? '' }}"
                        data-vrednost="{{ $s->vrednost !== null ? (float) $s->vrednost : '' }}"
                        data-vrednost-izvor="{{ $s->vrednost_izvor ?? 'rucno' }}"
                        data-kurs-eur-rsd="{{ $obrJson['kurs_eur_rsd'] ?? '' }}"
                        data-opis="{{ e($s->opis ?? '') }}"
                        data-ugovor-investitor-id="{{ $s->ugovor_investitor_id ?? '' }}"
                        data-anex-ugovor-investitor-id="{{ $s->anex_ugovor_investitor_id ?? '' }}"
                        data-dinamika-id="{{ $s->dinamika_izvodjenja_id ?? '' }}"
                        data-has-file="{{ $s->file_path ? '1' : '0' }}"
                    >
                        Izmeni
                    </button>
                    <form method="POST"
                        action="{{ route('situacija-izlazna.destroy', [$project, $s]) }}"
                        class="d-inline"
                        onsubmit="return confirm('Obrisati ovu situaciju? (stavke rekapitulacije projekta ostaju)');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger mb-1">Izbriši</button>
                    </form>
                    @if($imaObracun)
                    <form method="POST" action="{{ route('situacija.izlazna.generateInvoice', $project) }}" class="d-inline">
                        @csrf
                        <input type="hidden" name="situacija_id" value="{{ $s->id }}">
                        <button type="submit" class="btn btn-sm btn-primary mb-1" title="Preuzmi Word dokument iz sačuvanog obračuna">Generiši Word</button>
                    </form>
                    @endif
                    <button type="button" class="btn btn-sm btn-outline-primary generate-invoice-btn mb-1"
                        data-bs-toggle="modal"
                        data-bs-target="#generateInvoiceModal"
                        data-id="{{ $s->id }}"
                        data-tip="{{ $s->tip ?? '' }}"
                        data-datum="{{ $s->datum?->format('Y-m-d') }}"
                        data-naziv="{{ htmlspecialchars($s->naziv, ENT_QUOTES) }}"
                        data-bar="{{ $s->bar ?? '' }}"
                        data-broj="{{ $s->broj_projekta ?? $project->zavodni_broj ?? '' }}"
                        data-projectname="{{ htmlspecialchars($project->name, ENT_QUOTES) }}"
                        data-datum-izdavanja="{{ $s->datum_izdavanja?->format('Y-m-d') ?? '' }}"
                        data-datum-prometa="{{ $s->datum_prometa?->format('Y-m-d') ?? '' }}"
                        data-ugovor-investitor-id="{{ $s->ugovor_investitor_id ?? '' }}"
                        data-vrednost="{{ $s->vrednost ?? 0 }}"
                    >
                        Modal
                    </button>
                </td>
            </tr>
            @if($imaObracun)
            <tr class="table-light">
                <td colspan="13" class="small py-2">
                    <span class="fw-semibold text-muted">Obračun:</span>
                    @if(!empty($opisObracuna))
                        {{ $opisObracuna }}
                    @elseif(!empty($obrJson))
                        Vrednost {{ \App\Support\SituacijaObracunHelper::formatIznosValuta((float)($obrJson['bruto'] ?? $s->vrednost ?? 0), $valutaSituacije) }},
                        za naplatu {{ \App\Support\SituacijaObracunHelper::formatIznosValuta((float)($obrJson['za_naplatu'] ?? $obrJson['bruto'] ?? $s->vrednost ?? 0), $valutaSituacije) }}.
                        @if(($s->tip ?? '') === 'privremena')
                            (opravdan avans i zadržavanje ostalo — u koloni Avans)
                        @endif
                    @else
                        <span class="text-muted">Nema sačuvanog detalja — izmenite i sačuvajte situaciju da se ponovo izračuna.</span>
                    @endif
                </td>
            </tr>
            @endif
            @empty
            <tr>
                <td colspan="15" class="text-center text-muted">Nema situacija</td>
            </tr>
            @endforelse
        </tbody>
    </table>
        </div>
</div>

<!-- Modal: izmena postojeće izlazne situacije -->
<div class="modal fade" id="editIzlaznaModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <form id="editIzlaznaForm" method="POST" action="" enctype="multipart/form-data" class="modal-content">
            @csrf
            @method('PUT')
            <div class="modal-header">
                <h5 class="modal-title">Izmena izlazne situacije</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">
                    Ispravite vrednost i ostala polja ako su pogrešno sačuvani (npr. format broja).
                    Vrednost možete uneti kao <code>1234.56</code> ili <code>1.234,56</code>.
                </p>
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label mb-1"><small>Tip računa</small></label>
                        <select name="tip" id="edit_izlazna_tip" class="form-control">
                            <option value="">(nije definisano)</option>
                            <option value="racun">Račun</option>
                            <option value="avans">Avans</option>
                            <option value="privremena">Privremena</option>
                            <option value="konacna">Konačna</option>
                        </select>
                    </div>
                    <div class="col-md-9">
                        <label class="form-label mb-1"><small>Naziv računa</small></label>
                        <input type="text" name="naziv" id="edit_izlazna_naziv" class="form-control" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1"><small>Broj računa</small></label>
                        <input type="text" name="bar" id="edit_izlazna_bar" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1"><small>Datum situacije</small></label>
                        <input type="date" name="datum" id="edit_izlazna_datum" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1"><small>Datum izdavanja</small></label>
                        <input type="date" name="datum_izdavanja" id="edit_izlazna_datum_izdavanja" class="form-control">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1"><small>Datum prometa</small></label>
                        <input type="date" name="datum_prometa" id="edit_izlazna_datum_prometa" class="form-control">
                        <div class="form-text text-muted" id="editIzlaznaValutaPlacanjaHint"></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1"><small>Valuta (sa ugovora)</small></label>
                        <input type="hidden" name="valuta" id="edit_izlazna_valuta" value="{{ $ugovor?->valutaKod() ?? 'RSD' }}">
                        <input type="text" id="edit_izlazna_valuta_prikaz" class="form-control" value="{{ $ugovor?->valutaKod() ?? 'RSD' }}" readonly style="background-color: #e9ecef;">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label mb-1"><small>% izvedenih radova</small></label>
                        <input type="number" step="0.01" min="0" max="100" name="procenat_izvedenih_radova" id="edit_izlazna_procenat" class="form-control">
                    </div>
                    <div class="col-md-4" id="editIzlaznaVrednostBox">
                        <label class="form-label mb-1" for="edit_izlazna_vrednost" id="edit_izlazna_vrednost_label"><small>Vrednost situacije</small></label>
                        <input type="text" inputmode="decimal" name="vrednost" id="edit_izlazna_vrednost" class="form-control" placeholder="0">
                        <div class="form-text text-muted" id="edit_izlazna_vrednost_hint"></div>
                    </div>
                    @include('situacija.izlazna.partials.rekapitulacija-stavke-fields', [
                        'prefix' => 'edit',
                        'ugovorGrupeRadova' => $ugovorGrupeRadova ?? collect(),
                        'initialRows' => $projectRekapitulacijaFormRows ?? [],
                        'prethodnaKumulativ' => 0,
                        'valutaRekap' => $ugovor?->valutaKod() ?? 'EUR',
                        'ugovor' => $ugovor ?? null,
                        'obracunSaldo' => $obracunSaldo ?? null,
                    ])
                    <div class="col-md-4" id="editIzlaznaKursBox" style="display:none;">
                        <label class="form-label mb-1"><small>Kurs NBS (EUR→RSD)</small></label>
                        <input type="text" inputmode="decimal" name="kurs_eur_rsd" id="edit_izlazna_kurs" class="form-control" placeholder="117,0000">
                    </div>
                    @include('situacija.izlazna.partials.tip-racuna-fields', [
                        'prefix' => 'edit',
                        'tipRacunaValue' => '',
                        'ugovorId' => '',
                        'anexId' => '',
                        'dinamikaId' => '',
                    ])
                    <div class="col-12">
                        <label class="form-label mb-1"><small>Napomena / opis</small></label>
                        <textarea name="opis" id="edit_izlazna_opis" rows="2" class="form-control"></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label mb-1"><small>Nova datoteka (opciono)</small></label>
                        <input type="file" name="file" class="form-control">
                        <div class="form-text" id="edit_izlazna_file_hint">—</div>
                        <div class="form-text text-muted">Maks. 100 MB</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                <button type="submit" class="btn btn-primary">Sačuvaj izmene</button>
            </div>
        </form>
    </div>
</div>

<!-- Invoice generation modal -->
<div class="modal fade" id="generateInvoiceModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <form id="generateInvoiceForm" method="POST" action="{{ route('situacija.izlazna.generateInvoice', $project) }}">
                @csrf
                <input type="hidden" name="situacija_id" id="invoice_situacija_id" value="">
                <div class="modal-header">
                    <h5 class="modal-title">Generiši fakturu</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label"><small>Tip fakture</small></label>
                            <select id="invoice_type" name="invoice_type" class="form-control">
                                <option value="avans">Avans</option>
                                <option value="privremena">Privremena</option>
                                <option value="konacna">Konačna</option>
                                <option value="racun">Račun</option>
                            </select>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label"><small>Datum izdavanja</small></label>
                            <input type="date" id="invoice_datum_izdavanja" name="datum_izdavanja" class="form-control" value="{{ date('Y-m-d') }}">
                        </div>

                        <div class="col-md-3">
                            <label class="form-label"><small>Datum prometa</small></label>
                            <input type="date" id="invoice_datum_prometa" name="datum_prometa" class="form-control">
                            <div class="form-text text-muted" id="invoiceValutaPlacanjaHint"></div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label"><small>Naziv računa</small></label>
                            <input type="text" id="invoice_naziv" name="naziv_situacije" class="form-control" readonly>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label"><small>Broj računa</small></label>
                            <input type="text" id="invoice_bar" name="bar" class="form-control" readonly>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label"><small>Naziv projekta</small></label>
                            <input type="text" id="invoice_project" name="project_name" class="form-control" readonly>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label"><small>Mesto</small></label>
                            <input type="text" id="invoice_mesto" name="mesto" class="form-control" value="Beograd">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-bordered" id="invoice_items_table">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:50px">Br.</th>
                                    <th>Opis</th>
                                    <th style="width:160px">Ukupno bez PDVa</th>
                                    <th style="width:120px">PDV (%)</th>
                                    <th style="width:160px">Ukupno sa PDVom</th>
                                    <th style="width:80px"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- rows added by JS -->
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex gap-2 mb-3">
                        <button type="button" id="addInvoiceRow" class="btn btn-sm btn-outline-secondary">Dodaj red</button>
                        <button type="button" id="resetInvoiceRows" class="btn btn-sm btn-outline-warning">Očisti redove</button>
                    </div>

                    <div class="mt-3 text-end">
                        <div><strong>Ukupno bez PDVa:</strong> <span id="invoice_summary_bez">0.00</span></div>
                        <div><strong>PDV ukupno:</strong> <span id="invoice_summary_pdv">0.00</span></div>
                        <div><strong>Ukupno sa PDVom:</strong> <span id="invoice_summary_sa">0.00</span></div>
                    </div>

                    <input type="hidden" name="total_bezpdv" id="invoice_total_bezpdv" value="0">
                    <input type="hidden" name="total_pdv" id="invoice_total_pdv" value="0">
                    <input type="hidden" name="total_sa_pdv" id="invoice_total_sa" value="0">

                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                    <button type="submit" class="btn btn-primary">Preuzmi Word</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const editIzlaznaModal = document.getElementById('editIzlaznaModal');
    const editIzlaznaForm = document.getElementById('editIzlaznaForm');
    const updateUrlTemplate = @json(url('/situacija-izlazna/' . $project->id . '/__ID__'));

    function setEditField(id, value) {
        const el = document.getElementById(id);
        if (!el) return;
        el.value = value ?? '';
    }

    function syncTipRacunaPanels(prefix) {
        prefix = prefix || '';
        const idPrefix = prefix !== '' ? prefix + '_' : '';
        const select = document.getElementById(idPrefix + 'tip_racuna');
        if (!select) return;

        document.querySelectorAll('.tip-racuna-panel[data-prefix="' + prefix + '"]').forEach(function (el) {
            el.style.display = 'none';
        });

        const value = select.value;
        let panelClass = null;
        if (value === 'ugovor') panelClass = 'tip-racuna-ugovor';
        else if (value === 'anex') panelClass = 'tip-racuna-anex';
        else if (value === 'dopunska_ponuda') panelClass = 'tip-racuna-dopunska';

        if (panelClass) {
            const panel = document.querySelector('.' + panelClass + '[data-prefix="' + prefix + '"]');
            if (panel) panel.style.display = '';
        }
    }

    document.querySelectorAll('.tip-racuna-select').forEach(function (sel) {
        sel.addEventListener('change', function () {
            syncTipRacunaPanels(sel.dataset.prefix || '');
        });
        syncTipRacunaPanels(sel.dataset.prefix || '');
    });

    if (editIzlaznaModal && editIzlaznaForm) {
        editIzlaznaModal.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn || !btn.classList.contains('edit-izlazna-btn')) return;

            const id = btn.getAttribute('data-id') || '';
            editIzlaznaForm.action = updateUrlTemplate.replace('__ID__', encodeURIComponent(id));

            setEditField('edit_izlazna_tip', btn.getAttribute('data-tip'));
            setEditField('edit_izlazna_naziv', btn.getAttribute('data-naziv'));
            setEditField('edit_izlazna_bar', btn.getAttribute('data-bar'));
            setEditField('edit_izlazna_datum', btn.getAttribute('data-datum'));
            setEditField('edit_izlazna_datum_izdavanja', btn.getAttribute('data-datum-izdavanja'));
            const prometaSaved = btn.getAttribute('data-datum-prometa');
            const prometaEl = document.getElementById('edit_izlazna_datum_prometa');
            if (prometaEl) {
                delete prometaEl.dataset.userEdited;
                prometaEl.value = prometaSaved || podrazumevaniPrometa(
                    btn.getAttribute('data-datum-izdavanja') || '',
                    btn.getAttribute('data-datum') || ''
                );
            }
            updateValutaPlacanjaHint(
                document.getElementById('editIzlaznaValutaPlacanjaHint'),
                prometaEl?.value || '',
                btn.getAttribute('data-ugovor-investitor-id')
            );
            setEditField('edit_izlazna_valuta', btn.getAttribute('data-valuta') || defaultValutaKod);
            const editValutaPrikaz = document.getElementById('edit_izlazna_valuta_prikaz');
            if (editValutaPrikaz) {
                editValutaPrikaz.value = btn.getAttribute('data-valuta') || defaultValutaKod;
            }
            setEditField('edit_izlazna_procenat', btn.getAttribute('data-procenat'));

            const kursAttr = btn.getAttribute('data-kurs-eur-rsd');
            const kursEl = document.getElementById('edit_izlazna_kurs');
            if (kursEl) {
                if (kursAttr !== null && kursAttr !== '') {
                    const kn = parseFloat(kursAttr);
                    kursEl.value = Number.isFinite(kn) ? kn.toFixed(4).replace('.', ',') : kursAttr;
                } else {
                    kursEl.value = '';
                }
            }
            syncEditKursBoxVisibility();

            const vrednost = btn.getAttribute('data-vrednost');
            const vEl = document.getElementById('edit_izlazna_vrednost');
            if (vEl) {
                if (vrednost !== null && vrednost !== '') {
                    const n = parseFloat(vrednost);
                    vEl.value = Number.isFinite(n) ? formatSrAmount(n) : vrednost;
                } else {
                    vEl.value = '';
                }
            }

            let rekapStavke = [];
            try {
                const projectRows = JSON.parse(document.getElementById('projectRekapitulacijaJson')?.textContent || '[]');
                const iznosiMap = JSON.parse(document.getElementById('situacijeRekapitulacijaIznosiJson')?.textContent || '{}');
                const situacijaIznosi = iznosiMap[String(id)] || iznosiMap[id] || [];
                const iznosByNaziv = {};
                situacijaIznosi.forEach(function (st) {
                    const key = (st.naziv || '').toLowerCase().trim();
                    if (key) iznosByNaziv[key] = st.iznos;
                });
                rekapStavke = projectRows.map(function (r) {
                    const key = (r.naziv || '').toLowerCase().trim();
                    const iz = iznosByNaziv[key];
                    return {
                        naziv: r.naziv || '',
                        iznos: iz != null && iz > 0 ? iz : '',
                        locked: true,
                    };
                });
            } catch (e) { rekapStavke = []; }
            setRekapitulacijaRows('edit', rekapStavke);
            try {
                const splits = JSON.parse(document.getElementById('privremeneSplitsJson')?.textContent || '{}');
                const current = splits[String(id)] || splits[id] || {};
                setPrethodnaKumulativForPanel('edit', current.prethodna || 0);
            } catch (e) {
                setPrethodnaKumulativForPanel('edit', 0);
            }
            syncRekapitulacijaPanel('edit');
            syncEditVrednostFieldVisibility();

            setEditField('edit_izlazna_opis', btn.getAttribute('data-opis'));
            setEditField('edit_tip_racuna', btn.getAttribute('data-tip-racuna'));
            setEditField('edit_ugovor_investitor_id', btn.getAttribute('data-ugovor-investitor-id'));
            setEditField('edit_anex_ugovor_investitor_id', btn.getAttribute('data-anex-ugovor-investitor-id'));
            setEditField('edit_dinamika_izvodjenja_id', btn.getAttribute('data-dinamika-id'));
            syncTipRacunaPanels('edit');

            const fileHint = document.getElementById('edit_izlazna_file_hint');
            if (fileHint) {
                fileHint.textContent = btn.getAttribute('data-has-file') === '1'
                    ? 'Postoji priložen dokument — novi fajl ga zamenjuje.'
                    : 'Trenutno nema priloženog dokumenta.';
            }
        });
    }

    const psitLookupUrl = @json(route('situacija-izlazna.psit-lookup', $project));
    const psitListUrl = @json(route('situacija-izlazna.psit-list', $project));
    const obracunPreviewUrl = @json(route('situacija-izlazna.obracun-preview', $project));
    const defaultUgovorId = @json($ugovor?->id);
    const ugovoriKpi = @json($ugovoriKpi ?? []);
    const hasInvestitor = @json((bool) $investitor);
    const obracunTipovi = ['avans', 'privremena', 'konacna'];
    const defaultValutaKod = @json($ugovor?->valutaKod() ?? 'RSD');

    function formatSrAmount(value, maxDecimals = 2) {
        let n;
        if (typeof value === 'number') {
            n = value;
        } else {
            const raw = String(value ?? '').trim().replace(/\s/g, '');
            if (raw === '') return '';
            n = parseFloat(raw.replace(/\./g, '').replace(',', '.'));
        }
        if (!Number.isFinite(n)) return '';

        const fixed = n.toFixed(maxDecimals);
        const parts = fixed.split('.');
        const intPart = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        const decPart = (parts[1] || '').replace(/0+$/, '');

        return decPart ? intPart + ',' + decPart : intPart;
    }

    function parseVrednostNumber(value) {
        const raw = String(value || '').trim();
        if (raw === '') return '';
        const n = parseFloat(raw.replace(/\s/g, '').replace(/\./g, '').replace(',', '.'));
        return Number.isFinite(n) ? String(n) : '';
    }

    function rekapitulacijaPanelEl(prefix) {
        const id = (prefix ? prefix + '_' : '') + 'rekapitulacijaPanel';
        return document.getElementById(id);
    }

    function rekapitulacijaRowsEl(prefix) {
        const id = (prefix ? prefix + '_' : '') + 'rekapitulacijaRows';
        return document.getElementById(id);
    }

    function parseRekapitulacijaIznos(raw) {
        const n = parseVrednostNumber(raw || '');
        if (n === '') return 0;
        const x = parseFloat(n);
        return Number.isFinite(x) ? x : 0;
    }

    function sumRekapitulacijaRows(prefix) {
        const tbody = rekapitulacijaRowsEl(prefix);
        if (!tbody) return 0;
        let sum = 0;
        tbody.querySelectorAll('[data-rekapitulacija-row]').forEach(function (row) {
            const inp = row.querySelector('.rekapitulacija-iznos-input');
            sum += parseRekapitulacijaIznos(inp?.value || '');
        });
        return sum;
    }

    function prethodnaKumulativForPanel(prefix) {
        const panel = rekapitulacijaPanelEl(prefix);
        const raw = panel?.getAttribute('data-prethodna-kumulativ') || '0';
        const n = parseFloat(raw);
        return Number.isFinite(n) ? n : 0;
    }

    function setPrethodnaKumulativForPanel(prefix, value) {
        const panel = rekapitulacijaPanelEl(prefix);
        if (panel) {
            panel.setAttribute('data-prethodna-kumulativ', String(value || 0));
        }
        updateRekapitulacijaSum(prefix);
    }

    function updateRekapitulacijaSum(prefix) {
        const sumEl = document.getElementById((prefix ? prefix + '_' : '') + 'rekapitulacijaSum');
        const sum = sumRekapitulacijaRows(prefix);
        const prethodna = prethodnaKumulativForPanel(prefix);
        const period = Math.max(0, sum - prethodna);
        const panel = rekapitulacijaPanelEl(prefix);
        const valuta = (panel?.getAttribute('data-valuta') || izlaznaValutaEl?.value || 'EUR').toUpperCase();
        const withValuta = function (n) { return formatSrAmount(n) + '\u00a0' + valutaSuffix(valuta); };
        if (sumEl) sumEl.textContent = withValuta(sum);
        const prethodnaEl = document.querySelector('[data-rekapitulacija-prethodna][data-prefix="' + (prefix || '') + '"]');
        const periodEl = document.querySelector('[data-rekapitulacija-period][data-prefix="' + (prefix || '') + '"]');
        if (prethodnaEl) prethodnaEl.textContent = withValuta(prethodna);
        if (periodEl) periodEl.textContent = withValuta(period);
    }

    function reindexRekapitulacijaRows(prefix) {
        const tbody = rekapitulacijaRowsEl(prefix);
        if (!tbody) return;
        tbody.querySelectorAll('[data-rekapitulacija-row]').forEach(function (row, index) {
            const naziv = row.querySelector('input[name*="[naziv]"]');
            const iznos = row.querySelector('input[name*="[iznos]"]');
            const locked = row.querySelector('input[name*="[locked]"]');
            if (naziv) naziv.name = 'rekapitulacija_stavke[' + index + '][naziv]';
            if (iznos) iznos.name = 'rekapitulacija_stavke[' + index + '][iznos]';
            if (locked) locked.name = 'rekapitulacija_stavke[' + index + '][locked]';
        });
    }

    function rowHasRekapitulacijaContent(row) {
        const naziv = (row.querySelector('input[name*="[naziv]"]')?.value || '').trim();
        const iznos = (row.querySelector('.rekapitulacija-iznos-input')?.value || '').trim();
        return naziv !== '' || iznos !== '';
    }

    function ensureTrailingEmptyRow(prefix) {
        const tbody = rekapitulacijaRowsEl(prefix);
        if (!tbody) return;
        const rows = tbody.querySelectorAll('[data-rekapitulacija-row]');
        if (!rows.length) {
            addRekapitulacijaRow(prefix, '', '', false);
            return;
        }
        const last = rows[rows.length - 1];
        if (rowHasRekapitulacijaContent(last)) {
            addRekapitulacijaRow(prefix, '', '', false);
        }
    }

    function addRekapitulacijaRow(prefix, naziv, iznos, locked) {
        const tbody = rekapitulacijaRowsEl(prefix);
        if (!tbody) return;
        const index = tbody.querySelectorAll('[data-rekapitulacija-row]').length;
        const isLocked = !!locked;
        const tr = document.createElement('tr');
        tr.setAttribute('data-rekapitulacija-row', '');
        if (isLocked) tr.setAttribute('data-rekapitulacija-locked', '1');
        const removeCell = isLocked
            ? '<td class="text-center"></td>'
            : '<td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger" data-rekapitulacija-remove>&times;</button></td>';
        const readonlyAttr = isLocked ? ' readonly class="form-control form-control-sm bg-light"' : ' class="form-control form-control-sm"';
        const hiddenLocked = isLocked
            ? '<input type="hidden" name="rekapitulacija_stavke[' + index + '][locked]" value="1">'
            : '';
        tr.innerHTML =
            '<td><input type="text"' + readonlyAttr + ' name="rekapitulacija_stavke[' + index + '][naziv]" placeholder="Naziv stavke">' + hiddenLocked + '</td>' +
            '<td><input type="text" inputmode="decimal" class="form-control form-control-sm rekapitulacija-iznos-input" name="rekapitulacija_stavke[' + index + '][iznos]" placeholder="—"></td>' +
            removeCell;
        const nazivInp = tr.querySelector('input[name*="[naziv]"]');
        const iznosInp = tr.querySelector('.rekapitulacija-iznos-input');
        if (nazivInp && naziv) nazivInp.value = naziv;
        if (iznosInp && iznos != null && iznos !== '') {
            const n = parseFloat(iznos);
            iznosInp.value = Number.isFinite(n) ? formatSrAmount(n) : String(iznos);
        }
        tbody.appendChild(tr);
        bindRekapitulacijaRow(tr, prefix);
        updateRekapitulacijaSum(prefix);
    }

    function bindRekapitulacijaRow(row, prefix) {
        if (row.getAttribute('data-rekapitulacija-locked') === '1') {
            return;
        }
    }

    function initRekapitulacijaRows(prefix) {
        const tbody = rekapitulacijaRowsEl(prefix);
        if (!tbody) return;
        tbody.querySelectorAll('[data-rekapitulacija-row]').forEach(function (row) {
            bindRekapitulacijaRow(row, prefix);
        });
        ensureTrailingEmptyRow(prefix);
        updateRekapitulacijaSum(prefix);
    }

    function syncRekapitulacijaPanel(prefix) {
        updateRekapitulacijaSum(prefix);
    }

    function setRekapitulacijaRows(prefix, rows) {
        const tbody = rekapitulacijaRowsEl(prefix);
        if (!tbody) return;
        tbody.innerHTML = '';
        const list = Array.isArray(rows) ? rows : [];
        if (!list.length) {
            addRekapitulacijaRow(prefix, '', '', false);
        } else {
            list.forEach(function (row) {
                addRekapitulacijaRow(prefix, row.naziv || '', row.iznos ?? '', !!row.locked);
            });
        }
        ensureTrailingEmptyRow(prefix);
        updateRekapitulacijaSum(prefix);
    }

    document.addEventListener('click', function (e) {
        const addBtn = e.target.closest('[data-rekapitulacija-add]');
        if (addBtn) {
            e.preventDefault();
            const prefix = addBtn.dataset.prefix || '';
            addRekapitulacijaRow(prefix, '', '', false);
            reindexRekapitulacijaRows(prefix);
            ensureTrailingEmptyRow(prefix);
            if (prefix === '') {
                scheduleObracunPreview();
            }
            return;
        }

        const removeBtn = e.target.closest('[data-rekapitulacija-remove]');
        if (removeBtn) {
            e.preventDefault();
            const row = removeBtn.closest('[data-rekapitulacija-row]');
            if (!row || row.getAttribute('data-rekapitulacija-locked') === '1') return;
            const panel = row.closest('[data-rekapitulacija-panel]');
            const prefix = panel?.dataset.prefix || '';
            const tbody = rekapitulacijaRowsEl(prefix);
            const rows = tbody?.querySelectorAll('[data-rekapitulacija-row]') || [];
            if (rows.length <= 1) {
                const nazivInp = row.querySelector('input[name*="[naziv]"]');
                const iznosInp = row.querySelector('.rekapitulacija-iznos-input');
                if (nazivInp) nazivInp.value = '';
                if (iznosInp) iznosInp.value = '';
                updateRekapitulacijaSum(prefix);
                if (prefix === '') {
                    scheduleObracunPreview();
                }
                return;
            }
            row.remove();
            reindexRekapitulacijaRows(prefix);
            ensureTrailingEmptyRow(prefix);
            updateRekapitulacijaSum(prefix);
            if (prefix === '') {
                scheduleObracunPreview();
            }
            return;
        }

        const prefillBtn = e.target.closest('[data-rekapitulacija-prefill-grupe]');
        if (prefillBtn) {
            e.preventDefault();
            const prefix = prefillBtn.dataset.prefix || '';
            const jsonEl = document.getElementById((prefix ? prefix + '_' : '') + 'rekapitulacijaGrupeJson');
            if (!jsonEl) return;
            let grupe = [];
            try { grupe = JSON.parse(jsonEl.textContent || '[]'); } catch (err) { grupe = []; }
            const tbody = rekapitulacijaRowsEl(prefix);
            grupe.forEach(function (g) {
                const key = (g.naziv || '').toLowerCase().trim();
                const exists = Array.from(tbody?.querySelectorAll('[data-rekapitulacija-row]') || []).some(function (existingRow) {
                    return (existingRow.querySelector('input[name*="[naziv]"]')?.value || '').toLowerCase().trim() === key;
                });
                if (!exists) addRekapitulacijaRow(prefix, g.naziv || '', '', false);
            });
            reindexRekapitulacijaRows(prefix);
            ensureTrailingEmptyRow(prefix);
            syncRekapitulacijaPanel(prefix);
        }
    });

    document.addEventListener('input', function (e) {
        const row = e.target.closest('[data-rekapitulacija-row]');
        if (!row) return;
        const panel = row.closest('[data-rekapitulacija-panel]');
        if (!panel) return;
        const prefix = panel.dataset.prefix || '';
        if (e.target.matches('.rekapitulacija-iznos-input') || e.target.matches('input[name*="[naziv]"]')) {
            if (row.getAttribute('data-rekapitulacija-locked') !== '1') {
                ensureTrailingEmptyRow(prefix);
            }
            updateRekapitulacijaSum(prefix);
            if (prefix === '') {
                scheduleObracunPreview();
            }
        }
    });

    initRekapitulacijaRows('');
    initRekapitulacijaRows('edit');

    const izlaznaTipEl = document.getElementById('izlaznaTip');
    const izlaznaProcenatEl = document.getElementById('izlaznaProcenat');
    const izlaznaVrednostEl = document.getElementById('izlaznaVrednost');
    const izlaznaValutaEl = document.getElementById('izlaznaValuta');
    const izlaznaUgovorEl = document.getElementById('izlaznaUgovorInvestitorId');
    const obracunPreviewBox = document.getElementById('obracunPreviewBox');
    const obracunPreviewRows = document.getElementById('obracunPreviewRows');
    const obracunPreviewErrors = document.getElementById('obracunPreviewErrors');
    const obracunPreviewOpis = document.getElementById('obracunPreviewOpis');
    const izlaznaKursBox = document.getElementById('izlaznaKursBox');
    const izlaznaKursEl = document.getElementById('izlaznaKursEurRsd');
    const izlaznaKursPreview = document.getElementById('izlaznaKursRsdPreview');
    const izlaznaVrednostLabel = document.getElementById('izlaznaVrednostLabel');
    const izlaznaVrednostHint = document.getElementById('izlaznaVrednostHint');
    const editIzlaznaKursBox = document.getElementById('editIzlaznaKursBox');
    let obracunPreviewTimer = null;
    let vrednostRucnoEdit = false;
    let vrednostProgramski = false;
    let procenatRucnoEdit = false;
    let lastObracunPreview = null;

    function currentUgovorKpi() {
        const id = String(izlaznaUgovorEl?.value || defaultUgovorId || '');
        return ugovoriKpi[id] || null;
    }

    function roundMoney(n) {
        const x = Number(n);
        if (!Number.isFinite(x)) return 0;
        return Math.round(x * 100) / 100;
    }

    function applyAvansAmountFromProcenat() {
        const kpi = currentUgovorKpi();
        const ugovoreno = Number(kpi?.ugovoreno || 0);
        const proc = parseFloat(String(izlaznaProcenatEl?.value || '').replace(',', '.'));
        const usedProc = Number.isFinite(proc) ? proc : Number(kpi?.avans_procenat || 0);
        const iznos = ugovoreno > 0 && usedProc > 0 ? roundMoney(ugovoreno * usedProc / 100) : 0;
        if (izlaznaVrednostEl && !vrednostRucnoEdit) {
            if (iznos > 0) {
                setVrednost(iznos);
            } else {
                vrednostProgramski = true;
                izlaznaVrednostEl.value = '';
                vrednostProgramski = false;
            }
        }
        return { ugovoreno, usedProc, iznos, valuta: kpi?.valuta || 'RSD' };
    }

    function applyAvansFromUgovor() {
        const tip = (izlaznaTipEl?.value || '').trim();
        const procLabel = document.getElementById('izlaznaProcenatLabel');
        const procHint = document.getElementById('izlaznaProcenatHint');
        const kpi = currentUgovorKpi();

        if (tip !== 'avans') {
            if (procLabel) procLabel.innerHTML = '<small>% izvedenih radova</small>';
            if (procHint) procHint.textContent = 'Opciono. Bruto i za naplatu računaju se iz rekapitulacije pri čuvanju.';
            return;
        }

        if (procLabel) procLabel.innerHTML = '<small>Avans (%)</small>';
        const avansProc = Number(kpi?.avans_procenat || 0);
        if (izlaznaProcenatEl && !procenatRucnoEdit) {
            izlaznaProcenatEl.value = avansProc > 0 ? String(avansProc) : '';
        }

        const calc = applyAvansAmountFromProcenat();
        if (procHint) {
            if (calc.usedProc > 0 && calc.ugovoreno > 0) {
                procHint.textContent = 'Sa ugovora investitora: ' + calc.usedProc + '% × '
                    + formatSrAmount(calc.ugovoreno) + ' ' + calc.valuta
                    + ' = ' + formatSrAmount(calc.iznos) + ' ' + calc.valuta;
            } else if (!(calc.ugovoreno > 0)) {
                procHint.textContent = 'Ugovorena vrednost na ugovoru investitora nije uneta.';
            } else {
                procHint.textContent = 'Na ugovoru investitora nije unet Avans (%). Unesite procenat ručno.';
            }
        }
    }

    function danaOdPrometaZaUgovor(ugovorId) {
        const id = String(ugovorId || defaultUgovorId || '');
        const kpi = ugovoriKpi[id];
        const d = kpi?.dana_od_datuma_prometa;
        if (d === null || d === undefined || d === '') return null;
        const n = parseInt(d, 10);
        return Number.isFinite(n) ? n : null;
    }

    function addDaysToIso(isoDate, days) {
        if (!isoDate || days == null || !Number.isFinite(days)) return isoDate || '';
        const d = new Date(isoDate + 'T12:00:00');
        d.setDate(d.getDate() + days);
        return d.toISOString().slice(0, 10);
    }

    function podrazumevaniPrometa(isoIzd, isoSituacije) {
        return isoSituacije || isoIzd || '';
    }

    function formatDatumHint(iso) {
        if (!iso) return '';
        const p = iso.split('-');
        if (p.length !== 3) return iso;
        return p[2] + '.' + p[1] + '.' + p[0];
    }

    function updateValutaPlacanjaHint(hintEl, prometaIso, ugovorId) {
        if (!hintEl) return;
        const dana = danaOdPrometaZaUgovor(ugovorId);
        if (dana == null) {
            hintEl.textContent = '';
            return;
        }
        if (!prometaIso) {
            hintEl.textContent = 'Rok plaćanja (ugovor investitora, za datum prometa): ' + dana + ' dana';
            return;
        }
        const valuta = addDaysToIso(prometaIso, dana);
        hintEl.textContent = 'Valuta plaćanja (ugovor investitora): ' + formatDatumHint(valuta)
            + ' — ' + dana + ' dana za datum prometa (' + formatDatumHint(prometaIso) + ')';
    }

    function syncCreateDatumPrometa() {
        const sitEl = document.getElementById('izlaznaDatum');
        const izdEl = document.getElementById('izlaznaDatumIzdavanja');
        const prometaEl = document.getElementById('izlaznaDatumPrometa');
        const sit = sitEl?.value || '';
        const izd = izdEl?.value || '';

        if (sit && izdEl && izdEl.dataset.userEdited !== '1' && !izd) {
            izdEl.value = sit;
        }

        if (!prometaEl || prometaEl.dataset.userEdited === '1') {
            updateValutaPlacanjaHint(
                document.getElementById('izlaznaValutaPlacanjaHint'),
                prometaEl?.value || '',
                izlaznaUgovorEl?.value
            );
            return;
        }

        prometaEl.value = podrazumevaniPrometa(izdEl?.value || izd, sit);
        updateValutaPlacanjaHint(
            document.getElementById('izlaznaValutaPlacanjaHint'),
            prometaEl.value,
            izlaznaUgovorEl?.value
        );
    }

    function syncEditDatumPrometa() {
        const sitEl = document.getElementById('edit_izlazna_datum');
        const izdEl = document.getElementById('edit_izlazna_datum_izdavanja');
        const prometaEl = document.getElementById('edit_izlazna_datum_prometa');
        const sit = sitEl?.value || '';
        const izd = izdEl?.value || '';

        if (sit && izdEl && izdEl.dataset.userEdited !== '1' && !izd) {
            izdEl.value = sit;
        }

        if (!prometaEl || prometaEl.dataset.userEdited === '1') {
            updateValutaPlacanjaHint(
                document.getElementById('editIzlaznaValutaPlacanjaHint'),
                prometaEl?.value || '',
                document.getElementById('edit_ugovor_investitor_id')?.value
            );
            return;
        }

        prometaEl.value = podrazumevaniPrometa(izdEl?.value || izd, sit);
        updateValutaPlacanjaHint(
            document.getElementById('editIzlaznaValutaPlacanjaHint'),
            prometaEl.value,
            document.getElementById('edit_ugovor_investitor_id')?.value
        );
    }

    function syncInvoiceDatumPrometa(ugovorId, forcePrometa) {
        const prometaEl = document.getElementById('invoice_datum_prometa');
        if (!prometaEl) return;
        if (forcePrometa) {
            prometaEl.value = forcePrometa;
        } else if (prometaEl.dataset.userEdited !== '1') {
            const izd = document.getElementById('invoice_datum_izdavanja')?.value || '';
            prometaEl.value = izd;
        }
        updateValutaPlacanjaHint(
            document.getElementById('invoiceValutaPlacanjaHint'),
            prometaEl.value,
            ugovorId
        );
    }

    ['izlaznaDatumPrometa', 'edit_izlazna_datum_prometa', 'invoice_datum_prometa'].forEach(function (id) {
        const el = document.getElementById(id);
        el?.addEventListener('input', function () { this.dataset.userEdited = '1'; });
    });
    ['izlaznaDatumIzdavanja', 'edit_izlazna_datum_izdavanja'].forEach(function (id) {
        const el = document.getElementById(id);
        el?.addEventListener('input', function () { this.dataset.userEdited = '1'; });
    });

    function bindDatumSituacijeSync(el, syncFn) {
        if (!el) return;
        el.addEventListener('change', syncFn);
        el.addEventListener('input', syncFn);
    }

    bindDatumSituacijeSync(document.getElementById('izlaznaDatum'), syncCreateDatumPrometa);
    bindDatumSituacijeSync(document.getElementById('izlaznaDatumIzdavanja'), syncCreateDatumPrometa);
    bindDatumSituacijeSync(document.getElementById('edit_izlazna_datum'), syncEditDatumPrometa);
    bindDatumSituacijeSync(document.getElementById('edit_izlazna_datum_izdavanja'), syncEditDatumPrometa);

    document.getElementById('izlaznaDatumPrometa')?.addEventListener('input', function () {
        updateValutaPlacanjaHint(
            document.getElementById('izlaznaValutaPlacanjaHint'),
            this.value,
            izlaznaUgovorEl?.value
        );
    });
    document.getElementById('edit_izlazna_datum_prometa')?.addEventListener('input', function () {
        updateValutaPlacanjaHint(
            document.getElementById('editIzlaznaValutaPlacanjaHint'),
            this.value,
            document.getElementById('edit_ugovor_investitor_id')?.value
        );
    });
    document.getElementById('invoice_datum_izdavanja')?.addEventListener('change', function () {
        syncInvoiceDatumPrometa(document.querySelector('.generate-invoice-btn.active-ugovor')?.getAttribute('data-ugovor-investitor-id'));
    });

    function isStranaValuta(valuta) {
        const v = String(valuta || 'RSD').toUpperCase();
        return v === 'EUR' || v === 'USD';
    }

    function parseKursNumber(raw) {
        return parseVrednostNumber(raw);
    }

    function syncVrednostLabel(tip, labelEl, hintEl) {
        const isAvans = tip === 'avans';
        const isRekapTip = tip === 'privremena' || tip === 'konacna';
        if (labelEl) {
            labelEl.innerHTML = '<small>' + (isAvans ? 'Vrednost avansa' : 'Vrednost situacije') + '</small>';
        }
        if (hintEl) {
            if (isRekapTip) {
                hintEl.textContent = 'Ne unosi se ručno — zbir rekapitulacije je ukupno izvedeni; od toga se odbija prethodna, pa formule računaju za naplatu.';
            } else if (isAvans) {
                hintEl.textContent = 'Obračunato odmah: Avans (%) × ugovorena vrednost sa ugovora investitora. Možete korigovati ručno.';
            } else {
                hintEl.textContent = 'Unesite vrednost situacije. Procenat je opciono — služi kao predlog ili informativni kumulativ.';
            }
        }
    }

    function syncVrednostFieldVisibility(tip) {
        const isRekapTip = tip === 'privremena' || tip === 'konacna';
        const box = document.getElementById('izlaznaVrednostBox');
        if (box) {
            box.style.display = isRekapTip ? 'none' : '';
        }
        if (isRekapTip && izlaznaVrednostEl) {
            vrednostProgramski = true;
            izlaznaVrednostEl.value = '';
            vrednostProgramski = false;
            vrednostRucnoEdit = false;
        }
    }

    function syncEditVrednostFieldVisibility() {
        const tip = document.getElementById('edit_izlazna_tip')?.value || '';
        const isRekapTip = tip === 'privremena' || tip === 'konacna';
        const box = document.getElementById('editIzlaznaVrednostBox');
        const hint = document.getElementById('edit_izlazna_vrednost_hint');
        if (box) {
            box.style.display = isRekapTip ? 'none' : '';
        }
        if (hint && isRekapTip) {
            hint.textContent = 'Pri čuvanju zbir rekapitulacije je bruto, formule računaju za naplatu.';
        } else if (hint) {
            hint.textContent = '';
        }
    }

    function syncKursBoxVisibility() {
        const tip = (izlaznaTipEl?.value || '').trim();
        const valuta = izlaznaValutaEl?.value || 'RSD';
        const show = ['avans', 'privremena', 'konacna'].includes(tip) && isStranaValuta(valuta);
        if (izlaznaKursBox) izlaznaKursBox.style.display = show ? '' : 'none';
        syncVrednostLabel(tip, izlaznaVrednostLabel, izlaznaVrednostHint);
        syncVrednostFieldVisibility(tip);
        if (show) updateKursRsdPreview();
    }

    function syncEditKursBoxVisibility() {
        const tip = document.getElementById('edit_izlazna_tip')?.value || '';
        const valuta = document.getElementById('edit_izlazna_valuta')?.value || 'RSD';
        const show = ['avans', 'privremena', 'konacna'].includes(tip) && isStranaValuta(valuta);
        if (editIzlaznaKursBox) editIzlaznaKursBox.style.display = show ? '' : 'none';
        syncVrednostLabel(tip, document.getElementById('edit_izlazna_vrednost_label'), document.getElementById('edit_izlazna_vrednost_hint'));
        syncEditVrednostFieldVisibility();
    }

    function valutaSuffix(valuta) {
        const code = String(valuta || 'RSD').toUpperCase();
        if (code === 'EUR') return '€';
        if (code === 'USD') return 'USD';
        return 'Din.';
    }

    function fmtKpiAmount(amount, valuta) {
        const x = parseFloat(amount);
        if (!Number.isFinite(x)) return '—';
        return formatSrAmount(x) + '\u00a0' + valutaSuffix(valuta);
    }

    function fmtMoneyValuta(n, valuta) {
        const x = parseFloat(n);
        if (!Number.isFinite(x)) return '—';
        return formatSrAmount(x) + '\u00a0' + valutaSuffix(valuta || izlaznaValutaEl?.value || 'EUR');
    }

    function updateKpiFromUgovor() {
        const id = String(izlaznaUgovorEl?.value || defaultUgovorId || '');
        const kpi = ugovoriKpi[id];
        if (!kpi) return;

        const elU = document.getElementById('kpiUgovoreno');
        const elF = document.getElementById('kpiFakturisano');
        const elO = document.getElementById('kpiOstalo');
        const elA = document.getElementById('kpiAvans');
        const elOther = document.getElementById('kpiFakturisanoOther');
        if (elU) elU.textContent = fmtKpiAmount(kpi.ugovoreno, kpi.valuta);
        if (elF) elF.textContent = fmtKpiAmount(kpi.fakturisano, kpi.valuta);
        if (elO) elO.textContent = fmtKpiAmount(kpi.ostalo, kpi.valuta);
        if (elA) {
            const avansProc = Number(kpi.avans_procenat || 0);
            const avansIznos = Number(kpi.avans_iznos || 0);
            elA.textContent = avansProc > 0
                ? ('Avans ' + formatSrAmount(avansProc) + '% = ' + fmtKpiAmount(avansIznos, kpi.valuta))
                : '';
        }

        if (elOther) {
            const other = kpi.fakturisano_other || {};
            const keys = Object.keys(other);
            if (!keys.length) {
                elOther.style.display = 'none';
                elOther.textContent = '';
            } else {
                elOther.style.display = '';
                elOther.textContent = 'Ostale valute: ' + keys.map(function (cur) {
                    return fmtKpiAmount(other[cur], cur);
                }).join(' ');
            }
        }

        if (izlaznaValutaEl && kpi.valuta) {
            izlaznaValutaEl.value = kpi.valuta;
            const prikaz = document.getElementById('izlaznaValutaPrikaz');
            if (prikaz) prikaz.value = kpi.valuta;
            document.querySelectorAll('[data-rekapitulacija-panel]').forEach(function (panel) {
                panel.setAttribute('data-valuta', String(kpi.valuta).toUpperCase());
            });
            updateRekapitulacijaSum('');
            updateRekapitulacijaSum('edit');
        }
        syncKursBoxVisibility();
        updateValutaPlacanjaHint(
            document.getElementById('izlaznaValutaPlacanjaHint'),
            document.getElementById('izlaznaDatumPrometa')?.value || '',
            izlaznaUgovorEl?.value
        );
    }

    function fmtMoney(n) {
        const x = parseFloat(n);
        if (!Number.isFinite(x)) return '—';
        return formatSrAmount(x);
    }

    function updateKursRsdPreview() {
        if (!izlaznaKursPreview) return;
        const bruto = parseVrednostNumber(izlaznaVrednostEl?.value || '');
        const kurs = parseKursNumber(izlaznaKursEl?.value || '');
        const zaNaplatu = lastObracunPreview?.za_naplatu ?? bruto;
        if (!bruto || !kurs) {
            izlaznaKursPreview.innerHTML = '';
            return;
        }
        let html = 'Vrednost u RSD: <strong>' + fmtMoney(bruto * kurs) + '</strong>';
        if (Math.abs(zaNaplatu - bruto) > 0.01) {
            html += ' · za naplatu: <strong>' + fmtMoney(zaNaplatu * kurs) + '</strong>';
        }
        izlaznaKursPreview.innerHTML = html;
    }

    function renderObracunPreview(data) {
        if (!obracunPreviewBox || !obracunPreviewRows) return;
        const obr = data.obracun || {};
        const errors = data.errors || [];
        const tip = (izlaznaTipEl?.value || '').trim();

        if (!obracunTipovi.includes(tip)) {
            obracunPreviewBox.style.display = 'none';
            return;
        }

        obracunPreviewBox.style.display = '';
        if (obracunPreviewErrors) {
            if (errors.length) {
                obracunPreviewErrors.style.display = '';
                obracunPreviewErrors.textContent = errors.join(' ');
            } else {
                obracunPreviewErrors.style.display = 'none';
                obracunPreviewErrors.textContent = '';
            }
        }

        const fields = tip === 'avans'
            ? [
                ['Vrednost avansa', obr.bruto],
                ['Za naplatu', obr.za_naplatu],
            ]
            : [
                ['Ukupno izvedeni bez PDV-a', obr.kumulativ],
                ['Odbija se prethodna', obr.prethodna],
                ['Radovi po ovoj situaciji', obr.bruto],
                ['Odbija se avans', obr.odbitak_avans_iznos],
                ['Za uplatu posle avansa', (Number(obr.bruto || 0) - Number(obr.odbitak_avans_iznos || 0))],
                ['Zadržava se depozit', obr.depozit_iznos ?? obr.retencija],
                ['Za uplatu', obr.za_naplatu],
            ];

        lastObracunPreview = obr;

        obracunPreviewRows.innerHTML = fields.map(function (pair) {
            return '<div class="col-md-2 col-6"><span class="text-muted">' + pair[0] + ':</span> <strong>' + fmtMoneyValuta(pair[1]) + '</strong></div>';
        }).join('');

        const tipNow = (izlaznaTipEl?.value || '').trim();
        if (obr.bruto != null && izlaznaVrednostEl && !vrednostRucnoEdit && tipNow !== 'privremena' && tipNow !== 'konacna') {
            setVrednost(obr.bruto);
        }

        updateKursRsdPreview();

        if (obracunPreviewOpis) {
            if (obr.opis) {
                obracunPreviewOpis.style.display = '';
                obracunPreviewOpis.textContent = obr.opis;
            } else {
                obracunPreviewOpis.style.display = 'none';
                obracunPreviewOpis.textContent = '';
            }
        }
    }

    function appendRekapitulacijaToQuery(qs, prefix) {
        const tbody = rekapitulacijaRowsEl(prefix || '');
        if (!tbody) return 0;
        let i = 0;
        tbody.querySelectorAll('[data-rekapitulacija-row]').forEach(function (row) {
            const naziv = (row.querySelector('input[name*="[naziv]"]')?.value || '').trim();
            const iznos = (row.querySelector('.rekapitulacija-iznos-input')?.value || '').trim();
            if (!naziv && !iznos) return;
            qs.set('rekapitulacija_stavke[' + i + '][naziv]', naziv);
            qs.set('rekapitulacija_stavke[' + i + '][iznos]', iznos);
            i++;
        });
        if (i > 0) {
            qs.set('vrednost_izvor', 'rekapitulacija');
        }
        return sumRekapitulacijaRows(prefix || '');
    }

    async function fetchObracunPreview() {
        const tip = (izlaznaTipEl?.value || '').trim();
        if (!obracunTipovi.includes(tip)) {
            if (obracunPreviewBox) obracunPreviewBox.style.display = 'none';
            return;
        }

        const proc = (izlaznaProcenatEl?.value || '').trim();
        const vred = parseVrednostNumber(izlaznaVrednostEl?.value || '');
        const isRekapTip = tip === 'privremena' || tip === 'konacna';
        const rekapSum = isRekapTip ? sumRekapitulacijaRows('') : 0;
        if (isRekapTip && proc === '' && !(rekapSum > 0)) {
            if (obracunPreviewBox) obracunPreviewBox.style.display = 'none';
            return;
        }

        const qs = new URLSearchParams({ tip: tip });
        const ugovorId = izlaznaUgovorEl?.value || defaultUgovorId;
        if (ugovorId) qs.set('ugovor_investitor_id', String(ugovorId));
        if (proc !== '') qs.set('procenat_izvedenih_radova', proc);
        if (isRekapTip) {
            appendRekapitulacijaToQuery(qs, '');
        } else if (vred !== '' && (vrednostRucnoEdit || tip !== 'avans')) {
            qs.set('vrednost', formatSrAmount(parseFloat(vred)));
        }

        try {
            const res = await fetch(obracunPreviewUrl + '?' + qs.toString(), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await res.json().catch(() => ({}));
            renderObracunPreview(payload);
        } catch (e) {
            console.error(e);
        }
    }

    function scheduleObracunPreview() {
        clearTimeout(obracunPreviewTimer);
        obracunPreviewTimer = setTimeout(fetchObracunPreview, 350);
    }

    izlaznaUgovorEl?.addEventListener('change', function () {
        updateKpiFromUgovor();
        if ((izlaznaTipEl?.value || '').trim() === 'avans') {
            procenatRucnoEdit = false;
            vrednostRucnoEdit = false;
            applyAvansFromUgovor();
        }
        syncCreateDatumPrometa();
        scheduleObracunPreview();
    });
    izlaznaTipEl?.addEventListener('change', function () {
        vrednostRucnoEdit = false;
        procenatRucnoEdit = false;
        applyAvansFromUgovor();
        syncKursBoxVisibility();
        syncRekapitulacijaPanel('');
        scheduleObracunPreview();
    });
    izlaznaValutaEl?.addEventListener('change', syncKursBoxVisibility);
    izlaznaKursEl?.addEventListener('input', updateKursRsdPreview);
    izlaznaProcenatEl?.addEventListener('input', function () {
        if ((izlaznaTipEl?.value || '').trim() === 'avans') {
            procenatRucnoEdit = true;
            if (!vrednostRucnoEdit) {
                applyAvansFromUgovor();
            }
        }
        scheduleObracunPreview();
    });
    izlaznaVrednostEl?.addEventListener('input', function () {
        if (!vrednostProgramski) {
            vrednostRucnoEdit = (izlaznaVrednostEl.value || '').trim() !== '';
            updateKursRsdPreview();
            scheduleObracunPreview();
        }
    });
    izlaznaVrednostEl?.addEventListener('blur', function () {
        formatVrednostFieldOnBlur(izlaznaVrednostEl);
    });
    document.getElementById('edit_izlazna_vrednost')?.addEventListener('blur', function () {
        formatVrednostFieldOnBlur(this);
    });
    updateKpiFromUgovor();
    applyAvansFromUgovor();
    syncKursBoxVisibility();
    syncRekapitulacijaPanel('');
    document.getElementById('edit_izlazna_tip')?.addEventListener('change', function () {
        syncEditKursBoxVisibility();
        syncRekapitulacijaPanel('edit');
        syncEditVrednostFieldVisibility();
    });
    const brojInput = document.getElementById('izlaznaBroj');
    const btnPsit = document.getElementById('btnPsitLookupIzlazna');
    const psitSelect = document.getElementById('psitInvoiceSelectIzlazna');
    const psitStatus = document.getElementById('psitLookupStatusIzlazna');

    function setPsitStatus(msg, isError) {
        if (!psitStatus) return;
        psitStatus.textContent = msg || '';
        psitStatus.className = 'form-text ' + (isError ? 'text-danger' : 'text-success');
    }

    function hidePsitSelect() {
        if (!psitSelect) return;
        psitSelect.style.display = 'none';
        psitSelect.innerHTML = '<option value="">— Izaberite postojeći izlazni račun —</option>';
    }

    function showPsitSelect(items) {
        if (!psitSelect) return;
        psitSelect.innerHTML = '<option value="">— Izaberite postojeći izlazni račun —</option>';
        (items || []).forEach(function (it) {
            const opt = document.createElement('option');
            opt.value = it.bar || '';
            opt.textContent = it.label || it.bar || '';
            psitSelect.appendChild(opt);
        });
        psitSelect.style.display = items && items.length ? 'block' : 'none';
    }

    function fillField(selector, value) {
        const el = document.querySelector(selector);
        if (!el || value === undefined || value === null || value === '') return;
        el.value = value;
        el.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function formatVrednostInput(value) {
        return formatSrAmount(value);
    }

    function formatVrednostFieldOnBlur(el) {
        if (!el || vrednostProgramski) return;
        const parsed = parseVrednostNumber(el.value);
        if (parsed === '') return;
        el.value = formatSrAmount(parseFloat(parsed));
    }

    function setVrednost(value) {
        const el = izlaznaVrednostEl;
        if (!el) return;
        const formatted = formatVrednostInput(value);
        if (formatted === '') return;
        vrednostProgramski = true;
        el.value = formatted;
        updateKursRsdPreview();
        vrednostProgramski = false;
    }

    function renderPsitPreview(psitFields) {
        const container = document.getElementById('psitPreviewIzlazna');
        const dl = document.getElementById('psitPreviewListIzlazna');
        if (!container || !dl) return;

        dl.innerHTML = '';
        const entries = Object.entries(psitFields || {});
        if (!entries.length) {
            container.style.display = 'none';
            return;
        }

        entries.forEach(function ([label, value]) {
            if (value === undefined || value === null || value === '') return;
            const dt = document.createElement('dt');
            dt.className = 'col-sm-4 col-md-3 text-muted';
            dt.textContent = label;
            const dd = document.createElement('dd');
            dd.className = 'col-sm-8 col-md-9 mb-1';
            dd.textContent = String(value);
            dl.appendChild(dt);
            dl.appendChild(dd);
        });

        container.style.display = dl.children.length ? 'block' : 'none';
    }

    function hidePsitPreview() {
        renderPsitPreview({});
    }

    async function fetchPsitInvoiceList() {
        if (!hasInvestitor) {
            setPsitStatus('Projekat nema investitora na ugovoru.', true);
            hidePsitSelect();
            return;
        }
        setPsitStatus('Učitavam listu izlaznih faktura…', false);
        if (btnPsit) btnPsit.disabled = true;
        try {
            const qs = new URLSearchParams({ godina: String(new Date().getFullYear()) });
            const res = await fetch(`${psitListUrl}?${qs.toString()}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await res.json().catch(() => ({}));
            if (!res.ok || !payload.ok) {
                setPsitStatus(payload.message || 'Lista nije dostupna.', true);
                hidePsitSelect();
                return;
            }
            const items = payload.items || [];
            if (!items.length) {
                setPsitStatus(payload.message || 'Nema izlaznih faktura za investitora.', true);
                hidePsitSelect();
                return;
            }
            showPsitSelect(items);
            setPsitStatus('Izaberite račun iz liste ili unesite broj ručno.', false);
        } catch (e) {
            console.error(e);
            setPsitStatus('Greška pri učitavanju liste.', true);
            hidePsitSelect();
        } finally {
            if (btnPsit) btnPsit.disabled = false;
        }
    }

    async function loadFromPsit() {
        if (!hasInvestitor) {
            setPsitStatus('Projekat nema investitora na ugovoru.', true);
            return;
        }
        const broj = (brojInput?.value || '').trim();
        if (!broj) {
            await fetchPsitInvoiceList();
            return;
        }
        hidePsitSelect();
        setPsitStatus('Pretraga izlaznog računa u PSIT…', false);
        if (btnPsit) btnPsit.disabled = true;
        const brojUnet = broj;
        try {
            const qs = new URLSearchParams({ bar: broj });
            const res = await fetch(`${psitLookupUrl}?${qs.toString()}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const payload = await res.json().catch(() => ({}));
            if (!res.ok || !payload.ok) {
                hidePsitPreview();
                setPsitStatus(payload.message || 'Izlazni račun nije pronađen u PSIT.', true);
                return;
            }
            const d = payload.data || {};
            if (brojInput) {
                brojInput.value = brojUnet;
            }
            const nazivEl = document.getElementById('izlaznaNaziv');
            if (nazivEl) {
                const naziv = (d.naziv || '').trim();
                nazivEl.value = naziv !== '' ? naziv : (brojUnet ? ('Izlazna situacija br. ' + brojUnet) : '');
            }
            fillField('select[name="tip"]', d.tip);
            fillField('input[name="datum_izdavanja"]', d.datum_izdavanja);
            fillField('input[name="datum"]', d.datum);
            fillField('input[name="datum_prometa"]', d.datum_prometa || d.datum_naplate);
            const prometaEl = document.getElementById('izlaznaDatumPrometa');
            if (prometaEl) delete prometaEl.dataset.userEdited;
            syncCreateDatumPrometa();
            updateKpiFromUgovor();
            const iznos = d.vrednost ?? d.duguje ?? d.potrazuje ?? d.vrednost_ukupno;
            setVrednost(iznos);
            fillField('textarea[name="opis"]', d.opis);
            renderPsitPreview(payload.psit || {});
            setPsitStatus('Podaci učitani iz PSIT (izlazni račun).', false);
        } catch (e) {
            console.error(e);
            setPsitStatus('Greška pri povezivanju sa PSIT.', true);
        } finally {
            if (btnPsit) btnPsit.disabled = false;
        }
    }

    btnPsit?.addEventListener('click', loadFromPsit);
    brojInput?.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            loadFromPsit();
        }
    });
    brojInput?.addEventListener('input', function () {
        if ((brojInput.value || '').trim() !== '') {
            hidePsitSelect();
            hidePsitPreview();
        }
    });
    psitSelect?.addEventListener('change', function () {
        const val = (psitSelect.value || '').trim();
        if (!val) return;
        if (brojInput) brojInput.value = val;
        hidePsitSelect();
        loadFromPsit();
    });

    const modalEl = document.getElementById('generateInvoiceModal');
    const modal = modalEl ? new bootstrap.Modal(modalEl) : null;

    function addRow(index, opis = '', bezpdv = '', pdv = '') {
        const tbody = document.querySelector('#invoice_items_table tbody');
        const tr = document.createElement('tr');
        tr.innerHTML = `
            <td class="text-center">${index}</td>
            <td><input type="text" name="items[${index}][opis]" class="form-control" value="${opis}"></td>
            <td><input type="number" step="0.01" name="items[${index}][bezpdv]" class="form-control" value="${bezpdv}"></td>
            <td><input type="number" step="0.01" name="items[${index}][pdv]" class="form-control" value="${pdv}"></td>
            <td><input type="number" step="0.01" name="items[${index}][sa_pdv]" class="form-control" readonly></td>
            <td class="text-center"><button type="button" class="btn btn-sm btn-danger remove-row">×</button></td>
        `;
        tbody.appendChild(tr);
        recalcRow(tr);
        updateTotals();
    }

    function recalcRow(tr) {
        const bezInput = tr.querySelector('input[name$="[bezpdv]"]');
        const pdvInput = tr.querySelector('input[name$="[pdv]"]');
        const saInput = tr.querySelector('input[name$="[sa_pdv]"]');
        const bez = parseFloat(bezInput.value) || 0;
        const pdv = parseFloat(pdvInput.value) || 0;
        const sa = bez + (bez * pdv / 100);
        saInput.value = sa.toFixed(2);
    }

    function updateTotals() {
        const rows = document.querySelectorAll('#invoice_items_table tbody tr');
        let totalBez = 0;
        let totalPdv = 0;
        let totalSa = 0;
        rows.forEach(tr => {
            const bez = parseFloat(tr.querySelector('input[name$="[bezpdv]"]').value) || 0;
            const pdvPct = parseFloat(tr.querySelector('input[name$="[pdv]"]').value) || 0;
            const pdvAmount = bez * pdvPct / 100;
            const sa = bez + pdvAmount;
            totalBez += bez;
            totalPdv += pdvAmount;
            totalSa += sa;
        });
        document.getElementById('invoice_summary_bez').textContent = formatSrAmount(totalBez);
        document.getElementById('invoice_summary_pdv').textContent = formatSrAmount(totalPdv);
        document.getElementById('invoice_summary_sa').textContent = formatSrAmount(totalSa);
        document.getElementById('invoice_total_bezpdv').value = totalBez.toFixed(2);
        document.getElementById('invoice_total_pdv').value = totalPdv.toFixed(2);
        document.getElementById('invoice_total_sa').value = totalSa.toFixed(2);
    }

    function resetRows(count, prefillValue = null) {
        const tbody = document.querySelector('#invoice_items_table tbody');
        tbody.innerHTML = '';
        if (prefillValue !== null) {
            // privremena: single generic row
            addRow(1, 'Privremena faktura - stanje radova', parseFloat(prefillValue) || 0, 20);
            return;
        }
        for (let i = 1; i <= count; i++) addRow(i, '', '', 20);
    }

    // handle add/remove
    document.getElementById('addInvoiceRow')?.addEventListener('click', function () {
        const tbody = document.querySelector('#invoice_items_table tbody');
        const next = tbody.children.length + 1;
        addRow(next, '', '', 20);
    });

    document.getElementById('resetInvoiceRows')?.addEventListener('click', function () {
        const type = document.getElementById('invoice_type').value;
        resetRows(type === 'privremena' ? 1 : 3);
    });

    // delegate remove and recalc
    document.querySelector('#invoice_items_table tbody')?.addEventListener('click', function (e) {
        if (e.target.classList.contains('remove-row')) {
            e.target.closest('tr').remove();
            // re-number
            [...document.querySelectorAll('#invoice_items_table tbody tr')].forEach((tr, i) => {
                tr.querySelector('td').textContent = i+1;
            });
            updateTotals();
        }
    });

    document.querySelector('#invoice_items_table tbody')?.addEventListener('input', function (e) {
        const tr = e.target.closest('tr');
        if (!tr) return;
        if (e.target.name && (e.target.name.endsWith('[bezpdv]') || e.target.name.endsWith('[pdv]'))) {
            recalcRow(tr);
            updateTotals();
        }
    });

    // open modal and populate
    document.querySelectorAll('.generate-invoice-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const naziv = this.dataset.naziv || '';
            const bar = this.dataset.bar || '';
            const broj = this.dataset.broj || '';
            const projectname = this.dataset.projectname || '';
            const vrednost = this.dataset.vrednost || '';
            const selectedId = parseInt(this.dataset.id || '0');
            const selectedDatum = this.dataset.datum || null;
            const tip = (this.dataset.tip || '').trim();

            const situacijaIdEl = document.getElementById('invoice_situacija_id');
            if (situacijaIdEl) {
                situacijaIdEl.value = selectedId > 0 ? String(selectedId) : '';
            }

            document.getElementById('invoice_naziv').value = naziv;
            document.getElementById('invoice_bar').value = bar;
            document.getElementById('invoice_project').value = projectname;

            const typeSelect = document.getElementById('invoice_type');
            if (typeSelect && tip && ['avans', 'privremena', 'konacna', 'racun'].includes(tip)) {
                typeSelect.value = tip;
            }

            const type = typeSelect?.value || 'privremena';

            const izdEl = document.getElementById('invoice_datum_izdavanja');
            if (izdEl) {
                izdEl.value = this.dataset.datumIzdavanja || this.dataset.datum || izdEl.value;
            }
            document.querySelectorAll('.generate-invoice-btn').forEach(function (b) { b.classList.remove('active-ugovor'); });
            this.classList.add('active-ugovor');
            const prometaEl = document.getElementById('invoice_datum_prometa');
            if (prometaEl) delete prometaEl.dataset.userEdited;
            syncInvoiceDatumPrometa(
                this.dataset.ugovorInvestitorId || defaultUgovorId,
                this.dataset.datumPrometa || null
            );

            if (type === 'privremena') {
                // Build full sequence: contract value, deductions for previous privremena, optional advances,
                // preostalo, 10% holdback, final payable
                const totalContract = parseFloat(vrednost) || 0;
                const tbody = document.querySelector('#invoice_items_table tbody');
                tbody.innerHTML = '';
                let idx = 1;

                // 1) Contract/total row
                addRow(idx++, 'Ukupna vrednost izvedenih radova / Ugovorna vrednost', totalContract.toFixed(2), 0);

                // 2) Previous privremena deductions
                const prevs = (window.situacijeData || []).filter(s => {
                    if (!s) return false;
                    if (s.id === selectedId) return false;
                    if (selectedDatum && s.datum) return s.datum < selectedDatum;
                    return s.id < selectedId;
                }).sort((a,b)=> (a.datum && b.datum) ? (a.datum < b.datum ? 1 : -1) : (a.id < b.id ? 1 : -1));

                prevs.forEach(prev => {
                    const desc = `Odbija se vrednost izvedenih radova po ${prev.naziv} (${prev.bar || '-'})`;
                    addRow(idx++, desc, -(Math.abs(prev.vrednost || 0)).toFixed(2), 0);
                    const lastTr = tbody.lastElementChild;
                    if (lastTr) {
                        lastTr.querySelectorAll('input').forEach(i=> i.readOnly = true);
                        lastTr.classList.add('table-warning');
                    }
                });

                // 3) Optional advances (if window.advancesData exists)
                if (window.advancesData && Array.isArray(window.advancesData)) {
                    window.advancesData.forEach(av => {
                        const desc = `Odbija se uplaćen avans po avansnom računu ${av.broj || ''} od ${av.datum || ''} (po srednjem kursu)`;
                        addRow(idx++, desc, -(Math.abs(av.iznos || 0)).toFixed(2), 0);
                        const lastTr = tbody.lastElementChild;
                        if (lastTr) {
                            lastTr.querySelectorAll('input').forEach(i=> i.readOnly = true);
                            lastTr.classList.add('table-warning');
                        }
                    });
                }

                // compute preostalo = sum of first row + deductions
                let preostalo = 0;
                [...tbody.querySelectorAll('input[name$="[bezpdv]"]')].forEach((inp, i) => {
                    const val = parseFloat(inp.value) || 0;
                    preostalo += val;
                });

                // 4) Preostalo za uplatu po uneti naziv privremene situacije
                addRow(idx++, `Preostalo za uplatu po ${naziv}`, preostalo.toFixed(2), 0);
                const preTr = tbody.lastElementChild;
                if (preTr) { preTr.querySelectorAll('input').forEach(i=> i.readOnly = true); preTr.classList.add('table-info'); }

                // 5) Zadrzava se 10%
                const holdback = parseFloat((preostalo * 0.10).toFixed(2));
                addRow(idx++, 'Zadržava se 10% na ime garancije za dobro izvršenje posla', -(holdback).toFixed(2), 0);
                const holdTr = tbody.lastElementChild;
                if (holdTr) { holdTr.querySelectorAll('input').forEach(i=> i.readOnly = true); holdTr.classList.add('table-warning'); }

                // 6) Final payable
                const finalPayable = parseFloat((preostalo - holdback).toFixed(2));
                addRow(idx++, 'Ukupno za uplatu po situaciji', finalPayable.toFixed(2), 0);
                const finalTr = tbody.lastElementChild;
                if (finalTr) { finalTr.querySelectorAll('input').forEach(i=> i.readOnly = true); finalTr.classList.add('table-success'); }

            } else {
                resetRows(3);
                if (vrednost) {
                    const first = document.querySelector('#invoice_items_table tbody tr');
                    if (first) {
                        first.querySelector('input[name$="[bezpdv]"]').value = parseFloat(vrednost).toFixed(2);
                        recalcRow(first);
                    }
                }
            }

            updateTotals();
            if (modal) modal.show();
        });
    });

    // when invoice type changes, reset rows
    document.getElementById('invoice_type')?.addEventListener('change', function () {
        const type = this.value;
        if (type === 'privremena') {
            // if modal currently open and a situation value exists, use it
            const activeBtn = document.querySelector('.generate-invoice-btn[data-bs-toggle="modal"]');
            resetRows(1);
        } else {
            resetRows(3);
        }
        updateTotals();
    });

    syncCreateDatumPrometa();

});
</script>
@endpush

@endsection

@php
    $situacijeData = $situacije->map(function($it) {
        return [
            'id' => $it->id,
            'naziv' => $it->naziv,
            'bar' => $it->bar,
            'datum' => $it->datum?->format('Y-m-d'),
            'vrednost' => $it->vrednost ?? 0,
        ];
    })->toArray();
@endphp

<script>
// expose situacije data for invoice modal logic
window.situacijeData = @json($situacijeData);
</script>
