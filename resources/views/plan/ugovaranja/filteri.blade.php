<div id="filtersContainer" class="col-12 ml-5 mb-4">
    <div class="row g-3 align-items-end">
        <!-- Pretraga po nazivu grupe radova ili kooperantu -->
        <div class="col-md-6">
            <label for="searchGrupaRadova" class="form-label"><b>Pretraga:</b></label>
            <input type="text" id="searchGrupaRadova" class="form-control" placeholder="Unesi naziv grupe radova ili kooperanta">
        </div>

        <!-- Filter po statusu -->
        <div class="col-md-4">
            <label for="searchStatus" class="form-label"><b>Status:</b></label>
            <select id="searchStatus" class="form-select">
                <option value="">Svi</option>
                <option value="nije_ugovoreno">Nije ugovoreno</option>
                <option value="ugovoreno">Ugovoreno</option>
                <option value="u_toku_ugovaranja">U toku ugovaranja</option>
            </select>
        </div>

        <!-- Dugme za uvoz podataka iz Dinamike izvođenja -->
        <div class="col-md-12">
            <form action="{{ route('dinamika.import') }}" method="POST" enctype="multipart/form-data" class="d-flex flex-wrap align-items-center gap-2 mt-2">
                @csrf
                <input type="hidden" name="project_id" value="{{ $project->id ?? '' }}">
                <input type="hidden" name="tender_id" value="{{ $project->tender?->id ?? '' }}">
                <input type="hidden" name="user_id" value="{{ auth()->user()->id }}">
                <input type="hidden" name="verzija_br" value="{{ $maxVerzija ?? '' }}">
                <input type="hidden" name="current_path" value="{{ url()->current() }}">

                <label for="file" class="btn btn-light btn-outline-secondary btn-sm mb-0">
                    Izaberi fajl 📄 (.xlsx, .xls, .csv)
                </label>
                <input type="file" name="file" id="file" style="display:none;">
                <span id="fileName" class="ms-2 text-muted">Nije izabrano</span>

                <button type="submit" class="btn btn-sm btn-warning">Uvezi podatke</button>

                @error('file')
                <div class="w-100 mt-1">
                    <p class="text-danger small">{{ $message }}</p>
                </div>
                @enderror
            </form>
        </div>
    </div>
</div>

<style>
    #searchGrupaRadova {
        width: 100%;
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const tableBody = document.getElementById('tableBody');
    const searchInput = document.getElementById('searchGrupaRadova');
    const searchStatus = document.getElementById('searchStatus');

    function filterRows() {
        const text = searchInput?.value.toLowerCase() || '';
        const status = searchStatus?.value.toLowerCase() || '';

        tableBody.querySelectorAll('.card-row').forEach(row => {
            const grupa = row.dataset.grupa?.toLowerCase() || '';
            const kooperant = row.dataset.kooperant?.toLowerCase() || '';
            const rowStatus = row.dataset.status?.toLowerCase() || '';

            const matchesText = grupa.includes(text) || kooperant.includes(text);
            const matchesStatus = !status || rowStatus === status;

            row.style.display = (matchesText && matchesStatus) ? '' : 'none';
        });
    }

    if(searchInput) searchInput.addEventListener('input', filterRows);
    if(searchStatus) searchStatus.addEventListener('change', filterRows);
});
</script>
