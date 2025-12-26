@push('scripts')
<script>
let grupaIndexAneks = {{ isset($anex) ? $anex->grupeRadova?->count() : 0 }};

document.getElementById('add-grupa-aneks').addEventListener('click', () => {
    const container = document.getElementById('grupe-radova-aneks');
    const index = grupaIndexAneks++;

    const grupeOptions = `@foreach($grupe as $g)<option value="{{ $g->id }}">{{ $g->naziv }}</option>@endforeach`;
    const vrsteOptions = `@foreach($vrste as $v)<option value="{{ $v->id }}" data-grupa="{{ $v->grupa_radova_id ?? '' }}">{{ $v->naziv }}</option>@endforeach`;

    const card = document.createElement('div');
    card.className = 'card p-3 mb-3 border grupa-radova-card';
    card.innerHTML = `
        <div class="mb-2">
            <label>Naziv</label>
            <select name="anekso_grupe_radova[new_${index}][naziv]" class="form-select select2 grupa-select">
                <option value="">-- izaberi --</option>
                ${grupeOptions}
            </select>
        </div>
        <div class="mb-2">
            <label>Vrste radova (multi-select)</label>
            <select name="anekso_grupe_radova[new_${index}][vrste_radova][]" class="form-select select2 vrste-select" multiple>
                ${vrsteOptions}
            </select>
        </div>
        <div class="mb-2">
            <label>Napomena / Avans</label>
            <textarea name="anekso_grupe_radova[new_${index}][avans]" class="form-control"></textarea>
        </div>
        <button type="button" class="btn btn-sm btn-danger remove-grupa">Obriši</button>
    `;
    container.appendChild(card);

    initSelect2(card);
    setupGrupaFilter(card);
});

document.querySelectorAll('.remove-grupa').forEach(btn => {
    btn.onclick = () => btn.closest('.grupa-radova-card').remove();
});

// Initialize select2 and filter for existing cards
document.querySelectorAll('.grupa-radova-card').forEach(card => {
    initSelect2(card);
    setupGrupaFilter(card);
});

function initSelect2(card) {
    $(card).find('.select2').select2({
        placeholder: function() {
            return $(this).is('[multiple]') ? 'Izaberite vrste radova' : 'Izaberite';
        },
        allowClear: true
    });
}

function setupGrupaFilter(card) {
    const grupaSelect = card.querySelector('.grupa-select');
    const vrsteSelect = card.querySelector('.vrste-select');
    if (grupaSelect && vrsteSelect) {
        const filterOptions = () => {
            const selectedGrupa = grupaSelect.value;
            const options = vrsteSelect.querySelectorAll('option');
            options.forEach(option => {
                if (selectedGrupa === '' || option.getAttribute('data-grupa') === selectedGrupa) {
                    option.style.display = '';
                } else {
                    option.style.display = 'none';
                    option.selected = false;
                }
            });
            $(vrsteSelect).trigger('change.select2');
        };
        grupaSelect.addEventListener('change', filterOptions);
        filterOptions(); // trigger on load
    }
}
</script>
@endpush
