            <div class="modal fade" id="uploadModal" tabindex="-1" aria-labelledby="uploadModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ route('ponude.upload') }}" enctype="multipart/form-data" class="modal-content">
                        @csrf
                        <input type="text" name="tender_name" value="{{ $tender->naziv }}" hidden />
                        <div class="modal-header">
                            <h5 class="modal-title" id="uploadModalLabel">Dodaj dokument ponude</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>

                        <div class="modal-body">
                            <label for="poslovni_partner_id_{{ $ponuda->id }}" class="form-label">Poslovni partner</label>
                            <select name="poslovni_partner_id" id="poslovni_partner_id_{{ $ponuda->id }}" class="form-select" required>
                                @foreach($poslovniPartneri as $partner)
                                <option value="{{ $partner->id }}" @if($ponuda->poslovni_partner_id == $partner->id) selected @endif>{{ $partner->naziv }}</option>
                                @endforeach
                            </select>
                            <input type="hidden" name="lista_ponuda_id" id="listaPonudaId">
                            <input type="hidden" name="tender_id" value="{{ $tender->id }}">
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