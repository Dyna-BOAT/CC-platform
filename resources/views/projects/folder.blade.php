@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $canManageDocumentation = $canManageDocumentation ?? \App\Support\ProjectFolderAccess::canAccess(auth()->user(), $project, $path ?? '');
    $canCreateDocumentation = $canCreateDocumentation ?? \App\Support\ProjectFolderAccess::canCreate(auth()->user(), $project, $path ?? '');
@endphp
<div class="container">
    <div class="col-md-12 mb-3" style="overflow:hidden">
        <button type="button" class="btn btn-sm btn-warning btn-outline-dark col-md-6" style="float:left" data-bs-toggle="modal"
            data-bs-target="#alarmModalDokument">
            <small style="font-weight:500;">Dodaj dokument <span style="box-shadow: 0 0 2px rgba(0,0,0,0.8);">📄</span></small>
        </button>
        @if(!empty($canCreateDocumentation))
        <button type="button" class="btn btn-sm btn-warning btn-outline-dark col-md-6" style="float:left" data-bs-toggle="modal"
            data-bs-target="#alarmModalFolder">
            <small style="font-weight:500;">Napravi folder <span style="box-shadow: 0 0 2px rgba(0,0,0,0.8);">📁</span></small>
        </button>
        @endif
        @include('projects.partials.documentation-stats')
    </div>
</div>

@if(auth()->user()->hasRole(['superadmin', 'admin']))
<form action="{{ route('structure.create', $project->id) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
    @csrf
    <button type="submit" class="btn btn-sm btn-outline-dark ms-2 col-md-3">
        Dodaj semu dokumentacije
    </button>
</form>
@endif
@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

<div class="container">
    <a href="{{ route('uputstvo.organizacija-dokumentacije') }}" 
        class="btn btn-sm btn-warning btn-outline-dark mt-3 mb-3" 
        target="_blank"
        data-bs-toggle="tooltip" 
        style="float:right";
        title="Uputstvo za organizaciju dokumentacije">
        <span style="font-size: 1.5em; text-shadow: 0 0 2px rgba(0,0,0,0.8);">📖</span> Uputstvo<span style="font-size: 1em;"> ↗</span>
</a>
<!-- <span class="me-3">Dokumentacija | {{ request()->segment(4) }}
    @if(request()->segment(5)) | {{ request()->segment(5) }} @endif
    @if(request()->segment(6)) | {{ request()->segment(6) }} @endif
    </span> -->
</div>
<div class="container" style="overflow:hidden">
    <!-- Folderi -->
    <div id="foldersContainer" class="col-md-12" style="float:left">
        @php
            $rootFolders = collect($folders)->sortBy('name')->values()->all();
        @endphp
        <h6 class="">📁 Folderi</h6>
        <table class="table table-hover align-middle">
            <tbody>
                @foreach($rootFolders as $folder)
                    @php
                        $folderSafeId = \Illuminate\Support\Str::slug($folder['name'] ?? 'folder') . '-' . substr(md5($folder['path'] ?? ($folder['name'] ?? '')), 0, 6);
                    @endphp
                <tr>
                    <td>
                        <a href="{{ route('projects.folder', ['project' => $project, 'path' => $folder['path']]) }}"
                            class="text-decoration-none fw-semibold uputstvo-tooltip"
                            data-uputstvo-key="{{ $folder['name'] }}">
                            📁 {{ $folder['name'] }}
                        </a><br>
                        <small class="text-muted">
                            @if(!empty($folder['last_modified']))
                                — {{ $folder['last_modified']->format('d.m.Y H:i') }}
                            @endif
                        </small>
                    </td>

                    <td>
                        @if(!empty($folder['documents']))
                            @foreach($folder['documents'] as $file)
                                @php
                                    $fileId = $file['id'] ?? $file['file_id'] ?? $file['path'] ?? null;
                                @endphp

                                @if($fileId)
                                    <a href="{{ !empty($file['link']) ? $file['link'] : route('projects.file.view', ['project' => $project->id, 'fileId' => $fileId]) }}"
                                        target="_blank"
                                        class="d-block text-truncate text-decoration-none"
                                        data-bs-toggle="tooltip"
                                        title="{{ $file['name'] }}">
                                        📄 {{ $file['name'] }}
                                    </a>
                                @else
                                    <div class="d-block text-truncate" title="{{ $file['name'] }}">📄 {{ $file['name'] }}</div>
                                @endif
                            @endforeach
                        @endif
                    </td>

                    <td class="text-end">
                        @if(!empty($folder['can_manage']))
                        <form method="POST" action="{{ route('delete.folder') }}" class="d-inline">
                                @csrf
                                <input type="hidden" name="folder_name" value="{{ $folder['name'] }}">
                                <input type="hidden" name="project_id" value="{{ $project->id }}">
                                <input type="hidden" name="current_path" value="{{ url()->current() }}">
                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                    data-bs-toggle="tooltip"
                                    title="Obriši folder"
                                    onclick="return confirm('Da li ste sigurni da želite da obrišete folder {{ $folder['name'] }}?');">
                                    ✖
                                </button>
                            </form>
                        @endif

                        @if(!empty($folder['can_manage']))
                        <!-- Rename folder -->
                        <!-- <button type="button" class="btn btn-sm btn-outline-secondary ms-2" data-bs-toggle="modal" data-bs-target="#renameFolderModal-{{ $folder['name'] }}" title="Preimenuj folder"> -->
                            <button type="button" class="btn btn-sm btn-outline-secondary ms-2" data-bs-toggle="modal" data-bs-target="#renameFolderModal-{{ $folderSafeId }}" title="Preimenuj folder">
                                ✏️
                        </button>
                            <div class="modal fade" id="renameFolderModal-{{ $folderSafeId }}" tabindex="-1" aria-labelledby="renameFolderLabel-{{ $folderSafeId }}" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content p-3"> 
                                    <form action="{{ route('rename.folder') }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="folder_name" value="{{ $folder['name'] }}">
                                        <input type="hidden" name="project_id" value="{{ $project->id }}">
                                        <input type="hidden" name="current_path" value="{{ url()->current() }}">
                                        <input type="hidden" name="google_folder_id" value="{{ $folder['google_folder_id'] ?? '' }}">
                                        <div class="modal-header">
                                                <h5 class="modal-title" id="renameFolderLabel-{{ md5($folder['path']) }}">Preimenuj folder</h5>
                                                    <h5 class="modal-title" id="renameFolderLabel-{{ $folderSafeId }}">Preimenuj folder</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                                        </div>
                                        <div class="modal-body">
                                           
                                            <div class="mb-3">
                                                        <label for="new_folder_name_{{ $folderSafeId }}" class="form-label">Novi naziv</label>
                                                        <input id="new_folder_name_{{ $folderSafeId }}" name="new_name" type="text" class="form-control" value="{{ $folder['name'] }}" required>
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
                        @endif

                        @include('projects.partials.alarm-modal', [
                            'project' => $project,
                            'folderName' => $folder['name'],
                            'folderHash' => md5($folder['name'])
                        ])
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <!-- Dokumenti -->
    @if($documents && count($documents) > 0)
    <div id="filesContainer" class="col-md-12" style="float:left; background-color:lightgrey; padding:15px; border-radius:1px; margin-left:20px; width:100%;">
        <h6 class="">📄 Dokumenta</h6>
        <div class="">
            @foreach($documents as $document)
                @if(!empty($document['link']))
                @php $docId = $document['id'] ?? $document['file_id'] ?? $document['path'] ?? null; @endphp
                <div class="">
                    <div class="card shadow-sm d-flex flex-row align-items-center"
                        data-bs-toggle="tooltip" title="{{ $document['name'] }}">
                        <div class="fs-4 me-2">📄</div>
                        <div class="flex-grow-1">
                            @if($docId)
                            <a href="{{ !empty($document['link']) ? $document['link'] : route('projects.file.view', ['project' => $project->id, 'fileId' => $docId]) }}"
                                target="_blank"
                                class="text-decoration-none text-truncate d-block">
                                {{ $document['name'] }}
                            </a>
                            @else
                            <div class="text-truncate">{{ $document['name'] }}</div>
                            @endif
                        </div>
                        @if($docId)
                        <a href="{{ route('projects.file.download', ['project' => $project->id, 'fileId' => $docId]) }}"
                            class="btn btn-sm btn-outline-primary me-2"
                            data-bs-toggle="tooltip"
                            title="Preuzmi fajl">
                            ⬇️
                        </a>
                        @endif
                        @if(!empty($canManageDocumentation) && $docId)
                        @php
                            $renameRoute = route('projects.drive.rename', ['project' => $project->id, 'file' => $docId]);
                        @endphp
                        <button type="button" class="btn btn-sm btn-outline-secondary me-2"
                                data-bs-toggle="modal" data-bs-target="#renameModal-{{ $docId }}" title="Preimenuj dokument">
                            ✏️
                        </button>
                        <div class="modal fade" id="renameModal-{{ $docId }}" tabindex="-1" aria-labelledby="renameModalLabel-{{ $docId }}" aria-hidden="true">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content p-3">
                                    <form action="{{ $renameRoute }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="current_path_folder" value="{{ $path ?? '' }}">
                                        <div class="modal-header">
                                            <h5 class="modal-title" id="renameModalLabel-{{ $docId }}">Preimenuj dokument</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label for="new_name_{{ $docId }}" class="form-label">Novi naziv</label>
                                                <input id="new_name_{{ $docId }}" name="new_name" type="text" class="form-control" value="{{ $document['name'] }}" required>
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
                        @endif
                        @if(!empty($canManageDocumentation))
                        <form method="POST" action="{{ route('delete.file') }}" class="ms-2">
                            @csrf
                            <input type="hidden" name="file_id" value="{{ $docId ?? '' }}">
                            <input type="hidden" name="project_id" value="{{ $project->id }}">
                            <input type="hidden" name="current_path" value="{{ url()->current() }}">
                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                data-bs-toggle="tooltip" title="Obriši dokument"
                                onclick="return confirm('Da li ste sigurni da želite da obrišete fajl {{ $document['name'] }}?');">
                                ✖
                            </button>
                        </form>
                        @endif
                    </div>
                </div>
                @endif
            @endforeach
        </div>
    </div>
    @endif
</div>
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
                <div>
                    <div class="mb-3">
                        <label for="file" class="btn btn-warning">
                            Izaberi dokument 📄
                        </label>
                        <input type="file" name="file[]" id="file" style="display:none;" multiple>
                        <span id="fileName" class="ms-2 text-muted">Nije izabrano</span>

                        @error('file')
                            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <input type="hidden" name="current_path" value="{{ url()->current() }}">
                    <input type="hidden" name="current_path_folder" value="{{ $path ?? '' }}">

                    <button type="submit" class="btn btn-secondary">Sačuvaj</button>
                </div>

                <div>
                    <input type="text" name="current_path" id="currentPathDokument" class="form-control" value="{{ url()->current() }}" hidden />
                </div>
            </form>
        </div>
    </div>
</div>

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

            <form action="{{ route('create.folder', $project->id) }}" method="POST" class="space-y-4">
                @csrf

                <div class="mb-3">
                    <label for="folder_name" class="p-2 block text-sm font-medium text-gray-700">Naziv foldera:</label>
                    <input type="text" name="folder_name" id="folderName" class="form-control" />
                    <input type="hidden" name="project_id" id="projectId" class="form-control" value="{{ $project->id }}" />
                    <input type="hidden" name="current_path" id="currentPathFolder" class="form-control" value="{{ url()->current() }}" />
                </div>

                <div class="mb-3">
                    <button type="submit"
                        class="px-4 py-2 bg-indigo-600 text-black rounded-md hover:bg-indigo-700">
                        Kreiraj folder
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Breadcrumbs i specijalni dugmići -->
@if(request()->segment(5) == '100 Komunikacija')
<div class="container mt-3 mb-4">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb bg-light p-2 rounded">
            <li class="breadcrumb-item">
                <a href="{{ route('projects.folder', $project) }}" class="btn btn-sm btn-outline-secondary" data-bs-toggle="tooltip">
                    Dokumentacija
                </a>
            </li>
            <li class="breadcrumb-item">
                <a href="{{ route('projects.folder', ['project' => $project, 'path' => request()->segment(4)]) }}" class="btn btn-sm btn-outline-secondary" data-bs-toggle="tooltip">
                    {{ request()->segment(4) }}
                </a>
            </li>
            @if(request()->segment(5))
            <li class="breadcrumb-item">
                <a href="{{ route('projects.folder', ['project' => $project, 'path' => request()->segment(4) . '/' . request()->segment(5)]) }}" class="btn btn-sm btn-outline-secondary" data-bs-toggle="tooltip">
                    {{ request()->segment(5) }}
                </a>
            </li>
            @endif
            @if(request()->segment(6))
            <li class="breadcrumb-item">
                <a href="{{ route('projects.folder', ['project' => $project, 'path' => request()->segment(4) . '/' . request()->segment(5) . '/' . request()->segment(6)]) }}" class="btn btn-sm btn-outline-secondary" data-bs-toggle="tooltip">
                    {{ request()->segment(6) }}
                </a>
            </li>
            @endif
        </ol>
    </nav>

    @include('projects.partials.communication-folder', [
        'project' => $project,
        'folders' => $folders,
        'documents' => $documents
    ])
</div>
@endif
    @push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize guidance tooltips for folder links using uputstvo content
            const uputstvoUrl = '{{ route('uputstvo.organizacija-dokumentacije') }}';

            function mapKeyToSectionId(key) {
                if (!key) return null;
                key = key.toString().toLowerCase();
                if (key.includes('1.0') || key.includes('administracija') || key.startsWith('1')) return 'admin';
                if (key.includes('2.0') || key.includes('komunikacija') || key.startsWith('2')) return 'komunikacija';
                if (key.includes('3.0') || key.includes('projektovanje') || key.startsWith('3')) return 'projektovanje';
                if (key.includes('4.0') || key.includes('izvodjenje') || key.startsWith('4')) return 'izvodjenje';
                return null;
            }

            // cache fetched sections
            const sectionCache = {};

            async function ensureSection(sectionId) {
                if (!sectionId) return null;
                if (sectionCache[sectionId]) return sectionCache[sectionId];
                try {
                    const res = await fetch(uputstvoUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                    const text = await res.text();
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(text, 'text/html');
                    const el = doc.getElementById(sectionId);
                    if (!el) {
                        sectionCache[sectionId] = null;
                        return null;
                    }
                    const body = el.querySelector('.accordion-body');
                    const summary = body ? (body.querySelector('p') ? body.querySelector('p').innerText.trim() : body.innerText.trim()) : el.innerText.trim();
                    sectionCache[sectionId] = summary;
                    return summary;
                } catch (e) {
                    console.error('Failed fetching uputstvo:', e);
                    sectionCache[sectionId] = null;
                    return null;
                }
            }

            document.querySelectorAll('.uputstvo-tooltip').forEach(async function(el) {
                const key = el.dataset.uputstvoKey || el.textContent || '';
                const sectionId = mapKeyToSectionId(key);
                const content = await ensureSection(sectionId);
                if (content) {
                    try {
                        new bootstrap.Tooltip(el, { title: content, placement: 'top', trigger: 'hover focus' });
                    } catch (e) {
                        console.warn('Tooltip init failed', e);
                    }
                }
            });
        });
        const fileInput = document.getElementById('file');
        const fileNameSpan = document.getElementById('fileName');
        fileInput.addEventListener('change', function() {
            const fileName = this.files[0] ? this.files[0].name : 'Nije izabrano';
            fileNameSpan.textContent = fileName;
        });
        fileInput.addEventListener('change', () => {
            const file = fileInput.files[0];
            if (file) {
                fileNameSpan.textContent = file.name;
            } else {
                fileNameSpan.textContent = 'Nije izabrano';
            }
        });
        document.addEventListener('click', e => {
            if (e.target.classList.contains('folder-item')) {
                const path = e.target.dataset.path;
                fetch(`/projects/{{ $project->id }}/folder/${encodeURIComponent(path)}`, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(r => r.json())
                    .then(data => {
                        // Ukloni stare dokumente, prikaži nove sa opcijom brisanja za admin
                        const container = document.querySelector('#documents-container');
                        if (!container) return;
                        const canManage = {{ !empty($canManageDocumentation) ? 'true' : 'false' }};
                        container.innerHTML = data.documents.map(d => {
                            const fileId = d.id || d.file_id || d.path || '';
                            let html = `<a href="${d.link}" target="_blank">${d.name}</a>`;
                            if (canManage && fileId) {
                                html += ` <button type="button" class="btn btn-sm btn-outline-danger ms-2" onclick="deleteDocument('${fileId}')">✖</button>`;
                            }
                            return `<div class=\"mb-1\">${html}</div>`;
                        }).join('');
                    });
            }
        });

        // Delete document via AJAX
        window.deleteDocument = function(fileId) {
            if (!confirm('Da li ste sigurni da želite da obrišete ovaj fajl?')) return;
            fetch('{{ route('delete.file') }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ file_id: fileId, project_id: '{{ $project->id }}', current_path: window.location.href })
            }).then(r => r.json())
              .then(json => {
                  if (json.success) {
                      location.reload();
                  } else {
                      alert(json.message || 'Neuspeh pri brisanju fajla');
                  }
              }).catch(err => {
                  console.error(err);
                  alert('Greška pri brisanju fajla');
              });
        }

        document.addEventListener("DOMContentLoaded", function() {
            document.querySelectorAll("input.userSearch").forEach(input => {
                const results = document.createElement("ul");
                results.className = "list-group position-absolute mt-1 w-100";
                input.parentNode.style.position = "relative";
                input.parentNode.appendChild(results);

                const selectedUsersContainer = document.createElement("div");
                selectedUsersContainer.className = "mt-2 d-flex flex-wrap gap-2";
                input.parentNode.appendChild(selectedUsersContainer);

                const hiddenInput = document.createElement("input");
                hiddenInput.type = "hidden";
                hiddenInput.name = "selected_users[]";
                input.parentNode.appendChild(hiddenInput);

                let timeout = null;
                let selectedUsers = [];

                input.addEventListener("input", function() {
                    const query = input.value.trim();
                    clearTimeout(timeout);
                    results.innerHTML = "";

                    if (query.length < 2) return;

                    timeout = setTimeout(() => {
                        fetch(`/users/search?q=${encodeURIComponent(query)}`)
                            .then(res => res.json())
                            .then(data => {
                                results.innerHTML = "";

                                if (!data.length) {
                                    results.innerHTML = `<li class="list-group-item">Nema rezultata</li>`;
                                    return;
                                }

                                data.forEach(user => {
                                    const li = document.createElement("li");
                                    li.className = "list-group-item list-group-item-action";
                                    li.textContent = `${user.name} (${user.email})`;
                                    li.dataset.id = user.id;

                                    li.addEventListener("click", () => {
                                        if (!selectedUsers.find(u => u.id === user.id)) {
                                            selectedUsers.push(user);

                                            const tag = document.createElement("span");
                                            tag.className = "badge bg-primary d-flex align-items-center gap-1";
                                            tag.style.padding = "0.5em 0.75em";
                                            tag.style.fontSize = "0.9em";

                                            const nameSpan = document.createElement("span");
                                            nameSpan.textContent = user.name;

                                            const removeBtn = document.createElement("button");
                                            removeBtn.type = "button";
                                            removeBtn.className = "btn-close btn-close-white btn-sm ms-1";
                                            removeBtn.style.fontSize = "0.6em";

                                            removeBtn.addEventListener("click", () => {
                                                selectedUsers = selectedUsers.filter(u => u.id !== user.id);
                                                tag.remove();
                                                updateHiddenInput();
                                            });

                                            tag.appendChild(nameSpan);
                                            tag.appendChild(removeBtn);
                                            selectedUsersContainer.appendChild(tag);

                                            updateHiddenInput();
                                        }

                                        input.value = "";
                                        results.innerHTML = "";
                                    });

                                    results.appendChild(li);
                                });
                            })
                            .catch(err => console.error("Greška:", err));
                    }, 300);
                });

                function updateHiddenInput() {
                    hiddenInput.value = selectedUsers.map(u => u.id);
                }
            });
        });
    </script>
    @endpush
@endsection

