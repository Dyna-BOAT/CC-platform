@php
  $fmtDate = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d.m.Y') : '—';
  $fmtNum = fn ($v, $dec = 2) => $v === null || $v === '' ? '—' : number_format((float) $v, $dec, ',', '.');
  $summary = $analitika['summary'] ?? null;
@endphp

@if($analitika !== null)
<div class="card border-info mb-3">
  <div class="card-header bg-info-subtle py-2">
    <strong><i class="bi bi-graph-up"></i> Analitika materijala</strong>
    @if($summary)
      <span class="text-muted small ms-2">
        {{ $summary['sifra_artikla'] ?: '—' }} · {{ $summary['naziv_artikla'] ?: '—' }}
      </span>
    @endif
  </div>
  <div class="card-body">
    @if(!$summary)
      <p class="text-muted mb-0">Nema stavki za izabrani materijal i filtere.</p>
    @else
      <div class="row g-3 mb-3">
        <div class="col-md-3 col-6">
          <div class="border rounded p-2 h-100 bg-light">
            <div class="small text-muted">Ukupna količina</div>
            <div class="fw-semibold">{{ $fmtNum($summary['kolicina'], 2) }} {{ $summary['jedinica_mere'] ?: '' }}</div>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="border rounded p-2 h-100 bg-light">
            <div class="small text-muted">Ukupno bez PDV</div>
            <div class="fw-semibold">{{ $fmtNum($summary['bez_pdv']) }} RSD</div>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="border rounded p-2 h-100 bg-light">
            <div class="small text-muted">Ukupno sa PDV</div>
            <div class="fw-semibold">{{ $fmtNum($summary['sa_pdv']) }} RSD</div>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="border rounded p-2 h-100 bg-light">
            <div class="small text-muted">Cena za 1 {{ $summary['jedinica_mere'] ?: 'j.m.' }} (bez PDV)</div>
            <div class="fw-semibold">{{ $fmtNum($summary['prosecna_jed_cena_bez_pdv']) }} RSD</div>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="border rounded p-2 h-100 bg-light">
            <div class="small text-muted">Cena za 1 {{ $summary['jedinica_mere'] ?: 'j.m.' }} (sa PDV)</div>
            <div class="fw-semibold">{{ $fmtNum($summary['prosecna_jed_cena_sa_pdv']) }} RSD</div>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="border rounded p-2 h-100">
            <div class="small text-muted">Broj stavki / dokumenata</div>
            <div class="fw-semibold">{{ $summary['stavki'] }} / {{ $summary['dokumenata'] }}</div>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="border rounded p-2 h-100">
            <div class="small text-muted">Broj partnera</div>
            <div class="fw-semibold">{{ $summary['partnera'] }}</div>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="border rounded p-2 h-100">
            <div class="small text-muted">Prva nabavka</div>
            <div class="fw-semibold">{{ $fmtDate($summary['prvi_datum']) }}</div>
          </div>
        </div>
        <div class="col-md-3 col-6">
          <div class="border rounded p-2 h-100">
            <div class="small text-muted">Poslednja nabavka</div>
            <div class="fw-semibold">{{ $fmtDate($summary['poslednji_datum']) }}</div>
          </div>
        </div>
      </div>

      @if(count($analitika['materials'] ?? []) > 1)
      <h6 class="small text-uppercase text-muted">Pronađene varijante artikla</h6>
      <div class="table-responsive mb-3">
        <table class="table table-sm table-bordered mb-0">
          <thead class="table-light">
            <tr>
              <th>Šifra</th>
              <th>Naziv</th>
              <th class="text-end">Količina</th>
              <th class="text-end">Bez PDV</th>
            </tr>
          </thead>
          <tbody>
            @foreach($analitika['materials'] as $m)
              <tr>
                <td>{{ $m['sifra_artikla'] ?: '—' }}</td>
                <td>{{ $m['naziv_artikla'] ?: '—' }}</td>
                <td class="text-end">{{ $fmtNum($m['kolicina'], 2) }} {{ $m['jedinica_mere'] ?: '' }}</td>
                <td class="text-end">{{ $fmtNum($m['bez_pdv']) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      @endif

      <div class="row g-3">
        <div class="col-lg-6">
          <h6 class="small text-uppercase text-muted">Po poslovnom partneru</h6>
          <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0">
              <thead class="table-light">
                <tr>
                  <th>Partner</th>
                  <th class="text-end">Količina</th>
                  <th class="text-end">Cena / 1 j.m. (bez PDV)</th>
                  <th class="text-end">Bez PDV</th>
                </tr>
              </thead>
              <tbody>
                @forelse($analitika['by_partner'] ?? [] as $p)
                  <tr>
                    <td>
                      <span class="text-nowrap">{{ $p['sifra_partnera'] ?: '—' }}</span><br>
                      <span class="small text-muted">{{ $p['naziv_partnera'] ?: '—' }}</span>
                    </td>
                    <td class="text-end">{{ $fmtNum($p['kolicina'], 2) }}</td>
                    <td class="text-end fw-semibold">{{ $fmtNum($p['prosecna_jed_cena_bez_pdv']) }}</td>
                    <td class="text-end">{{ $fmtNum($p['bez_pdv']) }}</td>
                  </tr>
                @empty
                  <tr><td colspan="4" class="text-muted text-center">—</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </div>
        <div class="col-lg-6">
          <h6 class="small text-uppercase text-muted">Po mesecu (datum izdavanja)</h6>
          <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0">
              <thead class="table-light">
                <tr>
                  <th>Mesec</th>
                  <th class="text-end">Količina</th>
                  <th class="text-end">Cena / 1 j.m. (bez PDV)</th>
                  <th class="text-end">Bez PDV</th>
                </tr>
              </thead>
              <tbody>
                @forelse($analitika['by_month'] ?? [] as $m)
                  <tr>
                    <td>{{ $m['mesec_label'] }}</td>
                    <td class="text-end">{{ $fmtNum($m['kolicina'], 2) }}</td>
                    <td class="text-end fw-semibold">{{ $fmtNum($m['prosecna_jed_cena_bez_pdv']) }}</td>
                    <td class="text-end">{{ $fmtNum($m['bez_pdv']) }}</td>
                  </tr>
                @empty
                  <tr><td colspan="4" class="text-muted text-center">—</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <h6 class="small text-uppercase text-muted mt-3">Istorija po dokumentima (jedinična cena)</h6>
      <div class="table-responsive">
        <table class="table table-sm table-bordered mb-0">
          <thead class="table-light">
            <tr>
              <th>Datum</th>
              <th>Dokument</th>
              <th>Partner</th>
              <th class="text-end">Količina</th>
              <th class="text-end">Jed. cena bez PDV</th>
              <th class="text-end">Bez PDV</th>
              <th class="text-end">Sa PDV</th>
            </tr>
          </thead>
          <tbody>
            @foreach($analitika['documents'] ?? [] as $d)
              <tr>
                <td class="text-nowrap">{{ $fmtDate($d['datum_izdavanja']) }}</td>
                <td>{{ $d['broj_dokumenta'] ?: '—' }}</td>
                <td class="small">{{ $d['naziv_partnera'] ?: '—' }}</td>
                <td class="text-end">{{ $fmtNum($d['kolicina'], 2) }} {{ $d['jedinica_mere'] ?: '' }}</td>
                <td class="text-end">{{ $fmtNum($d['jed_cena_bez_pdv']) }}</td>
                <td class="text-end">{{ $fmtNum($d['bez_pdv']) }}</td>
                <td class="text-end">{{ $fmtNum($d['sa_pdv']) }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </div>
</div>
@endif
