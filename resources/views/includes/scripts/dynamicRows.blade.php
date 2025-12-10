<script>
document.addEventListener('DOMContentLoaded', function() {
    const tableBody = document.getElementById('tableBody');
    const addRowBtn = document.getElementById('addRowBtn');
    let rowIndex = {{ $planUgovaranja->count() }};

    if(addRowBtn) {
        addRowBtn.addEventListener('click', function() {
            const template = document.querySelector('#rowTemplate');
            rowIndex++;
            const newRow = template.content.cloneNode(true);
            newRow.querySelectorAll('input, textarea, select').forEach(input => {
                if (input.name) {
                    input.name = input.name.replace('__INDEX__', rowIndex);
                }
            });
            const currentRow = tableBody.querySelector('tr.card-row:first-of-type');
            tableBody.insertBefore(newRow, currentRow);
            updateRowNumbers();
        });
    }

    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('removeRow')) {
            e.target.closest('tr').remove();
            updateRowNumbers();
        }
    });

    function updateRowNumbers() {
        tableBody.querySelectorAll('tr').forEach((row, index) => {
            const rbCell = row.querySelector('.rb-cell');
            if (rbCell) rbCell.textContent = index + 1;
        });
    }
});
</script>
