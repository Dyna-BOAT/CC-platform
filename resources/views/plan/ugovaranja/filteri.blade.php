<div id="filtersContainer" class="col-12 ml-5">
    <div class="mb-3 d-flex gap-3">
        <!-- Pretraga po nazivu grupe radova: -->
        <div class="mb-3 col-md-6">
            <label for="searchGrupaRadova" class="form-label"><b>Pretraga:</b></label>
            <input type="text" id="searchGrupaRadova" class="form-control" placeholder="Unesi naziv grupe radova">
            <input type="text" id="searchGrupaRadova" class="form-control" placeholder="Unesi naziv komitenta">
            <div class="col-md-3">
            <label for="searchStatus" class="form-label"><b>Status:</b></label>
            <select id="searchStatus" class="form-select">
                <option value="">Svi</option>
                <option value="nije_ugovoreno">Nije ugovoreno</option>
                <option value="ugovoreno">Ugovoreno</option>
                <option value="u_toku_ugovaranja">U toku ugovaranja</option>
            </select>
        </div>
        <!-- Filter po statusu -->
        <!-- <div class="mb-3 col-md-6">
            <label for="searchSatus" class="form-label"><b>Status:</b></label> 
                <select name="selectedStatus'" class="form-select" id="searchStatus">
                <option value="">Svi</option>
                <option value="nije_ugovoreno">Nije ugovoreno</option>
                <option value="ugovoreno">Ugovoreno</option>
                <option value="u_toku">U toku ugovaranja</option>
            </select>
        </div> -->
        <div class="mb-3 col-md-6 pl-6">
            <label class="form-label"><b>Uvezi podatke iz Dinamike Izvođenja</b></label><br />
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
            <button type="submit" class="btn btn-sm btn-warning">Uvezi podatke</button>

            <!-- Error Message -->
            @error('file')
            <div class="w-100 mt-1">
                <p class="text-danger small">{{ $message }}</p>
            </div>
            @enderror
        </form>
    </div>
        </div>
    </div>
</div>
<style>
    #searchGrupaRadova {
        width: 75%;
    }
</style>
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
