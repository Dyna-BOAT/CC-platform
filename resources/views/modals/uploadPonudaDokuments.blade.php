
<div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('ponude.upload') }}" enctype="multipart/form-data" class="modal-content">
            @csrf
            <input type="text" name="tender_id" value="{{ $tender->naziv }}" hidden />
            <div class="modal-header">
                <h5 class="modal-title" id="uploadModalLabel">Dodaj dokument ponude</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Dodaj odobrene kooperante:</label>
                    <input type="text" class="form-control userSearch komitentSearch" placeholder="Unesi ime ili email." autocomplete="off" />
                </div>
                <input type="hidden" name="lista_ponuda_id" id="listaPonudaId">
                <div class="mb-3">
                    <label for="files" class="form-label">Izaberi dokumente</label>
                    <input type="file" name="files[]" id="files" class="form-control" multiple required>
                    <small class="text-muted">Možeš izabrati više fajlova odjednom.</small>
                </div>
            </div>

            <div class="modal-footer">
                <button type="submit" class="btn btn-outline-dark btn-sm">Upload</button>
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Otkaži</button>
            </div>
        </form>
    </div>
</div>