<script>
document.addEventListener('DOMContentLoaded', function() {
    const tableBody = document.getElementById('tableBody');

    const searchGrupa = document.getElementById('searchGrupaRadova');
    if(searchGrupa) {
        searchGrupa.addEventListener('input', function() {
            const searchText = this.value.toLowerCase();
            tableBody.querySelectorAll('.card-row').forEach(row => {
                const grupa = row.dataset.grupa?.toLowerCase() || '';
                row.style.display = grupa.includes(searchText) ? '' : 'none';
            });
        });
    }

    const searchStatus = document.getElementById('searchStatus');
    if(searchStatus) {
        searchStatus.addEventListener('change', function() {
            const searchText = this.value.toLowerCase();
            tableBody.querySelectorAll('.card-row').forEach(row => {
                const status = row.dataset.status?.toLowerCase() || '';
                row.style.display = status.includes(searchText) ? '' : 'none';
            });
        });
    }
});
</script>
