@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <h3>Lista poslatih upita za ponudu - tender {{ $tender->name }}</h3>

    <table class="table table-striped table-bordered align-middle mt-3">
        <thead class="table-dark">
            <tr>
                <th>Naziv ponuđača</th>
                <th>Datum slanja</th>
                <th>Status</th>
                <th>Kategorija radova</th>
                <th>Dokumenti</th>
            </tr>
        </thead>
        <tbody>
            @foreach($ponude as $ponuda)
            <tr>
                <td>{{ $ponuda->poslovniPartner?->naziv ?? '-' }}</td>
                <td>{{ $ponuda->created_at->format('d-m-Y') ?? '-' }}</td>
                <td>
                    @if($ponuda->ponuda_odbijena == 'da')
                        <span class="badge bg-danger">Odbijena</span>
                    @elseif($ponuda->ponuda_odbijena == 'ne')
                        <span class="badge bg-success">Razmatra se</span>
                    @else
                        <span class="badge bg-secondary">N/A</span>
                    @endif
                </td>
                <td>
                    <div class="d-flex flex-wrap gap-1">
                        @if($ponuda->grupaRadova)
                            <span class="badge bg-secondary text-white small">
                                {{ $ponuda->grupaRadova?->sifra }} {{ $ponuda->grupaRadova?->naziv }}
                            </span>
                        @endif

                        @if($ponuda->vrstaRadova->count())
                            @foreach($ponuda->vrstaRadova as $vrsta)
                                <span class="badge bg-success text-white small">
                                    {{ $vrsta->sifra }} {{ $vrsta->naziv }}
                                </span>
                            @endforeach
                        @endif

                        @if($ponuda->pozicijaRadova?->count())
                            @foreach($ponuda->pozicijaRadova as $pozicija)
                                <span class="badge bg-warning text-dark small">
                                    {{ $pozicija->sifra }} {{ $pozicija->naziv }}
                                </span>
                            @endforeach
                        @endif
                    </div>
                </td>
                <td>
                    @if($ponuda->documents && $ponuda->documents->count())
                    <ul class="list-group mb-0">
                        @foreach($ponuda->documents as $doc)
                        <li class="list-group-item d-flex align-items-center justify-content-start gap-2">
                            <!-- Checkbox za analizu -->
                            <input type="checkbox" class="analiza-checkbox" 
                                   data-ponuda-id="{{ $ponuda->id }}" 
                                   data-doc-id="{{ $doc->id }}">

                            <!-- Link fajla -->
                            <a href="https://drive.google.com/file/d/{{ $doc->google_file_id }}/view" target="_blank" class="flex-grow-1">
                                📄 {{ $doc->filename }}
                            </a>

                            <!-- Checkbox za odobrenje -->
                            <input type="checkbox" class="odobrena-checkbox" 
                                   data-ponuda-id="{{ $ponuda->id }}" 
                                   data-doc-id="{{ $doc->id }}" 
                                   @if($doc->finalna === 'da') checked @endif>
                        </li>
                        @endforeach
                    </ul>
                    @else
                        <span class="text-muted">Nema fajlova</span>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

    {{ $ponude->links('pagination.custom') }}
</div>

<style>
    th, td {
        padding: 0.4rem !important;
        vertical-align: middle;
    }
    .list-group-item {
        padding: 0.4rem 0.5rem;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Ovde JS kasnije može da skuplja id-jeve checked fajlova i popuni forme za submit
    const analizaCheckboxes = document.querySelectorAll('.analiza-checkbox');
    const odobrenaCheckboxes = document.querySelectorAll('.odobrena-checkbox');

    analizaCheckboxes.forEach(cb => {
        cb.addEventListener('change', function() {
            console.log('Analiza checkbox changed:', cb.dataset.ponudaId, cb.dataset.docId, cb.checked);
        });
    });

    odobrenaCheckboxes.forEach(cb => {
        cb.addEventListener('change', function() {
            console.log('Odobrena checkbox changed:', cb.dataset.ponudaId, cb.dataset.docId, cb.checked);
        });
    });
});
</script>
@endsection
