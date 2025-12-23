<div id="filtersContainer" class="col-12 mb-3">
    <div class="d-flex gap-3 flex-wrap">
        <!-- Pretraga po nazivu grupe radova ili kooperantu -->
        <div class="col-md-4">
            <label for="searchGrupaRadova" class="form-label"><b>Pretraga po grupi ili kooperantu:</b></label>
            <input type="text" id="searchGrupaRadova" class="form-control" placeholder="Unesi naziv grupe radova ili kooperanta...">
        </div>

        <!-- Filter po statusu -->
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
</script>
