 @extends('layouts.app')

 @include('layouts.navigation')

 @section('content')
 <div class="container-fluid m-4 p-6">

     <div class="row">

         {{-- LEVA STRANA – PONUDE --}}
         <div class="col-3">

             <h5>Pretraga ponuda</h5>

             <!-- <input type="text" id="searchPonuda" class="form-control mb-3" placeholder="Pretraži ponude..."> -->

             <div id="ponudaLista" style="max-height: 70vh; overflow-y: auto;">

                 <div>
                     <input type="text" name="searchPonude" placeholder="Traži kooperanta..."
                         value="{{ request('searchPonude') }}" class="form-control mb-3"
                         onkeydown="if(event.key==='Enter') this.form.submit();">

                     @foreach($ponude as $ponuda)
                     <div class="card mb-2">
                         <div class="card-body">
                             <strong>{{ $ponuda->poslovniPartner->naziv ?? 'Bez partnera' }}</strong><br>
                             <td>
                                 <div>
                                     <strong>Grupa:</strong>
                                     <div>
                                         {{ $ponuda->grupaRadova?->sifra }} — {{ $ponuda->grupaRadova?->naziv }}
                                     </div>
                                 </div>

                                 <div class="mt-2">
                                     <strong>Vrsta radova:</strong>
                                     <ul class="mb-0">
                                         @foreach($ponuda->vrstaRadova as $vrsta)
                                         <li>{{ $vrsta->sifra }} — {{ $vrsta->naziv }}</li>
                                         @endforeach
                                     </ul>
                                 </div>

                                 <div class="mt-2">
                                     <strong>Pozicija radova:</strong>
                                     <ul class="mb-0">
                                         @foreach($ponuda->pozicijaRadova as $pozicija)
                                         <li>{{ $pozicija->sifra }} — {{ $pozicija->naziv }}</li>
                                         @endforeach
                                     </ul>
                                 </div>
                             </td>

                             <hr>
                             <small>Dokumenti:</small>
                             @foreach($ponuda->documents as $dok)
                             <div class="mb-1 row">
                                 <label>
                                     <input class="col-1" type="checkbox" name="odabran_dokument" value="{{ $dok->id }}">
                                     <a class="col-11 btn-sm btn-outline-secondary" href="https://drive.google.com/file/d/{{$dok->google_file_id}}/view" target="_blank">{{ $dok->filename }}</a>
                                 </label>
                             </div>
                             @endforeach
                         </div>
                     </div>
                     @endforeach
                 </div>


             </div>
         </div>


         {{-- DESNA STRANA – PLAN --}}
         <div class="col-3">

             <h5>Stavke iz plana ugovaranja</h5>
             <input type="text" name="searchPlan" placeholder="Traži radove..."
                 value="{{ request('searchPlan') }}" class="form-control mb-3"
                 onkeydown="if(event.key==='Enter') this.form.submit();">

             @foreach($planStavke as $stavka)
             <div class="card mb-2">
                 <div class="card-body">
                     <label>
                         <input type="checkbox" name="stavke[]" value="{{ $stavka->id }}">
                         {{ $stavka->grupaRadova?->sifra }} – {{ $stavka->grupaRadova?->naziv }}
                     </label>
                     <div class="mt-2">
                        <strong>Vrsta radova:</strong>
                        <ul class="mb-0">
                            <li>{{ $stavka->vrstaRadova?->sifra }} — {{ $stavka->vrstaRadova?->naziv }}</li>
                        </ul>
                    </div>

                    <div class="mt-2">
                        <strong>Pozicija radova:</strong>
                        <ul class="mb-0">
                        
                            <li>{{ $stavka->pozicijaRadova?->sifra }} — {{ $pozicija->pozicijaRadova?->naziv }}</li>
                        </ul>
                    </div>
                 </div>
             </div>
             @endforeach
         </div>
         <div class="col-4">

             <h5>Prikaz odobrenja</h5>

         </div>
         <div class="col-2">

             <h5>Sacuvaj</h5>

         </div>

         <!-- 

             <div class="container">
                 <h3>Uparivanje stavki plana sa ponudama - Tender: {{ $tender->name }}</h3>

                 {{-- Filter po grupi radova / kooperantu --}}
                 <div class="row mb-3">
                     <div class="col-md-4">
                         <input type="text" id="searchGrupa" class="form-control" placeholder="Pretraga po grupi radova">
                     </div>
                     <div class="col-md-4">
                         <input type="text" id="searchKooperant" class="form-control" placeholder="Pretraga po kooperantu">
                     </div>
                 </div>

                 <form action="{{ route('plan.storeLinkPonuda', $tender->id) }}" method="POST">
                     @csrf
                     <table class="table table-bordered align-middle" id="planTable">
                         <thead class="table-dark">
                             <tr>
                                 <th>#</th>
                                 <th>Grupa radova</th>
                                 <th>Vrsta radova</th>
                                 <th>Opis radova</th>
                                 <th>Kooperant</th>
                                 <th>Odobrena ponuda</th>
                             </tr>
                         </thead>
                         <tbody>
                             @foreach($planStavke as $stavka)
                             <tr class="plan-row"
                                 data-grupa="{{ strtolower($stavka->grupa_radova) }}"
                                 data-kooperant="{{ strtolower($stavka->kooperant) }}">
                                 <td>{{ $stavka->id }}</td>
                                 <td>{{ $stavka->grupa_radova }}</td>
                                 <td>{{ $stavka->vrsta_radova }}</td>
                                 <td>{{ $stavka->opis ?? '-' }}</td>
                                 <td>{{ $stavka->kooperant ?? '-' }}</td>
                                 <td>
                                     <select name="link[{{ $stavka->id }}]" class="form-select form-select-sm">
                                         <option value="">-- Odaberi ponudu --</option>
                                         @foreach($ponude as $ponuda)
                                         <option value="{{ $ponuda->id }}"
                                             {{ $stavka->odobrena_ponuda_id == $ponuda->id ? 'selected' : '' }}>
                                             {{ $ponuda->poslovniPartner->naziv ?? 'Nepoznat partner' }} - {{ $ponuda->naziv }}
                                         </option>
                                         @endforeach
                                     </select>
                                 </td>
                             </tr>
                             @endforeach
                         </tbody>
                     </table> -->

         <button type="submit" class="btn btn-primary">Sačuvaj uparivanje</button>
         </form>
     </div>

     @endsection

     @section('scripts')
     <script>
         document.addEventListener('DOMContentLoaded', function() {
             const searchGrupa = document.getElementById('searchGrupa');
             const searchKooperant = document.getElementById('searchKooperant');
             const rows = document.querySelectorAll('#planTable .plan-row');

             function filterRows() {
                 const grupaVal = searchGrupa.value.toLowerCase();
                 const kooperantVal = searchKooperant.value.toLowerCase();

                 rows.forEach(row => {
                     const rowGrupa = row.dataset.grupa;
                     const rowKooperant = row.dataset.kooperant;

                     if (rowGrupa.includes(grupaVal) && rowKooperant.includes(kooperantVal)) {
                         row.style.display = '';
                     } else {
                         row.style.display = 'none';
                     }
                 });
             }

             searchGrupa.addEventListener('input', filterRows);
             searchKooperant.addEventListener('input', filterRows);
         });
     </script>
     @endsection