<div class="modal fade" id="placeniMaterijaliImportModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">{{ __('materials_import.title') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('ui.close') }}"></button>
            </div>
            <form method="POST" action="{{ route('nabavke.placeni-materijali.import') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    @if(!empty($showProjectSelect))
                        <div class="mb-3">
                            <label class="form-label">{{ __('ui.project') }}</label>
                            <select name="project_id" class="form-select" required>
                                <option value="">{{ __('materials_import.select_project') }}</option>
                                @foreach(($projects ?? []) as $p)
                                    <option value="{{ $p->id }}">
                                        {{ $p->zavodni_broj ? $p->zavodni_broj . ' — ' : '' }}{{ $p->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <input type="hidden" name="project_id" id="placeni_materijali_import_project_id" value="">
                        <div class="alert alert-info py-2 mb-3">
                            {{ __('ui.project') }}: <strong id="placeni_materijali_import_project_name">—</strong>
                        </div>
                    @endif
                    <div class="mb-3">
                        <label class="form-label">{{ __('materials_import.excel_report') }}</label>
                        <input type="file" name="file" class="form-control" accept=".xlsx,.xls,.csv" required>
                        <div class="form-text">{{ __('materials_import.columns_help') }}</div>
                    </div>
                    <p class="small text-muted mb-0">{{ __('materials_import.replace_help') }}</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ __('ui.cancel') }}</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-upload"></i> {{ __('dashboard.import_materials') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const idInput = document.getElementById('placeni_materijali_import_project_id');
    const nameEl = document.getElementById('placeni_materijali_import_project_name');

    document.querySelectorAll('.js-open-placeni-materijali-import').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const pid = this.getAttribute('data-project-id') || '';
            const pname = this.getAttribute('data-project-name') || '—';
            if (idInput) idInput.value = pid;
            if (nameEl) nameEl.textContent = pname;
        });
    });
});
</script>
@endpush
@endonce
