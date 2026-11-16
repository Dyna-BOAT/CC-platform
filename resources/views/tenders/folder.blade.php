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
        <div class="col-md-5">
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
        <div class="col-md-7 bg-light p-3 rounded">
            <h5 class="fw-bold mb-3">📄 Dokumenti</h5>
            @if(!empty($insideFinalOffer))
                <p class="small mb-2">Ovo je folder finalne ponude. Ovde se ništa ne označava. Predmer sa cenama ostaje u ovom folderu.</p>
            @elseif(!empty($canDefineIzvodjenje))
                <p class="small text-muted mb-2">Štikliraj fajlove, pa iznad primeni akciju na sve označene. Folder finalne ponude se ne menja.</p>
                <form id="izvodjenje-oznake" method="POST" action="{{ route('tenders.izvodjenje-dokument') }}" class="d-flex flex-wrap gap-1 mb-3">
                    @csrf
                    <input type="hidden" name="tender_id" value="{{ $tender->id }}">
                    <input type="hidden" name="return_path" value="{{ $currentPath }}">
                    <button type="submit" name="akcija" value="izvodjenje" class="btn btn-sm btn-outline-success">Označi za izvođenje</button>
                    <button type="submit" name="akcija" value="predmer" class="btn btn-sm btn-outline-primary" title="Cene neće biti prikazane.">Označi predmer za izvođenje</button>
                    <button type="submit" name="akcija" value="ukloni" class="btn btn-sm btn-outline-secondary">Ukloni oznaku</button>
                </form>
            @endif
            @php
                $canCommentDocs = $canCommentDocs ?? false;
                $documentComments = $documentComments ?? collect();
            @endphp
            @if(count($documents) > 0)
            <ul class="list-group">
                @foreach($documents as $index => $document)
                @php
                    $docPath = trim((string) ($document['path'] ?? ''));
                    $docComments = $documentComments->get($docPath, collect());
                @endphp
                <li class="list-group-item">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                    @if(!empty($canDefineIzvodjenje) && empty($insideFinalOffer))
                        <input type="checkbox" class="form-check-input mt-1 js-izvodjenje-file" name="selected[]" value="{{ $index }}" form="izvodjenje-oznake" aria-label="Izaberi {{ $document['name'] }}">
                        <input type="hidden" name="files[{{ $index }}][path]" value="{{ $document['path'] }}" form="izvodjenje-oznake">
                        <input type="hidden" name="files[{{ $index }}][name]" value="{{ $document['name'] }}" form="izvodjenje-oznake">
                        <input type="hidden" name="files[{{ $index }}][file_id]" value="{{ $document['file_id'] ?? '' }}" form="izvodjenje-oznake">
                    @endif
                    <div class="flex-grow-1">
                        <a href="{{ $document['link'] }}" target="_blank" class="text-decoration-none">
                            📄 {{ $document['name'] }}
                        </a>
                        <div class="mt-1">
                            @if(!empty($document['za_izvodjenje']))
                                <span class="badge text-bg-success">Za izvođenje</span>
                            @endif
                            @if(!empty($document['je_predmer']))
                                <span class="badge text-bg-primary" title="Cene neće biti prikazane.">Predmer za izvođenje</span>
                            @endif
                            @if($docComments->isNotEmpty())
                                <span class="badge text-bg-secondary">{{ $docComments->count() }} komentar{{ $docComments->count() === 1 ? '' : 'a' }}</span>
                            @endif
                        </div>
                    </div>
                    @if($canManageDocs ?? true)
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
                    @endif
                    </div>

                    @if($canCommentDocs && $docPath !== '')
                        <div class="mt-2 border-top pt-2">
                            <div class="fw-semibold small mb-1">Komentari</div>
                            @forelse($docComments as $comment)
                                <div class="bg-white border rounded p-2 mb-2 small">
                                    <div class="d-flex justify-content-between gap-2 text-muted mb-1">
                                        <strong class="text-dark">{{ $comment->user?->name ?? 'Korisnik' }}</strong>
                                        <span>{{ optional($comment->created_at)->format('d.m.Y H:i') }}</span>
                                    </div>
                                    @if((int) $comment->user_id === (int) auth()->id())
                                        <form method="POST" action="{{ route('tender.folder.comments.update', [$tender, $comment]) }}" class="mb-1">
                                            @csrf
                                            @method('PUT')
                                            <input type="hidden" name="return_path" value="{{ $currentPath }}">
                                            <textarea name="body" class="form-control form-control-sm mb-1" rows="2" maxlength="5000" required>{{ $comment->body }}</textarea>
                                            <button type="submit" class="btn btn-sm btn-outline-primary">Sačuvaj izmenu</button>
                                        </form>
                                        <form method="POST" action="{{ route('tender.folder.comments.destroy', [$tender, $comment]) }}" onsubmit="return confirm('Obrisati svoj komentar?');">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="return_path" value="{{ $currentPath }}">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Obriši</button>
                                        </form>
                                    @else
                                        <div style="white-space:pre-wrap;">{{ $comment->body }}</div>
                                    @endif
                                </div>
                            @empty
                                <p class="small text-muted mb-2">Još nema komentara.</p>
                            @endforelse
                            <form method="POST" action="{{ route('tender.folder.comments.store', $tender) }}">
                                @csrf
                                <input type="hidden" name="source_path" value="{{ $docPath }}">
                                <input type="hidden" name="return_path" value="{{ $currentPath }}">
                                <div class="input-group input-group-sm">
                                    <textarea name="body" class="form-control" rows="2" maxlength="5000" required placeholder="Dodaj komentar na ovaj dokument…"></textarea>
                                    <button type="submit" class="btn btn-outline-primary">Sačuvaj</button>
                                </div>
                            </form>
                        </div>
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

<script>
document.getElementById('izvodjenje-oznake')?.addEventListener('submit', function (event) {
    if (!document.querySelector('.js-izvodjenje-file:checked')) {
        event.preventDefault();
        alert('Štikliraj bar jedan fajl.');
    }
});
</script>
@endsection