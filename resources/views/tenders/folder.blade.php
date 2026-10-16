@php use Illuminate\Support\Str; @endphp

@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <!-- <h5 class="fw-bold">Tender: {{ $tender->name }}</h5> -->

        <div class="col-md-12 row">
            @if($canManageDocs ?? true)
            <button class="col-md-6 btn btn-sm bg-warning btn-outline-dark" data-bs-toggle="modal" data-bs-target="#createFolderModal">
                <small>Novi folder <span style="box-shadow: 0 0 2px rgba(0,0,0,0.8);">📁</span></small>
            </button>
            <button class="col-md-6 btn btn-sm bg-warning btn-outline-dark" data-bs-toggle="modal" data-bs-target="#uploadFileModal">
                <small>Otpremi dokument <span style="box-shadow: 0 0 2px rgba(0,0,0,0.8);">📄</span></small>
            </button>
            @endif
        </div>
    </div>

    {{-- Poruke o uspehu i greškama --}}
    @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
    <div class="alert alert-warning">{{ session('warning') }}</div>
    @endif
    @if(!empty($listingWarning))
    <div class="alert alert-info">{{ $listingWarning }}</div>
    @endif

    {{-- Breadcrumb navigacija --}}
    <!-- @if(!empty($currentPath))
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            @php
            $segments = explode('/', $currentPath);
            $url = '';
            @endphp
            @foreach($segments as $segment)
            @php $url .= ($url ? '/' : '') . $segment; @endphp
            <li class="breadcrumb-item {{ $loop->last ? 'active' : '' }}">
                @if(!$loop->last)
                <a href="{{ route('tenders.folder', ['tender' => $tender->id, 'path' => $url]) }}">
                    {{ $segment }}
                </a>
                @else
                @if($segment === 'Tenderi' && auth()->user()->hasAnyRole(['admin','superadmin','Direktor']))
                {{ $segment }}
                @endif
                ️@if($segment !== 'Tenderi')
                {{ $segment }}
                ️@endif
                @endif
            </li>
            @endforeach
        </ol>
    </nav>
    @endif -->

    <div class="row">
        {{-- 📁 Folderi --}}
        <div class="col-md-8">
            <h5 class="fw-bold mb-2">📁 Folderi</h5>
            @if(count($folders) > 0)
            <table class="table table-hover align-middle">
                <tbody>
                    @foreach($folders as $folder)
                    <tr>
                        <td>
                            <a href="{{ route('tenders.folder', ['tender' => $tender->id, 'path' => $folder['path']]) }}"
                                class="text-decoration-none fw-semibold">
                                📁 {{ $folder['name'] }}
                            </a>
                        </td>
                        <td class="text-end">
                            <form method="POST" action="{{ route('tenders.folder.delete', $tender->id) }}" class="d-inline">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="folder_path" value="{{ Str::afterLast(request()->path(), 'Tenderi/') }}">
                                <button type="submit"
                                    onclick="return confirm('Da li ste sigurni da želite da obrišete folder {{ $folder['name'] }}?')"
                                    class="btn btn-sm btn-outline-danger">
                                    ✖
                                </button>
                            </form>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
            @else
            <p class="text-muted">Nema podfoldera u ovom direktorijumu.</p>
            @endif
        </div>

        {{-- 📄 Dokumenti --}}
        <div class="col-md-4 bg-light p-3 rounded">
            <h5 class="fw-bold mb-3">📄 Dokumenti</h5>
            @if(!empty($insideFinalOffer))
                <p class="small mb-2">Ovo je folder finalne ponude. Ovde se ništa ne označava. Predmer sa cenama ostaje u ovom folderu.</p>
            @elseif(!empty($canDefineIzvodjenje))
                <p class="small text-muted mb-2">Označite dokumenta koja izvođenje sme da otvori. Folder finalne ponude se ne menja.</p>
            @endif
            @if(count($documents) > 0)
            <ul class="list-group">
                @foreach($documents as $document)
                <li class="list-group-item">
                    <div class="d-flex justify-content-between align-items-center gap-2">
                    <a href="{{ $document['link'] }}" target="_blank" class="text-decoration-none text-truncate">
                        📄 {{ $document['name'] }}
                    </a>
                    <form method="POST" action="{{ route('tenders.file.delete', $tender->id) }}" class="ms-2">
                        @csrf
                        @method('DELETE')
                        <input type="hidden" name="file_path" value="{{ $document['path'] }}">
                        <button type="submit"
                            onclick="return confirm('Obrisati dokument {{ $document['name'] }}?')"
                            class="btn btn-sm btn-outline-danger">
                            ✖
                        </button>
                    </form>
                    </div>
                    @if(!empty($canDefineIzvodjenje) && empty($insideFinalOffer))
                        <form method="POST" action="{{ route('tenders.izvodjenje-dokument') }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="tender_id" value="{{ $tender->id }}">
                            <input type="hidden" name="path" value="{{ $document['path'] }}">
                            <input type="hidden" name="name" value="{{ $document['name'] }}">
                            <input type="hidden" name="file_id" value="{{ $document['file_id'] ?? '' }}">
                            <input type="hidden" name="return_path" value="{{ $currentPath }}">
                            <button type="submit" class="btn btn-sm {{ !empty($document['za_izvodjenje']) ? 'btn-success' : 'btn-outline-secondary' }}">
                                {{ !empty($document['za_izvodjenje']) ? 'Dostupno za izvođenje' : 'Označi za izvođenje' }}
                            </button>
                        </form>
                    @endif
                </li>
                @endforeach
            </ul>
            @else
            <p class="text-muted">Nema dokumenata u ovom folderu.</p>
            @endif
        </div>
    </div>
</div>

{{-- 🔸 Modal: Kreiraj folder --}}
<div class="modal fade" id="createFolderModal" tabindex="-1" aria-labelledby="createFolderLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content p-4">
            <h5 class="modal-title mb-3">📁 Novi folder</h5>
            <form method="POST" action="{{ route('tenders.folder.create', $tender->id) }}">
                @csrf
                <input type="hidden" name="current_path" value="{{ $currentPath }}">
                <div class="mb-3">
                    <label for="folder_name" class="form-label">Naziv foldera</label>
                    <input type="text" name="folder_name" id="folder_name" class="form-control" required>
                    <input type="text" name="current_path"class="form-control" value="{{ Str::afterLast(request()->path(), 'folder/') }}">
                </div>
                <div class="text-end">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary">Kreiraj</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- 🔸 Modal: Upload fajla --}}
<div class="modal fade" id="uploadFileModal" tabindex="-1" aria-labelledby="uploadFileLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content p-4">
            <h5 class="modal-title mb-3">📄 Otpremi dokument</h5>
            <form method="POST" action="{{ route('tenders.file.upload', $tender->id) }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="current_path" value="{{ $currentPath }}">
                <div class="mb-3">
                    <label for="file" class="form-label">Izaberi fajl</label>
                    <input type="file" name="files[]" id="file" class="form-control" multiple required>
                    <input type="hidden" name="tender_id" value="{{ $tender->id }}">
                </div>
                <div class="text-end">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-success">Otpremi</button>
                </div>
            </form>

        </div>
    </div>
</div>

@endsection