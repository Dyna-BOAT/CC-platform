@php
    $prefix = $prefix ?? '';
    $idPrefix = $prefix !== '' ? $prefix . '_' : '';
    $panelId = $idPrefix . 'rekapitulacijaPanel';
    $rowsId = $idPrefix . 'rekapitulacijaRows';
    $sumId = $idPrefix . 'rekapitulacijaSum';
    $initialRows = $initialRows ?? [];
    $ugovorGrupe = $ugovorGrupeRadova ?? collect();
@endphp

<div class="col-12" id="{{ $panelId }}" data-rekapitulacija-panel data-prefix="{{ $prefix }}">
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

            <p class="small text-muted mb-2">
                Dovoljno je uneti <strong>naziv</strong> stavke i sačuvati. Iznosi i bruto vrednost situacije računaju se pri generisanju Word/Excel dokumenta.
            </p>

            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-2 bg-white">
                    <thead class="table-light">
                        <tr>
                            <th style="width:55%">Naziv (disciplina / grupa)</th>
                            <th style="width:30%">Iznos <span class="text-muted fw-normal">(opciono)</span></th>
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
                                           value="{{ isset($row['iznos']) && $row['iznos'] !== '' && $row['iznos'] !== null ? $row['iznos'] : '' }}" placeholder="—">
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
                                           name="rekapitulacija_stavke[0][iznos]" placeholder="—">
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
                <div class="small text-muted">
                    Zbir unetih iznosa: <strong id="{{ $sumId }}" data-rekapitulacija-sum data-prefix="{{ $prefix }}">0</strong>
                    <span class="ms-1">(informativno do generisanja dokumenta)</span>
                </div>
            </div>
        </div>
    </div>
</div>

@if($ugovorGrupe->isNotEmpty())
<script type="application/json" id="{{ $idPrefix }}rekapitulacijaGrupeJson">@json($ugovorGrupe->map(fn ($g) => ['naziv' => (string) ($g->naziv ?? $g->sifra ?? 'Grupa')])->values())</script>
@endif
