<!-- Modal Folder-->
<div class="modal fade" id="alarmModalFolder" tabindex="-1" aria-labelledby="alarmModalFolder" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content p-4">
            <div class="modal-header">
                <h5 class="modal-title">Napravi novi folder</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>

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

            <p class="mt-4">
                Dokumentacija | {{ request()->segment(4) }}
                @if(request()->segment(5)) | {{ request()->segment(5) }} @endif
                @if(request()->segment(6)) | {{ request()->segment(6) }} @endif
            </p>

            <form action="{{ route('create.folder', $project->id) }}" method="POST" enctype="form-data" class="space-y-4">
                @csrf
                <div class="mb-3">
                    <label for="folder_name" class="p-2 block text-sm font-medium text-gray-700">Ime fascikle:</label>
                    <input type="text" name="folder_name" id="folderName" class="form-control" />
                    <input type="hidden" name="project_id" value="{{ $project->id }}" />
                    <input type="hidden" name="current_path" value="{{ url()->current() }}" />
                </div>

                <div class="text-end">
                    <button type="submit" class="btn btn-primary">Kreiraj folder</button>
                </div>
            </form>
        </div>
    </div>
</div>
