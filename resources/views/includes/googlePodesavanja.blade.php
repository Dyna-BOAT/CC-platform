 <div class="modal fade" id="googleSettingsModal{{ $tender->id }}" tabindex="-1" aria-labelledby="googleSettingsModalLabel{{ $tender->id }}" aria-hidden="true">
     <div class="modal-dialog modal-lg modal-dialog-centered">
         <div class="modal-content">
             <div class="modal-header bg-light">
                 <h5 class="modal-title" id="googleSettingsModalLabel{{ $tender->id }}">Google podešavanja – {{ $tender->name }}</h5>
                 <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
             </div>
             <form method="POST" action="{{ route('google.tender', $tender->id) }}" class="d-inline">
                 @csrf
                 <button type="submit" class="btn btn-warning btn-sm mb-2">
                     🔄 Osveži Refresh Token
                 </button>
             </form>

             <form method="POST" action="{{ route('tenders.update', $tender->id) }}">
                 @csrf
                 @method('PUT')
                 <div class="modal-body">
                     <div class="mb-3">
                         <label class="form-label">Client ID</label>
                         <input type="text" name="google_client_id" class="form-control" value="{{ $tender->google_client_id }}">
                     </div>

                     <div class="mb-3">
                         <label class="form-label">Client Secret</label>
                         <input type="text" name="google_client_secret" class="form-control" value="{{ $tender->google_client_secret }}">
                     </div>
                     <div class="mb-3">
                         <label class="form-label">Refresh Token</label>
                         <input type="text" name="google_refresh_token" class="form-control" value="{{ $tender->google_refresh_token }}">
                     </div>

                     <div class="mb-3">
                         <label class="form-label">Folder ID</label>
                         <input type="text" name="google_folder_id" class="form-control" value="{{ $tender->google_folder_id }}">
                     </div>
                 </div>
                 <div class="modal-footer">
                     <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                     <button type="submit" class="btn btn-primary">Sačuvaj</button>
                 </div>
             </form>
         </div>
     </div>
 </div>