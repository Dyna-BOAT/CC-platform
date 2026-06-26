@php
    $prefix = $prefix ?? '';
    $idPrefix = $prefix !== '' ? $prefix . '_' : '';
    $namePrefix = $prefix !== '' ? $prefix . '_' : '';
    $panelId = $idPrefix . 'rekapitulacijaPanel';
    $rowsId = $idPrefix . 'rekapitulacijaRows';
    $sumId = $idPrefix . 'rekapitulacijaSum';
    $izvorRekapId = $idPrefix . 'vrednost_izvor_rekapitulacija';
    $izvorRucnoId = $idPrefix . 'vrednost_izvor_rucno';
    $stavkeName = $prefix === '' ? 'rekapitulacija_stavke' : 'rekapitulacija_stavke';
    $initialRows = $initialRows ?? [];
    $initialIzvor = $initialIzvor ?? 'rucno';
    $ugovorGrupe = $ugovorGrupeRadova ?? collect();
@endphp

<div class="col-12 {{ $prefix === '' ? '' : '' }}" id="{{ $panelId }}" style="display:none;" data-rekapitulacija-panel data-prefix="{{ $prefix }}">
    <div class="card border-secondary bg-light">
        <div class="card-body py-2 px-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div class="small fw-semibold">Rekapitulacija radova (stavke)</div>
                @if($ugovorGrupe->isNotEmpty())
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-rekapitulacija-prefill-grupe data-prefix="{{ $prefix }}">
                        Uvezi nazive iz grupa radova
                    </button>
                @endif
            </div>

            <div class="mb-2 small">
                <span class="me-3">Vrednost situacije:</span>
                <label class="me-2">
                    <input type="radio" name="vrednost_izvor" id="{{ $izvorRekapId }}" value="rekapitulacija"
                           @checked($initialIzvor === 'rekapitulacija') data-rekapitulacija-izvor data-prefix="{{ $prefix }}">
                    Zbir stavki rekapitulacije
                </label>
                <label>
                    <input type="radio" name="vrednost_izvor" id="{{ $izvorRucnoId }}" value="rucno"
                           @checked($initialIzvor !== 'rekapitulacija') data-rekapitulacija-izvor data-prefix="{{ $prefix }}">
                    Ručni unos bruta
                </label>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-2 bg-white">
                    <thead class="table-light">
                        <tr>
                            <th style="width:55%">Naziv (disciplina / grupa)</th>
                            <th style="width:30%">Iznos</th>
                            <th style="width:15%"></th>
                        </tr>
                    </thead>
                    <tbody id="{{ $rowsId }}" data-rekapitulacija-rows data-prefix="{{ $prefix }}">
                        @forelse($initialRows as $index => $row)
                            <tr data-rekapitulacija-row>
                                <td>
                                    <input type="text" class="form-control form-control-sm"
                                           name="rekapitulacija_stavke[{{ $index }}][naziv]"
                                           value="{{ $row['naziv'] ?? '' }}" placeholder="Naziv stavke">
                                </td>
                                <td>
                                    <input type="text" inputmode="decimal" class="form-control form-control-sm rekapitulacija-iznos-input"
                                           name="rekapitulacija_stavke[{{ $index }}][iznos]"
                                           value="{{ isset($row['iznos']) ? $row['iznos'] : '' }}" placeholder="0">
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-rekapitulacija-remove>&times;</button>
                                </td>
                            </tr>
                        @empty
                            <tr data-rekapitulacija-row>
                                <td>
                                    <input type="text" class="form-control form-control-sm"
                                           name="rekapitulacija_stavke[0][naziv]" placeholder="Naziv stavke">
                                </td>
                                <td>
                                    <input type="text" inputmode="decimal" class="form-control form-control-sm rekapitulacija-iznos-input"
                                           name="rekapitulacija_stavke[0][iznos]" placeholder="0">
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-rekapitulacija-remove>&times;</button>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary" data-rekapitulacija-add data-prefix="{{ $prefix }}">+ Dodaj stavku</button>
                <div class="small">
                    Zbir stavki: <strong id="{{ $sumId }}" data-rekapitulacija-sum data-prefix="{{ $prefix }}">0</strong>
                </div>
            </div>

            <p class="small text-muted mb-0 mt-2">
                Stavke se čuvaju uz ovu situaciju. Excel obračun se automatski snima na Drive projekta pri čuvanju (ako je Drive povezan).
            </p>
        </div>
    </div>
</div>

@if($ugovorGrupe->isNotEmpty())
<script type="application/json" id="{{ $idPrefix }}rekapitulacijaGrupeJson">@json($ugovorGrupe->map(fn ($g) => ['naziv' => (string) ($g->naziv ?? $g->sifra ?? 'Grupa')])->values())</script>
@endif
