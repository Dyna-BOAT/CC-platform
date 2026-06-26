@php
  $fmtNum = fn ($v, $dec = 2) => $v === null || $v === '' ? '—' : number_format((float) $v, $dec, ',', '.');
  $queryExceptPrikaz = collect(request()->query())->except('prikaz')->all();
  $stavkeUrl = route('nabavke.placeni-materijali', array_merge($queryExceptPrikaz, ['prikaz' => 'stavke']));
  $grupisanoUrl = route('nabavke.placeni-materijali', array_merge($queryExceptPrikaz, ['prikaz' => 'grupisano']));
  $groupedTotals = [
      'kolicina' => collect($groupedArticles ?? [])->sum('kolicina'),
      'bez_pdv' => collect($groupedArticles ?? [])->sum('iznos_bez_pdv'),
      'sa_pdv' => collect($groupedArticles ?? [])->sum('iznos_sa_pdv'),
  ];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <div class="small text-muted">
    Artikala (grupisano): <strong>{{ number_format(count($groupedArticles ?? []), 0, ',', '.') }}</strong>
  </div>
  <div class="btn-group btn-group-sm">
    <a href="{{ $grupisanoUrl }}" class="btn {{ ($prikaz ?? 'grupisano') === 'grupisano' ? 'btn-primary' : 'btn-outline-primary' }}">
      Grupisano po artiklu
    </a>
    <a href="{{ $stavkeUrl }}" class="btn {{ ($prikaz ?? 'grupisano') === 'stavke' ? 'btn-primary' : 'btn-outline-primary' }}">
      Pojedinačne stavke
    </a>
  </div>
</div>

<div class="table-responsive border rounded bg-white">
  <table class="table table-sm table-hover align-middle mb-0">
    <thead class="table-light">
      <tr>
        <th>Šifra artikla</th>
        <th>Naziv artikla</th>
        <th class="text-end">Suma (količina)</th>
        <th>Jed. mere</th>
        <th class="text-end">Cena / 1 jed. mere (bez PDV)</th>
        <th class="text-end">Cena / 1 jed. mere (sa PDV)</th>
        <th class="text-end">Suma (bez PDV)</th>
        <th class="text-end">Suma (sa PDV)</th>
        <th class="text-end">Stavki</th>
      </tr>
    </thead>
    <tbody>
      @forelse($groupedArticles ?? [] as $g)
        <tr>
          <td class="text-nowrap">
            @if($g['sifra_artikla'])
              <a href="{{ route('nabavke.placeni-materijali', array_merge($queryExceptPrikaz, ['sifra_artikla' => $g['sifra_artikla'], 'prikaz' => 'stavke'])) }}" class="text-decoration-none">
                {{ $g['sifra_artikla'] }}
              </a>
            @else
              —
            @endif
          </td>
          <td>{{ $g['naziv_artikla'] ?: '—' }}</td>
          <td class="text-end">{{ $fmtNum($g['kolicina'], 2) }}</td>
          <td>{{ $g['jedinica_mere'] ?: '—' }}</td>
          <td class="text-end fw-semibold">
            {{ $fmtNum($g['cena_jedinica_bez_pdv']) }}
            @if($g['jedinica_mere'])
              <span class="text-muted small">/ {{ $g['jedinica_mere'] }}</span>
            @endif
          </td>
          <td class="text-end">
            {{ $fmtNum($g['cena_jedinica_sa_pdv']) }}
            @if($g['jedinica_mere'])
              <span class="text-muted small">/ {{ $g['jedinica_mere'] }}</span>
            @endif
          </td>
          <td class="text-end">{{ $fmtNum($g['iznos_bez_pdv']) }}</td>
          <td class="text-end">{{ $fmtNum($g['iznos_sa_pdv']) }}</td>
          <td class="text-end">{{ $g['broj_stavki'] }}</td>
        </tr>
      @empty
        <tr>
          <td colspan="9" class="text-center text-muted py-4">
            Nema uvezenih stavki za izabrane filtere.
          </td>
        </tr>
      @endforelse
    </tbody>
    @if(count($groupedArticles ?? []) > 0)
    <tfoot class="table-light fw-semibold">
      <tr>
        <td colspan="2" class="text-end">Ukupno:</td>
        <td class="text-end">{{ $fmtNum($groupedTotals['kolicina'], 2) }}</td>
        <td colspan="3"></td>
        <td class="text-end">{{ $fmtNum($groupedTotals['bez_pdv']) }}</td>
        <td class="text-end">{{ $fmtNum($groupedTotals['sa_pdv']) }}</td>
        <td></td>
      </tr>
    </tfoot>
    @endif
  </table>
</div>

<p class="small text-muted mt-2 mb-0">
  Cena po jedinici mere = ukupan iznos ÷ ukupna količina (vrednost za količinu 1).
</p>
