@php
    $prefix = $prefix ?? '';
    $idPrefix = $prefix !== '' ? $prefix . '_' : '';
    $tipRacunaValue = $tipRacunaValue ?? '';
    $ugovorId = $ugovorId ?? '';
    $anexId = $anexId ?? '';
    $dinamikaId = $dinamikaId ?? '';
@endphp

<div class="col-md-3">
    <label class="form-label mb-1" for="{{ $idPrefix }}tip_racuna"><small>Tip obligacije</small></label>
    <select name="tip_racuna" id="{{ $idPrefix }}tip_racuna" class="form-control tip-racuna-select" data-prefix="{{ $prefix }}">
        <option value="">— Izaberite —</option>
        <option value="ugovor" @selected($tipRacunaValue === 'ugovor')>Ugovor</option>
        <option value="anex" @selected($tipRacunaValue === 'anex')>Aneks</option>
        <option value="dopunska_ponuda" @selected($tipRacunaValue === 'dopunska_ponuda')>Dopunska ponuda</option>
    </select>
</div>

<div class="col-md-5 tip-racuna-panel tip-racuna-ugovor" data-prefix="{{ $prefix }}" style="display:none;">
    @if($prefix !== '')
    <label class="form-label mb-1" for="{{ $idPrefix }}ugovor_investitor_id"><small>Ugovor investitora</small></label>
    <select name="ugovor_investitor_id" id="{{ $idPrefix }}ugovor_investitor_id" class="form-control">
        <option value="">— Izaberite ugovor —</option>
        @foreach(($ugovoriInvestitor ?? []) as $u)
            <option value="{{ $u->id }}" @selected((string) $ugovorId === (string) $u->id)>
                Ugovor #{{ $u->id }} — {{ optional($u->poslovniPartner)->naziv ?? 'partner' }}
                ({{ $u->valutaKod() }})
            </option>
        @endforeach
    </select>
    @else
        <div class="form-text text-muted">Ugovor za obračun birate iznad (KPI polje).</div>
    @endif
</div>

<div class="col-md-5 tip-racuna-panel tip-racuna-anex" data-prefix="{{ $prefix }}" style="display:none;">
    <label class="form-label mb-1" for="{{ $idPrefix }}anex_ugovor_investitor_id"><small>Aneks investitora</small></label>
    <select name="anex_ugovor_investitor_id" id="{{ $idPrefix }}anex_ugovor_investitor_id" class="form-control">
        <option value="">— Izaberite aneks —</option>
        @foreach(($anexiInvestitor ?? []) as $a)
            <option value="{{ $a->id }}" @selected((string) $anexId === (string) $a->id)>
                Aneks #{{ $a->id }} — Ugovor #{{ $a->ugovor_investitor_id ?? '—' }}
                ({{ $a->valuta_placanja ?? '—' }})
            </option>
        @endforeach
    </select>
    @if(empty($anexiInvestitor) || count($anexiInvestitor) === 0)
        <div class="form-text text-muted">Nema unetih aneksa za investitora na ovom projektu.</div>
    @endif
</div>

<div class="col-md-5 tip-racuna-panel tip-racuna-dopunska" data-prefix="{{ $prefix }}" style="display:none;">
    <label class="form-label mb-1" for="{{ $idPrefix }}dinamika_izvodjenja_id"><small>Dopunska ponuda (stavka dinamike)</small></label>
    @if(($dopunskaPonudaStavke ?? collect())->isNotEmpty())
        <select name="dinamika_izvodjenja_id" id="{{ $idPrefix }}dinamika_izvodjenja_id" class="form-control">
            <option value="">— Izaberite stavku —</option>
            @foreach($dopunskaPonudaStavke as $din)
                @php
                    $kat = implode(' / ', array_filter([
                        optional($din->grupaRadova)->sifra ?? optional($din->grupaRadova)->naziv,
                        optional($din->vrstaRadova)->sifra ?? optional($din->vrstaRadova)->naziv,
                        optional($din->pozicijaRadova)->sifra ?? optional($din->pozicijaRadova)->naziv,
                    ]));
                    $label = trim(($din->sifra ?? '') . ' ' . ($din->opis_radova ?? ''));
                    if ($kat !== '') {
                        $label .= ' — ' . $kat;
                    }
                @endphp
                <option value="{{ $din->id }}" @selected((string) $dinamikaId === (string) $din->id)>
                    #{{ $din->id }} — {{ $label ?: 'Stavka dinamike' }} (v{{ (int) $din->verzija_br }})
                </option>
            @endforeach
        </select>
    @else
        <div class="form-text text-muted">Nema stavki označenih kao dopunska ponuda u dinamici izvođenja.</div>
        <input type="hidden" name="dinamika_izvodjenja_id" id="{{ $idPrefix }}dinamika_izvodjenja_id" value="">
    @endif
</div>
