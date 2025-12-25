@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <div class="col-md-12 mb-3" style="overflow:hidden">
        <button type="button" class="btn btn-sm btn-warning btn-outline-dark col-md-6" style="float:left" data-bs-toggle="modal"
            data-bs-target="#alarmModalDokument">
            <small style="font-weight:500;">Dodaj dokument <span style="box-shadow: 0 0 5px rgba(0,0,0,0.2);">📄</span></small>
        </button>
        <button type="button" class="btn btn-sm btn-warning btn-outline-dark col-md-6" style="float:left" data-bs-toggle="modal"
            data-bs-target="#alarmModalFolder">
            <small style="font-weight:500;">Napravi folder <span style="box-shadow: 0 0 5px rgba(0,0,0,0.2);">📁</span></small>
        </button>
    </div>
</div>

@if(auth()->user()->hasRole(['superadmin-admin-pro']))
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
                <tr>
                    <td>
                        <a href="{{ route('projects.folder', ['project' => $project, 'path' => $folder['path']]) }}"
                            class="text-decoration-none fw-semibold"
                            data-bs-toggle="tooltip"
                            title="Otvori folder '{{ $folder['name'] }}'">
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
                                <a href="{{ $file['link'] }}" target="_blank"
                                    class="d-block text-truncate text-decoration-none"
                                    data-bs-toggle="tooltip"
                                    title="{{ $file['name'] }}">
                                    📄 {{ $file['name'] }}
                                </a>
                            @endforeach
                        @endif
                    </td>

                    <td class="text-end">
                        @if(auth()->user()->hasRole(['superadmin', 'admin']))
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
                <div class="">
                    <div class="card shadow-sm d-flex flex-row align-items-center"
                        data-bs-toggle="tooltip" title="{{ $document['name'] }}">
                        <div class="fs-4 me-2">📄</div>
                        <div class="flex-grow-1">
                            <a href="{{ $document['link'] }}" target="_blank"
                                class="text-decoration-none text-truncate d-block">
                                {{ $document['name'] }}
                            </a>
                        </div>
                        @if(auth()->user()->hasRole(['superadmin', 'admin']))
                        <form method="POST" action="{{ route('delete.file') }}" class="ms-2">
                            @csrf
                            <input type="hidden" name="file_id" value="{{ $document['id'] }}">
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
                        <input type="file" name="file" id="file" style="display:none;">
                        <span id="fileName" class="ms-2 text-muted">Nije izabrano</span>

                        @error('file')
                            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <input type="hidden" name="current_path" value="{{ url()->current() }}">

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

            <p class="mt-4">Dokumentacija | {{ request()->segment(4) }}
                @if(request()->segment(5)) | {{ request()->segment(5) }} @endif
                @if(request()->segment(6)) | {{ request()->segment(6) }} @endif
            </p>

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
@endsection
