<!-- Modal Dokument-->
<div class="modal fade" id="alarmModalDokument" tabindex="-1" aria-labelledby="alarmModalDokument" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="padding: 15px;">
            @if(session('success'))
            <div class="bg-green-200 text-green-800 p-2 rounded mb-4">
                {{ session('success') }}
            </div>
            @endif

            @if(session('error'))
            <div class="bg-red-200 text-red-800 p-2 rounded mb-4">
                {{ session('error') }}
            </div>
            @endif

            <form action="{{ route('google.upload', $project->id) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div class="mb-3">
                    <label for="file" class="btn btn-warning">Izaberi dokument 📄</label>
                    <input type="file" name="file[]" id="file" style="display:none;" multiple>
                    <span id="fileName" class="ms-2 text-muted">Nije izabrano</span>
                    @error('file')
                    <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <input type="hidden" name="current_path" value="{{ url()->current() }}">
                <div class="text-end">
                    <button type="submit" class="btn btn-secondary">Sačuvaj</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const input = document.getElementById('file');
    const label = document.getElementById('fileName');
    if (!input || !label) return;
    input.addEventListener('change', function() {
        const names = Array.from(input.files || []).map(f => f.name);
        label.textContent = names.length ? names.join(', ') : 'Nije izabrano';
    });
});
</script>
