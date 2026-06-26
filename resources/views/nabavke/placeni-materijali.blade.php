@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid py-4">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
      <h1 class="h5 mb-0">Lista plaćenih materijala</h1>
      <div class="small text-muted">
        Podaci iz PSIT ulaznih faktura (<code>fd_ur</code> / <code>fd_ur_stavka</code>), grupisano po artiklu, partneru i dokumentu.
        @if($project)
          · Projekat: <strong>{{ $project->name }}</strong>
          @if($project->zavodni_broj)
            ({{ $project->zavodni_broj }})
          @endif
        @endif
      </div>
    </div>
    <div class="d-flex gap-2">
      <a href="{{ route('nabavke.index') }}" class="btn btn-sm btn-outline-secondary">← Nabavke</a>
      @if($project)
        <a href="{{ route('plan-nabavka.project.show', $project->id) }}" class="btn btn-sm btn-outline-secondary">Plan nabavke</a>
      @endif
    </div>
  </div>

  @if(!$connected)
    <div class="alert alert-warning">
      PSIT konekcija nije podešena. Proverite <code>DB_FIN_*</code> u <code>.env</code>.
    </div>
  @endif

  @if(!empty($error))
    <div class="alert alert-danger">
      Greška pri čitanju iz PSIT: {{ $error }}
    </div>
  @endif

  <form method="GET" action="{{ route('nabavke.placeni-materijali') }}" class="card card-body mb-3">
    <div class="row g-2">
      <div class="col-md-3">
        <label class="form-label small text-muted mb-1">Projekat</label>
        <select name="project_id" class="form-select form-select-sm">
          <option value="">— svi projekti —</option>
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
        <input name="sifra_artikla" value="{{ $filters['sifra_artikla'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. MAT089">
      </div>
      <div class="col-md-3">
        <label class="form-label small text-muted mb-1">Naziv artikla</label>
        <input name="naziv_artikla" value="{{ $filters['naziv_artikla'] ?? '' }}" class="form-control form-control-sm" placeholder="deo naziva">
      </div>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-1">Šifra partnera</label>
        <input name="sifra_partnera" value="{{ $filters['sifra_partnera'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. K0005">
      </div>
      <div class="col-md-3">
        <label class="form-label small text-muted mb-1">Naziv partnera</label>
        <input name="partner" value="{{ $filters['partner'] ?? '' }}" class="form-control form-control-sm" placeholder="deo naziva">
      </div>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-1">Broj dokumenta</label>
        <input name="broj_dokumenta" value="{{ $filters['broj_dokumenta'] ?? '' }}" class="form-control form-control-sm" placeholder="npr. 424">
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
        <button class="btn btn-sm btn-primary" type="submit">Primeni filter</button>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('nabavke.placeni-materijali') }}">Poništi</a>
      </div>
    </div>
  </form>

  <div class="d-flex justify-content-between align-items-center mb-2 small text-muted">
    <span>Ukupno redova: <strong>{{ number_format($total, 0, ',', '.') }}</strong></span>
    @if(method_exists($rows, 'links'))
      <span>Strana {{ $rows->currentPage() }} / {{ max(1, $rows->lastPage()) }}</span>
    @endif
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
          <th>Projekat</th>
        </tr>
      </thead>
      <tbody>
        @php
          $fmtDate = function ($v) {
            if ($v === null || $v === '') return '—';
            try { return \Carbon\Carbon::parse($v)->format('d.m.Y'); } catch (\Throwable) { return (string) $v; }
          };
          $fmtNum = function ($v, $dec = 2) {
            if ($v === null || $v === '') return '—';
            return number_format((float) $v, $dec, ',', '.');
          };
        @endphp
        @forelse($rows as $r)
          <tr>
            <td class="text-nowrap">{{ $r->sifra_artikla ?: '—' }}</td>
            <td>{{ $r->naziv_artikla ?: '—' }}</td>
            <td class="text-end">{{ $fmtNum($r->suma_kolicina ?? null, 2) }}</td>
            <td>{{ $r->jedinica_mere ?: '—' }}</td>
            <td class="text-nowrap">{{ $r->sifra_partnera ?: '—' }}</td>
            <td>{{ $r->naziv_partnera ?: '—' }}</td>
            <td class="text-nowrap">{{ $r->broj_dokumenta ?: '—' }}</td>
            <td class="text-nowrap">{{ $fmtDate($r->rok_placanja ?? null) }}</td>
            <td class="text-nowrap">{{ $fmtDate($r->datum_izdavanja ?? null) }}</td>
            <td class="text-nowrap">{{ $fmtDate($r->datum_prometa ?? null) }}</td>
            <td class="text-end">{{ $fmtNum($r->suma_bez_pdv ?? null) }}</td>
            <td class="text-end">{{ $fmtNum($r->suma_sa_pdv ?? null) }}</td>
            <td>{{ $r->projekat ?: '—' }}</td>
          </tr>
        @empty
          <tr>
            <td colspan="13" class="text-center text-muted py-4">
              Nema podataka za izabrane filtere.
            </td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  @if(method_exists($rows, 'links'))
    <div class="mt-3">
      {{ $rows->withQueryString()->links() }}
    </div>
  @endif
</div>
@endsection
