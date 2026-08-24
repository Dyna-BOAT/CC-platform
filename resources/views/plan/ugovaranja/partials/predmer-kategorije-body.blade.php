@php
    $embed = $embed ?? false;
    $returnUrl = $returnUrl ?? null;
@endphp
<div class="js-predmer-kat-root">
    @if(! $embed)
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="mb-1">Priprema za izvođenje — predmer → kategorije</h4>
            <p class="text-muted small mb-0">
                Nije deo odobrenja ponude. Ovde se Excel stavke odobrene ponude vežu na šifarnik
                (grupa sa liste, zatim vrsta / pozicija).
                Lista: <strong>#{{ $lista->id }}</strong>
                {{ $lista->poslovniPartner?->naziv ?? $lista->naziv_ponudjaca }}
                @if($lista->grupaRadova)
                    · grupa {{ $lista->grupaRadova->sifra }} {{ $lista->grupaRadova->naziv }}
                @endif
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('plan.odobrena-ponuda.index', $project) }}" class="btn btn-sm btn-outline-secondary">← Ažuriranje odobrene ponude</a>
            <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-sm btn-outline-secondary">Priprema predmera (dinamika)</a>
        </div>
    </div>
    @else
    <p class="text-muted small">
        Excel pozicije ponude vežu se na kategorije radova (grupa sa liste, zatim vrsta / pozicija).
        @if($lista->grupaRadova)
            Grupa: {{ $lista->grupaRadova->sifra }} {{ $lista->grupaRadova->naziv }}.
        @endif
    </p>
    @endif

    @if($extractError)
        <div class="alert alert-warning">
            <strong>
                @if($extractError->reason === 'missing') Nema Excela
                @elseif($extractError->reason === 'not_excel') Fajl nije Excel
                @elseif($extractError->reason === 'corrupt') Excel je oštećen
                @else Excel je prazan
                @endif
            </strong>
            <div>{{ $extractError->getMessage() }}</div>
            @if($extractError->ponuda['url'] ?? null)
                <a href="{{ $extractError->ponuda['url'] }}" target="_blank" rel="noopener" class="small">Otvori fajl</a>
            @endif
        </div>
    @endif

    @if($doc)
        <div class="alert {{ $rows->isNotEmpty() ? 'alert-success' : 'alert-light' }} border py-2 small">
            <strong>Odobrena ponuda:</strong>
            @if($doc->google_file_id)
                <a href="https://drive.google.com/file/d/{{ $doc->google_file_id }}/view" target="_blank" rel="noopener">{{ $doc->filename }}</a>
            @else
                {{ $doc->filename }}
            @endif
            <span class="text-muted">(Excel pozicije, isto kao na Ganttu)</span>
            @if($draft)
                · {{ $rows->count() }} stavki
            @endif
            <form method="POST" action="{{ route('plan.odobrena-ponuda.predmer-kategorije.reload', [$project, $lista]) }}" class="d-inline ms-2">
                @csrf
                @if($returnUrl)
                    <input type="hidden" name="return_url" value="{{ $returnUrl }}">
                @endif
                <button type="submit" class="btn btn-sm btn-outline-primary">Ponovo učitaj Excel</button>
            </form>
        </div>
    @else
        <div class="alert alert-warning">Nema dokumenta na ovoj listi ponuda.</div>
    @endif

    <p class="small text-muted">
        Šifra, opis, jedinica i količina dolaze iz Excela odobrene ponude (isti uvoz kao Gantt).
        Kategorija (grupa sa liste) se dodele ovde po stavci.
    </p>

    @if($rows->isNotEmpty())
        <form method="POST" action="{{ route('plan.odobrena-ponuda.predmer-kategorije.save', [$project, $lista]) }}">
            @csrf
            @if($returnUrl)
                <input type="hidden" name="return_url" value="{{ $returnUrl }}">
            @endif
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-2" style="font-size: 0.85rem;">
                    <thead class="table-light">
                        <tr>
                            <th style="min-width:90px;">Šifra</th>
                            <th style="min-width:220px;">Opis</th>
                            <th>Jed.</th>
                            <th class="text-end" style="min-width:90px;">Ugovoreno</th>
                            <th style="min-width:160px;">Vrsta</th>
                            <th style="min-width:160px;">Pozicija</th>
                            <th style="min-width:140px;">Podpozicija</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $row)
                            @php
                                $rid = (int) $row->id;
                                $gId = (int) ($row->grupa_radova_id ?: $lista->grupa_radova_id);
                                $opis = trim((string) ($row->opis_aktivnosti ?? ''));
                                $napomena = trim((string) ($row->napomene ?? ''));
                                $kolicina = $row->kolicina;
                            @endphp
                            <tr>
                                <td>{{ $row->sifra ?: $row->pozicija_predmera ?: '—' }}</td>
                                <td style="max-width:280px;">
                                    {{ $opis !== '' ? $opis : '—' }}
                                    @if($napomena !== '')
                                        <div class="small text-muted">{{ $napomena }}</div>
                                    @endif
                                    <span class="badge bg-light text-dark">odobrena_ponuda</span>
                                </td>
                                <td>{{ $row->jedinica_mere ?: '—' }}</td>
                                <td class="text-end">
                                    @if($kolicina === null || $kolicina === '')
                                        —
                                    @else
                                        {{ number_format((float) $kolicina, 3, ',', '.') }}
                                    @endif
                                </td>
                                <td>
                                    <input type="hidden" name="rows[{{ $rid }}][grupa_radova_id]" value="{{ $gId }}">
                                    <select name="rows[{{ $rid }}][vrsta_radova_id]" class="form-select form-select-sm js-kat-vrsta">
                                        <option value="">—</option>
                                        @foreach($vrste as $v)
                                            <option value="{{ $v->id }}" @selected((int) $row->vrsta_radova_id === (int) $v->id)>
                                                {{ trim(($v->sifra ? $v->sifra.' ' : '').$v->naziv) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select name="rows[{{ $rid }}][pozicija_radova_id]" class="form-select form-select-sm js-kat-poz">
                                        <option value="">—</option>
                                        @foreach($pozicije as $p)
                                            <option value="{{ $p->id }}" data-vrsta="{{ $p->vrsta_radova_id }}" @selected((int) $row->pozicija_radova_id === (int) $p->id)>
                                                {{ trim(($p->sifra ? $p->sifra.' ' : '').$p->naziv) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                                <td>
                                    <select name="rows[{{ $rid }}][podpozicija_radova_id]" class="form-select form-select-sm js-kat-pod">
                                        <option value="">—</option>
                                        @foreach($podpozicije as $pp)
                                            <option value="{{ $pp->id }}" data-poz="{{ $pp->pozicija_radova_id }}" @selected((int) $row->podpozicija_radova_id === (int) $pp->id)>
                                                {{ trim(($pp->sifra ? $pp->sifra.' ' : '').$pp->naziv) }}
                                            </option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="d-flex gap-2">
                <button type="submit" name="confirm" value="0" class="btn btn-outline-primary">Sačuvaj</button>
                <button type="submit" name="confirm" value="1" class="btn btn-success">Potvrdi povezivanje</button>
            </div>
        </form>
    @elseif(! $extractError && $doc)
        <div class="alert alert-info">Nema učitanih pozicija. Klikni „Ponovo učitaj Excel”.</div>
    @endif
</div>
<script>
    (function (root) {
        if (!root) return;
        root.querySelectorAll('tr').forEach(function (tr) {
            const vrsta = tr.querySelector('.js-kat-vrsta');
            const poz = tr.querySelector('.js-kat-poz');
            const pod = tr.querySelector('.js-kat-pod');
            if (!vrsta || !poz) return;
            function filter() {
                const v = vrsta.value;
                poz.querySelectorAll('option[data-vrsta]').forEach(function (o) {
                    o.hidden = v !== '' && o.getAttribute('data-vrsta') !== v;
                });
                if (poz.selectedOptions[0] && poz.selectedOptions[0].hidden) poz.value = '';
                if (pod) {
                    const p = poz.value;
                    pod.querySelectorAll('option[data-poz]').forEach(function (o) {
                        o.hidden = p !== '' && o.getAttribute('data-poz') !== p;
                    });
                    if (pod.selectedOptions[0] && pod.selectedOptions[0].hidden) pod.value = '';
                }
            }
            vrsta.addEventListener('change', filter);
            poz.addEventListener('change', filter);
            filter();
        });
    })(document.currentScript && document.currentScript.previousElementSibling);
</script>
