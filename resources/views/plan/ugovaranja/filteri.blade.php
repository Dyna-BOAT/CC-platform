<div id="filtersContainer" class="col-12 ml-5">
    <div class="mb-3 d-flex gap-3">
        <!-- Pretraga po grupi radova ili kooperantu -->
        <div class="mb-3 col-md-6">
            <label for="searchGrupaRadova" class="form-label"><b>Pretraga:</b></label>
            <input type="text" id="searchGrupaRadova" class="form-control" placeholder="Unesi naziv grupe radova ili kooperanta...">
        </div>

        <!-- Filter po statusu -->
        <div class="mb-3 col-md-6">
            <label for="searchStatus" class="form-label"><b>Status:</b></label>
            <select name="selectedStatus" class="form-select" id="searchStatus">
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
    const tableBody = document.getElementById('tableBody');
    const searchGrupa = document.getElementById('searchGrupaRadova');
    const searchStatus = document.getElementById('searchStatus');

    function filterRows() {
        const searchText = searchGrupa?.value.toLowerCase() || '';
        const statusText = searchStatus?.value.toLowerCase() || '';

        // Grupisanje po grupi radova
        const grupaMap = {};

        tableBody.querySelectorAll('.card-row').forEach(row => {
            const grupa = row.dataset.grupa?.toLowerCase() || '';
            const kooperant = row.dataset.kooperant?.toLowerCase() || '';
            const status = row.dataset.status?.toLowerCase() || '';

            const matchesText = grupa.includes(searchText) || kooperant.includes(searchText);
            const matchesStatus = !statusText || status === statusText;

            // Sačuvaj red po grupi
            if(!grupaMap[grupa]) grupaMap[grupa] = [];
            grupaMap[grupa].push({row, matchesText, matchesStatus});
        });

        // Prikaži ili sakrij redove po grupi
        Object.values(grupaMap).forEach(rows => {
            const anyVisible = rows.some(r => r.matchesText && r.matchesStatus);
            rows.forEach(r => {
                r.row.style.display = anyVisible ? '' : 'none';
            });
        });
    }

    if(searchGrupa) searchGrupa.addEventListener('input', filterRows);
    if(searchStatus) searchStatus.addEventListener('change', filterRows);
});
</script>
