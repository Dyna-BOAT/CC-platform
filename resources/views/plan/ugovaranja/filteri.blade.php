<div id="filtersContainer" class="col-12 ml-5 mb-3">
    <form action="{{ route('plan-ugovaranja.index', $project->id) }}" method="GET" class="d-flex flex-wrap gap-3 align-items-end">
        
        <div class="col-md-3">
            <label for="grupa" class="form-label"><b>Grupa radova:</b></label>
            <input type="text" name="grupa" id="grupa" class="form-control" value="{{ request('grupa') }}" placeholder="Unesi naziv grupe">
        </div>

        <div class="col-md-3">
            <label for="kooperant" class="form-label"><b>Kooperant:</b></label>
            <input type="text" name="kooperant" id="kooperant" class="form-control" value="{{ request('kooperant') }}" placeholder="Unesi naziv kooperanta">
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
            <button type="submit" class="btn btn-warning me-2">Filtriraj</button>
            <a href="{{ route('plan-ugovaranja.index', $project->id) }}" class="btn btn-secondary">Resetuj</a>
        </div>

    </form>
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
