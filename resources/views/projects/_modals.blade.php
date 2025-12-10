{{-- Modal: Izmena projekta --}}
<div class="modal fade" id="editProjectModal{{ $project->id }}" tabindex="-1"
     aria-labelledby="editProjectModalLabel{{ $project->id }}" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title">✏️ Izmeni projekat</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('projects.update', $project->id) }}">
                @csrf
                @method('PUT')

                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Naziv projekta</label>
                        <input type="text" name="name" class="form-control shadow-sm"
                               value="{{ $project->name }}" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Investitor</label>
                        <input type="text" name="investitor" class="form-control shadow-sm"
                               value="{{ $project->investitor }}" required>
                    </div>

                    {{-- Ako imaš dodatna polja, ubaci ih ispod --}}
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary">💾 Sačuvaj izmene</button>
                </div>
            </form>
        </div>
    </div>
</div>


{{-- Modal: Google podešavanja --}}
<div class="modal fade" id="googleSettingsModal{{ $project->id }}" tabindex="-1"
     aria-labelledby="googleSettingsModalLabel{{ $project->id }}" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title">
                    ⚙️ Google podešavanja – {{ $project->name }}
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                {{-- Osvežavanje refresh tokena --}}
                <form method="POST" action="{{ route('google.auth', $project->id) }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-warning btn-sm mb-3">
                        🔄 Osveži Refresh Token
                    </button>
                </form>

                {{-- Forma za ažuriranje Google parametara --}}
                <form method="POST" action="{{ route('projects.update', $project->id) }}">
                    @csrf
                    @method('PUT')

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Client ID</label>
                        <input type="text" name="google_client_id" class="form-control shadow-sm"
                               value="{{ $project->google_client_id }}">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Client Secret</label>
                        <input type="text" name="google_client_secret" class="form-control shadow-sm"
                               value="{{ $project->google_client_secret }}">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Refresh Token</label>
                        <input type="text" name="google_refresh_token" class="form-control shadow-sm"
                               value="{{ $project->google_refresh_token }}">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Folder ID</label>
                        <input type="text" name="google_folder_id" class="form-control shadow-sm"
                               value="{{ $project->google_folder_id }}">
                    </div>

                    <div class="modal-footer bg-light mt-4">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Otkaži</button>
                        <button type="submit" class="btn btn-danger">💾 Sačuvaj podešavanja</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
