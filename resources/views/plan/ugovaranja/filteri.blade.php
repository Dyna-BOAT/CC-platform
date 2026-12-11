<div id="filtersContainer" class="col-6 ml-5 mb-3">
<form method="GET" action="{{ route('plan-ugovaranja-projekta', $project->id) }}" class="row">        
        <div class="col-md-3">
            <label for="grupa" class="form-label"><b>Grupa radova:</b></label>
            <input type="text" name="grupa" id="grupa" class="form-control" value="{{ request('grupa') }}" placeholder="Upiši opis grupe">
        </div>

        <div class="col-md-3">
            <label for="kooperant" class="form-label"><b>Kooperant:</b></label>
            <div style="position:relative">
                <input type="text" name="kooperant" id="kooperant" class="form-control" value="{{ request('kooperant') }}" placeholder="Pretraga kooperanata po nazivu">
                <div id="kooperantDropdown" class="autocomplete-dropdown" style="display:none; position:absolute; z-index:9999; background:#fff; border:1px solid #ccc; width:100%; max-height:200px; overflow:auto;"></div>
            </div>
        </div>

        <div class="col-md-3">
            <label for="searchVrstaOpis" class="form-label"><b>Vrsta radova - opis:</b></label>
            <input type="text" name="vrsta_opis" id="searchVrstaOpis" class="form-control" value="{{ request('vrsta_opis') }}" placeholder="Upiši opis vrste radova">
        </div>
        
        <div class="col-md-3">
            <label for="status" class="form-label"><b>Status:</b></label>
            <select name="status" id="status" class="form-select">
                <option value="">Svi</option>
                <option value="nije_ugovoreno" {{ request('status') == 'nije_ugovoreno' ? 'selected' : '' }}>Nije ugovoreno</option>
                <option value="ugovoreno" {{ request('status') == 'ugovoreno' ? 'selected' : '' }}>Ugovoreno</option>
                <option value="u_toku_ugovaranja" {{ request('status') == 'u_toku_ugovaranja' ? 'selected' : '' }}>U toku ugovaranja</option>
            </select>
        </div>

        <div class="col-md-3 d-flex align-items-end">
            <button type="submit" class="btn btn-sm btn-warning me-2"><small>Filtriraj</small></button>
            <a href="{{ route('plan-ugovaranja-projekta', $project->id) }}" class="btn btn-sm btn-secondary"><small>Očisti filtere</small></a>
        </div>
    </form>
</div>
<div class="mb-3 col-md-6 pl-6" style="background-color: whitesmoke;">
    <label class="form-label"><b>Uvezi podatke iz Dinamike Izvođenja</b></label><br />
    <form action="{{ route('dinamika.import') }}" method="POST" enctype="multipart/form-data" class="d-flex flex-wrap align-items-center gap-2">
    <form action="{{ route('dinamika.import') }}" method="POST" enctype="multipart/form-data" class="d-flex flex-wrap align-items-center gap-2">
        @csrf
        <input type="hidden" name="project_id" value="{{ $project->id ?? '' }}">
        <input type="hidden" name="tender_id" value="{{ $project->tender?->id ?? '' }}">
        <input type="hidden" name="user_id" value="{{ auth()->user()->id }}">
        <input type="hidden" name="verzija_br" value="{{ $maxVerzija ?? '' }}">
        <input type="hidden" name="current_path" value="{{ url()->current() }}">
        <!-- File Input -->
        <label for="file" class="btn btn-light btn-outline-secondary btn-sm mb-0">
            Izaberi fajl 📄 (.xlsx, .xls, .csv)
        </label>
        <input type="file" name="file" id="file" style="display:none;">
        <span id="fileName" class="ms-2 text-muted">Nije izabrano</span>

        <!-- Submit Button -->
        <button type="submit" class="btn btn-sm btn-warning"><small>Uvezi podatke</small></button>

        <!-- Error Message -->
        @error('file')
        <div class="w-100 mt-1">
            <p class="text-danger small">{{ $message }}</p>
        </div>
        @enderror
    </form>
</div>
<style>
    #searchGrupaRadova {
        width: 75%;
    }
    .form-control, .form-select {
        padding:0 !important;
        padding-left: 2px;
        border-radius: 0 !important;
    }
</style>
@push('scripts')

@include('includes.scripts.fileInput')

<script>
document.addEventListener('DOMContentLoaded', function() {
    const input = document.getElementById('kooperant');
    const dropdown = document.getElementById('kooperantDropdown');
    const form = input ? input.closest('form') : null;

    let timer = null;
    input?.addEventListener('input', function(e) {
        const q = e.target.value.trim();
        dropdown.innerHTML = '';
        if (timer) clearTimeout(timer);
        if (q.length < 2) { dropdown.style.display = 'none'; return; }

        timer = setTimeout(() => {
            fetch(`{{ route('partners.search') }}?q=${encodeURIComponent(q)}`)
                .then(r => r.json())
                .then(data => {
                    dropdown.innerHTML = '';
                    if (!Array.isArray(data) || data.length === 0) { dropdown.style.display = 'none'; return; }
                    data.forEach(item => {
                        const div = document.createElement('div');
                        div.className = 'autocomplete-item p-2';
                        div.style.cursor = 'pointer';
                        div.textContent = (item.naziv || item.name || item.title || '') + (item.pib ? ` (${window.partnerPoreznaOznaka(item)}: ${item.pib})` : '');
                        div.addEventListener('click', function() {
                            input.value = item.naziv || item.name || item.title || '';
                            dropdown.style.display = 'none';
                            // submit the filter form after selection
                            if (form) form.submit();
                        });
                        dropdown.appendChild(div);
                    });
                    dropdown.style.display = 'block';
                }).catch(() => { dropdown.style.display = 'none'; });
        }, 250);
    });

    document.addEventListener('click', function(e) {
        if (!e.target.closest('#kooperantDropdown') && e.target !== input) {
            dropdown.style.display = 'none';
        }
    });
});
</script>

<style>
.autocomplete-item:hover { background:#f1f1f1 }
</style>

@endpush

<!-- <div id="filtersContainer" class="col-12 mb-3">
    <div class="d-flex gap-3 flex-wrap">
        <div class="col-md-4">
            <label for="searchGrupaRadova" class="form-label"><b>Pretraga po grupi ili kooperantu:</b></label>
            <input type="text" id="searchGrupaRadova" class="form-control" placeholder="Unesi naziv grupe radova ili kooperanta...">
        </div>

        <div class="col-md-3">
            <label for="searchStatus" class="form-label"><b>Status:</b></label>
            <select id="searchStatus" class="form-select">
                <option value="">Svi</option>
                <option value="nije_ugovoreno">Nije ugovoreno</option>
                <option value="ugovoreno">Ugovoreno</option>
                <option value="u_toku_ugovaranja">U toku ugovaranja</option>
            </select>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchGrupa = document.getElementById('searchGrupaRadova');
    const searchStatus = document.getElementById('searchStatus');
    const tableBody = document.getElementById('tableBody');

    function filterRows() {
        const grupaText = searchGrupa ? searchGrupa.value.toLowerCase() : '';
        const statusText = searchStatus ? searchStatus.value.toLowerCase() : '';

        tableBody.querySelectorAll('.grupaRadovaContainer').forEach(container => {
            const firstRow = container.querySelector('.card-row');
            if (!firstRow) return;

            const rowGrupa = (firstRow.dataset.grupa || '').toLowerCase();
            const rowStatus = (firstRow.dataset.status || '').toLowerCase();
            const rowKooperant = (firstRow.dataset.kooperant || '').toLowerCase();

            const matchesGrupa = rowGrupa.includes(grupaText) || rowKooperant.includes(grupaText);
            const matchesStatus = statusText === '' || rowStatus.includes(statusText);

            container.style.display = (matchesGrupa && matchesStatus) ? '' : 'none';
        });
    }

    if(searchGrupa) searchGrupa.addEventListener('input', filterRows);
    if(searchStatus) searchStatus.addEventListener('change', filterRows);
});
</script> -->
