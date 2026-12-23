@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container border p-3 mb-4">
  <div class="row align-items-center">
    <div class="col-md-2 text-center">
      <img src="{{ $companyBrandLogo ?? asset('images/SC_logo_crna_slova.png') }}" alt="{{ $companyBrandName ?? 'Logo' }}" class="img-fluid" style="max-height:80px;object-fit:contain;">
    </div>
    <div class="col-md-8 text-center">
      <h5 class="mb-0 fw-bold">{{ $companyBrandName ?? 'Structura Concept' }}</h5>
      <h6 class="mb-0">POSLOVNO-SKLADIŠNI OBJEKAT</h6>
      <h4 class="mt-2 fw-bold">NALOG ZA NABAVKU</h4>
    </div>
    <div class="col-md-2 text-end">
      <small>Br: ______</small>
    </div>
  </div>

  <div class="row mt-3">
    <div class="col-md-6">
      <label class="form-label">Organizaciona jedinica</label>
      <input type="text" class="form-control form-control-sm" name="organizacija">
    </div>
    <div class="col-md-6">
      <label class="form-label">Projekat</label>
      <select name="project_id" class="form-select form-select-sm" id="nalog_project">
        <option value="">-- Odaberi projekat --</option>
        @foreach($projects as $p)
          <option value="{{ $p->id }}">{{ $p->name ?? $p->naziv ?? $p->title }}</option>
        @endforeach
      </select>
    </div>
  </div>
</div>

<form id="nalogForm" class="container" method="POST" action="{{ route('nabavke.nalog.export') }}">
  @csrf
  <input type="hidden" name="project_id" id="project_id_input">
  <div class="mb-3">
    <label class="form-label">Kategorija</label>
    <select name="category" class="form-select">
      @foreach($categories as $cat)
      <option value="{{ $cat }}">{{ $cat }}</option>
      @endforeach
    </select>
  </div>

  <div class="mb-3">
    <label class="form-label">Status naloga</label>
    <select name="status" class="form-select">
      <option value="U pripremi" selected>U pripremi</option>
      <option value="Poruceno">Poručeno</option>
      <option value="U toku">U toku</option>
      <option value="Isporuceno">Isporučeno</option>
      <option value="Otkazano">Otkazano</option>
    </select>
  </div>

  <div class="table-responsive mb-3">
    <table class="table table-bordered" id="nalogTable">
      <thead>
        <tr>
          <th>Red. Br.</th>
          <th>Naziv materijala / opreme (opis, standard, dimenzije i sl.)</th>
          <th>Jedinica mere</th>
          <th>Količina</th>
          <th>Napomena</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td class="row-index">1</td>
          <td><input type="text" name="items[0][naziv]" class="form-control"></td>
          <td><input type="text" name="items[0][jedinica]" class="form-control"></td>
          <td><input type="text" name="items[0][kolicina]" class="form-control"></td>
          <td><input type="text" name="items[0][napomena]" class="form-control"></td>
          <td><button type="button" class="btn btn-sm btn-danger remove-row">-</button></td>
        </tr>
      </tbody>
    </table>
    <button type="button" id="addRow" class="btn btn-sm btn-secondary">Dodaj red</button>
  </div>

  <div class="mb-3">
    <label class="form-label">Odgovorna osoba</label>
    <div>
      <label class="me-3"><input type="radio" name="responsible" value="rukovodilac" checked> Rukovodilac gradilista (mobilizacija)</label>
      @if(Auth::user()->hasRole(['Rukovodilac službe nabavke', 'Referent službe nabavke']))
      <label><input type="radio" name="responsible" value="kolege">Kolege (nabavke)</label>
      @endif
    </div>
  </div>

  <div>
    <button type="submit" class="btn btn-primary">Generiši Excel nalog</button>
    <button type="submit" name="save" value="1" class="btn btn-success ms-2">Sačuvaj nalog</button>
    <a href="{{ route('nabavke.nalog.form') }}" class="btn btn-secondary ms-2">Reset</a>
  </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function(){
  const addBtn = document.getElementById('addRow');
  const tbody = document.querySelector('#nalogTable tbody');
  addBtn.addEventListener('click', function(){
    const idx = tbody.querySelectorAll('tr').length;
    const tr = document.createElement('tr');
    tr.innerHTML = `
      <td class="row-index">${idx+1}</td>
      <td><input type="text" name="items[${idx}][naziv]" class="form-control"></td>
      <td><input type="text" name="items[${idx}][jedinica]" class="form-control"></td>
      <td><input type="text" name="items[${idx}][kolicina]" class="form-control"></td>
      <td><input type="text" name="items[${idx}][napomena]" class="form-control"></td>
      <td><button type="button" class="btn btn-sm btn-danger remove-row">-</button></td>
    `;
    tbody.appendChild(tr);
  });

  tbody.addEventListener('click', function(e){
    if (e.target.classList.contains('remove-row')) {
      const tr = e.target.closest('tr');
      tr.remove();
      // reindex
      tbody.querySelectorAll('tr').forEach((r,i)=>{
        r.querySelector('.row-index').textContent = i+1;
        r.querySelectorAll('input').forEach(inp=>{
          const base = inp.name.replace(/items\[\d+\]/,'items['+i+']');
          inp.name = base;
        });
      });
    }
  });

  // copy project select to hidden input on submit
  document.getElementById('nalogForm').addEventListener('submit', function(e){
    const sel = document.getElementById('nalog_project');
    document.getElementById('project_id_input').value = sel.value;
  });
});
</script>
@endsection