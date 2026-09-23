@php
    $prefix = $prefix ?? '';
    $idPrefix = $prefix !== '' ? $prefix . '_' : '';
    $panelId = $idPrefix . 'rekapitulacijaPanel';
    $rowsId = $idPrefix . 'rekapitulacijaRows';
    $sumId = $idPrefix . 'rekapitulacijaSum';
    $initialRows = $initialRows ?? [];
    $ugovorGrupe = $ugovorGrupeRadova ?? collect();
    $prethodnaKumulativ = (float) ($prethodnaKumulativ ?? 0);
    $valutaRekap = strtoupper((string) ($valutaRekap ?? $obracunSaldo['valuta'] ?? ($ugovor ?? null)?->valutaKod() ?? 'EUR'));
    if (! in_array($valutaRekap, ['EUR', 'USD', 'RSD'], true)) {
        $valutaRekap = 'EUR';
    }
@endphp

<div class="col-12" id="{{ $panelId }}" data-rekapitulacija-panel data-prefix="{{ $prefix }}" data-prethodna-kumulativ="{{ $prethodnaKumulativ }}" data-valuta="{{ $valutaRekap }}">
    <div class="card border-secondary bg-light">
        <div class="card-body py-2 px-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div class="small fw-semibold">Rekapitulacija radova (zajednička za projekat)</div>
                @if($ugovorGrupe->isNotEmpty())
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-rekapitulacija-prefill-grupe data-prefix="{{ $prefix }}">
                        Uvezi nazive iz grupa radova
                    </button>
                @endif
            </div>

            <p class="small text-muted mb-2">
                Nazivi disciplina su <strong>isti za ceo projekat</strong> — postojeći redovi se ne brišu, možete samo <strong>dodati nove</strong>.
                Iznosi i obračun su u <strong>{{ $valutaRekap }}</strong> (ukupno izvedeni do ove situacije). Od zbira se odbija <strong>ukupno sa poslednje prethodne situacije</strong> (F27), ne svaka ranija posebno. Razlika je bruto ove situacije, pa avans i depozit daju za naplatu. Dinari su samo posle kursa.
            </p>

            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-2 bg-white">
                    <thead class="table-light">
                        <tr>
                            <th style="width:55%">Naziv (disciplina / grupa)</th>
                            <th style="width:30%">Iznos ({{ $valutaRekap }})</th>
                            <th style="width:15%"></th>
                        </tr>
                    </thead>
                    <tbody id="{{ $rowsId }}" data-rekapitulacija-rows data-prefix="{{ $prefix }}">
                        @forelse($initialRows as $index => $row)
                            @php $locked = !empty($row['locked']); @endphp
                            <tr data-rekapitulacija-row @if($locked) data-rekapitulacija-locked="1" @endif>
                                <td>
                                    <input type="text" class="form-control form-control-sm {{ $locked ? 'bg-light' : '' }}"
                                           name="rekapitulacija_stavke[{{ $index }}][naziv]"
                                           value="{{ $row['naziv'] ?? '' }}" placeholder="Naziv stavke"
                                           @if($locked) readonly @endif>
                                    @if($locked)
                                        <input type="hidden" name="rekapitulacija_stavke[{{ $index }}][locked]" value="1">
                                    @endif
                                </td>
                                <td>
                                    <input type="text" inputmode="decimal" class="form-control form-control-sm rekapitulacija-iznos-input"
                                           name="rekapitulacija_stavke[{{ $index }}][iznos]"
                                           value="{{ isset($row['iznos']) && $row['iznos'] !== '' && $row['iznos'] !== null ? $row['iznos'] : '' }}" placeholder="—">
                                </td>
                                <td class="text-center">
                                    @unless($locked)
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-rekapitulacija-remove>&times;</button>
                                    @endunless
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
                        @if(!empty($initialRows))
                            @php $newRowIndex = count($initialRows); @endphp
                            <tr data-rekapitulacija-row>
                                <td>
                                    <input type="text" class="form-control form-control-sm"
                                           name="rekapitulacija_stavke[{{ $newRowIndex }}][naziv]" placeholder="Naziv nove discipline">
                                </td>
                                <td>
                                    <input type="text" inputmode="decimal" class="form-control form-control-sm rekapitulacija-iznos-input"
                                           name="rekapitulacija_stavke[{{ $newRowIndex }}][iznos]" placeholder="—">
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-rekapitulacija-remove>&times;</button>
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-primary" data-rekapitulacija-add data-prefix="{{ $prefix }}">+ Dodaj stavku za rekapitulaciju</button>
                <div class="small text-muted text-end">
                    <div>Ukupno izvedeni: <strong id="{{ $sumId }}" data-rekapitulacija-sum data-prefix="{{ $prefix }}">0</strong></div>
                    <div>Prethodna: <strong data-rekapitulacija-prethodna data-prefix="{{ $prefix }}">0</strong></div>
                    <div>Ova situacija: <strong data-rekapitulacija-period data-prefix="{{ $prefix }}">0</strong></div>
                </div>
            </div>
        </div>
    </div>
</div>

@if($ugovorGrupe->isNotEmpty())
<script type="application/json" id="{{ $idPrefix }}rekapitulacijaGrupeJson">@json($ugovorGrupe->map(fn ($g) => ['naziv' => (string) ($g->naziv ?? $g->sifra ?? 'Grupa')])->values())</script>
@endif
