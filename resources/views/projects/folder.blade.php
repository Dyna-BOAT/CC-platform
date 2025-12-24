@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-3">

    <h4>Dokumentacija za projekat #{{ $project->name }}</h4>
    <div class="col-md-12 mb-3" style="overflow:hidden">
        <button type="button" class="btn btn-sm btn-warning btn-outline-dark col-md-6" style="float:left" data-bs-toggle="modal"
            data-bs-target="#alarmModalDokument">
            <small>Dodaj dokument 📄</small>
        </button>
        <button type="button" class="btn btn-sm btn-warning btn-outline-dark col-md-6" style="float:left" data-bs-toggle="modal"
            data-bs-target="#alarmModalFolder">
            <small>Napravi folder 📁</small>
        </button>
    </div>
</div>

@if(auth()->user()->hasRole(['superadmin', 'admin', 'izvrsni']))
<form action="{{ route('structure.create', $project->id) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
    @csrf
    <button type="submit" class="btn btn-sm btn-outline-dark ms-2 col-md-3">
        Dodaj semu dokumentacije
    </button>
</form>
@endif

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
                    <div class="mt-4">
                        <button type="submit" class="btn btn-secondary">
                            Sačuvaj
                        </button>
                    </div>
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
                    <label for="folder_name" class="p-2 block text-sm font-medium text-gray-700">Ime fascikle:</label>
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

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif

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
