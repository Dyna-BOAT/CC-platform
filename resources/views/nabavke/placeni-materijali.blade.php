@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
      <h1 class="h5 mb-0">Lista plaćenih materijala</h1>
      <div class="small text-muted">
        Podaci se uvoze iz Excel izveštaja (kao u PSIT exportu).
        @if($project)
          · Projekat: <strong>{{ $project->name }}</strong>
          @if($project->zavodni_broj)
            ({{ $project->zavodni_broj }})
          @endif
        @endif
        @if(!empty($lastImport))
          · Poslednji uvoz: {{ $lastImport->created_at?->format('d.m.Y H:i') }}
          @if($lastImport->source_filename)
            ({{ $lastImport->source_filename }}, {{ number_format($lastImport->row_count, 0, ',', '.') }} redova)
          @endif
        @endif
      </div>
    </div>
    <div class="d-flex gap-2">
      <a href="#import-excel" class="btn btn-sm btn-primary">
        <i class="bi bi-upload"></i> Uvezi u bazu materijala
      </a>
      <a href="{{ route('nabavke.index') }}" class="btn btn-sm btn-outline-secondary">← Nabavke</a>
      @if($project)
        <a href="{{ route('plan-nabavka.project.show', $project->id) }}" class="btn btn-sm btn-outline-secondary">Plan nabavke</a>
      @endif
    </div>
  </div>

  @if(session('success'))
    <div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
  @endif
  @if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
  @endif

  <div id="import-excel" class="card card-body mb-3 border-primary-subtle">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
      <strong class="small text-uppercase text-muted">Uvoz iz Excel-a</strong>
    </div>
    <form method="POST" action="{{ route('nabavke.placeni-materijali.import') }}" enctype="multipart/form-data">
    @csrf
    <div class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label small text-muted mb-1">Projekat (opciono)</label>
        <select name="project_id" class="form-select form-select-sm">
          <option value="">— bez projekta —</option>
          @foreach($projects as $p)
            <option value="{{ $p->id }}" @selected((int)($filters['project_id'] ?? 0) === (int)$p->id)>
              {{ $p->zavodni_broj ? $p->zavodni_broj . ' — ' : '' }}{{ $p->name }}
            </option>
          @endforeach
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label small text-muted mb-1">Excel fajl</label>
        <input type="file" name="file" accept=".xlsx,.xls,.csv" class="form-control form-control-sm" required>
      </div>
      <div class="col-md-5">
        <button class="btn btn-sm btn-primary" type="submit">
          <i class="bi bi-upload"></i> Uvezi u bazu materijala
        </button>
        <span class="small text-muted ms-2">Novi uvoz zamenjuje prethodne stavke za izabrani projekat.</span>
      </div>
    </div>
    </form>
  </div>

  <form method="GET" action="{{ route('nabavke.placeni-materijali') }}" class="card card-body mb-3" id="placeni-materijali-filter-form">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
      <strong class="small text-uppercase text-muted">Pretraga i filteri</strong>
      <span class="small text-muted">Unesite šifru ili naziv artikla za analitiku</span>
    </div>
    <div class="row g-2">
      <div class="col-md-3">
        <label class="form-label small text-muted mb-1">Projekat</label>
        <select name="project_id" class="form-select form-select-sm">
          <option value="">— svi —</option>
          @foreach($projects as $p)
            <option value="{{ $p->id }}" @selected((int)($filters['project_id'] ?? 0) === (int)$p->id)>
              {{ $p->zavodni_broj ? $p->zavodni_broj . ' — ' : '' }}{{ $p->name }}
            </option>
          @endforeach
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-1">Datum izdavanja od</label>
        <input type="date" name="datum_od" value="{{ $filters['datum_od'] ?? '' }}" class="form-control form-control-sm">
      </div>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-1">Datum izdavanja do</label>
        <input type="date" name="datum_do" value="{{ $filters['datum_do'] ?? '' }}" class="form-control form-control-sm">
      </div>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-1">Šifra artikla</label>
        <input name="sifra_artikla" id="sifra_artikla" value="{{ $filters['sifra_artikla'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. MAT089" list="materijal-suggest-list" autocomplete="off">
      </div>
      <div class="col-md-3">
        <label class="form-label small text-muted mb-1">Naziv artikla</label>
        <input name="naziv_artikla" id="naziv_artikla" value="{{ $filters['naziv_artikla'] ?? '' }}" class="form-control form-control-sm" list="materijal-suggest-list" autocomplete="off">
      </div>
      <datalist id="materijal-suggest-list"></datalist>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-1">Šifra partnera</label>
        <input name="sifra_partnera" value="{{ $filters['sifra_partnera'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. K0005">
      </div>
      <div class="col-md-3">
        <label class="form-label small text-muted mb-1">Naziv partnera</label>
        <input name="partner" value="{{ $filters['partner'] ?? '' }}" class="form-control form-control-sm">
      </div>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-1">Broj dokumenta</label>
        <input name="broj_dokumenta" value="{{ $filters['broj_dokumenta'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. 424">
      </div>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-1">Prikaz</label>
        <select name="prikaz" class="form-select form-select-sm">
          <option value="grupisano" @selected(($filters['prikaz'] ?? 'grupisano') === 'grupisano')>Grupisano po artiklu</option>
          <option value="stavke" @selected(($filters['prikaz'] ?? 'grupisano') === 'stavke')>Pojedinačne stavke</option>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-1">Po strani</label>
        <select name="per_page" class="form-select form-select-sm">
          @foreach([25, 50, 100, 200] as $pp)
            <option value="{{ $pp }}" @selected((int)($filters['per_page'] ?? 50) === $pp)>{{ $pp }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-md-3 d-flex align-items-end gap-2">
        <button class="btn btn-sm btn-primary" type="submit">Pretraži / analitika</button>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('nabavke.placeni-materijali') }}">Poništi</a>
      </div>
    </div>
  </form>

  @include('nabavke.partials.placeni-materijali-analitika', ['analitika' => $analitika ?? null])

  @if(($prikaz ?? 'grupisano') === 'grupisano')
    @include('nabavke.partials.placeni-materijali-grupisano', [
      'groupedArticles' => $groupedArticles ?? [],
      'prikaz' => $prikaz ?? 'grupisano',
    ])
  @else
  <div class="d-flex justify-content-between align-items-center mb-2 small text-muted">
    <span>Stavki: <strong>{{ number_format($total, 0, ',', '.') }}</strong></span>
    <div class="btn-group btn-group-sm">
      <a href="{{ route('nabavke.placeni-materijali', array_merge(collect(request()->query())->except('prikaz')->all(), ['prikaz' => 'grupisano'])) }}" class="btn btn-outline-primary">Grupisano po artiklu</a>
      <a href="{{ route('nabavke.placeni-materijali', array_merge(collect(request()->query())->except('prikaz')->all(), ['prikaz' => 'stavke'])) }}" class="btn btn-primary">Pojedinačne stavke</a>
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
          <th>Šifra partnera</th>
          <th>Naziv partnera</th>
          <th>Broj dokumenta</th>
          <th>Rok plaćanja</th>
          <th>Datum izdavanja</th>
          <th>Datum prometa</th>
          <th class="text-end">Suma (bez PDV)</th>
          <th class="text-end">Suma (sa PDV)</th>
        </tr>
      </thead>
      <tbody>
        @php
          $fmtDate = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d.m.Y') : '—';
          $fmtNum = fn ($v, $dec = 2) => $v === null || $v === '' ? '—' : number_format((float) $v, $dec, ',', '.');
        @endphp
        @forelse($rows as $r)
          <tr>
            <td class="text-nowrap">{{ $r->sifra_artikla ?: '—' }}</td>
            <td>{{ $r->naziv_artikla ?: '—' }}</td>
            <td class="text-end">{{ $fmtNum($r->kolicina, 2) }}</td>
            <td>{{ $r->jedinica_mere ?: '—' }}</td>
            <td class="text-nowrap">{{ $r->sifra_partnera ?: '—' }}</td>
            <td>{{ $r->naziv_partnera ?: '—' }}</td>
            <td class="text-nowrap">{{ $r->broj_dokumenta ?: '—' }}</td>
            <td class="text-nowrap">{{ $fmtDate($r->rok_placanja) }}</td>
            <td class="text-nowrap">{{ $fmtDate($r->datum_izdavanja) }}</td>
            <td class="text-nowrap">{{ $fmtDate($r->datum_prometa) }}</td>
            <td class="text-end">{{ $fmtNum($r->iznos_bez_pdv) }}</td>
            <td class="text-end">{{ $fmtNum($r->iznos_sa_pdv) }}</td>
          </tr>
        @empty
          <tr>
            <td colspan="12" class="text-center text-muted py-4">
              Nema uvezenih stavki. Uvezite Excel fajl sa kolonama kao u vašem izveštaju.
            </td>
          </tr>
        @endforelse
      </tbody>
      @if(($total ?? 0) > 0)
      <tfoot class="table-light fw-semibold">
        <tr>
          <td colspan="2" class="text-end">Ukupno (filter):</td>
          <td class="text-end">{{ $fmtNum($totals['kolicina'] ?? 0, 2) }}</td>
          <td colspan="7"></td>
          <td class="text-end">{{ $fmtNum($totals['bez_pdv'] ?? 0) }}</td>
          <td class="text-end">{{ $fmtNum($totals['sa_pdv'] ?? 0) }}</td>
        </tr>
      </tfoot>
      @endif
    </table>
  </div>

  <div class="mt-3">
    {{ $rows->withQueryString()->links() }}
  </div>
  @endif
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const suggestUrl = @json(route('nabavke.placeni-materijali.suggest'));
  const datalist = document.getElementById('materijal-suggest-list');
  const sifraInput = document.getElementById('sifra_artikla');
  const nazivInput = document.getElementById('naziv_artikla');
  const projectSelect = document.querySelector('#placeni-materijali-filter-form select[name="project_id"]');
  let timer = null;

  function fillSuggest(q) {
    if (!datalist || !q || q.length < 2) {
      if (datalist) datalist.innerHTML = '';
      return;
    }

    const params = new URLSearchParams({ q });
    if (projectSelect && projectSelect.value) {
      params.set('project_id', projectSelect.value);
    }

    fetch(suggestUrl + '?' + params.toString(), {
      headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
    })
      .then(r => r.json())
      .then(items => {
        datalist.innerHTML = '';
        items.forEach(item => {
          const opt = document.createElement('option');
          opt.value = item.label;
          opt.dataset.sifra = item.sifra || '';
          opt.dataset.naziv = item.naziv || '';
          datalist.appendChild(opt);
        });
      })
      .catch(() => {});
  }

  function onMaterialInput(el) {
    clearTimeout(timer);
    timer = setTimeout(() => fillSuggest(el.value.trim()), 250);
  }

  [sifraInput, nazivInput].forEach(el => {
    if (!el) return;
    el.addEventListener('input', () => onMaterialInput(el));
    el.addEventListener('change', function () {
      const val = this.value;
      const match = Array.from(datalist?.options || []).find(o => o.value === val);
      if (match) {
        if (sifraInput && match.dataset.sifra) sifraInput.value = match.dataset.sifra;
        if (nazivInput && match.dataset.naziv) nazivInput.value = match.dataset.naziv;
      }
    });
  });
});
</script>
@endpush
@endsection
