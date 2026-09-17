@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width:1100px;">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h3 class="mb-0">{{ __('language.admin_title') }}</h3>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('admin.languages.template') }}" class="btn btn-outline-primary">
                <i class="bi bi-file-earmark-excel"></i> {{ __('language.serbian_template') }}
            </a>
            <a href="{{ route('admin.languages.english') }}" class="btn btn-success">
                <i class="bi bi-file-earmark-excel"></i> {{ __('language.english_file') }}
            </a>
        </div>
    </div>

    @if(session('success')) <div class="alert alert-success">{{ session('success') }}</div> @endif
    @if(session('error')) <div class="alert alert-danger">{{ session('error') }}</div> @endif
    @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <div class="card shadow-sm mb-4">
        <div class="card-header fw-semibold">{{ __('language.upload_translation') }}</div>
        <div class="card-body">
            <form method="POST" action="{{ route('admin.languages.preview') }}" enctype="multipart/form-data" class="row g-3 align-items-end">
                @csrf
                <div class="col-md-4">
                    <label class="form-label">{{ __('language.language_name') }}</label>
                    <input name="name" class="form-control" required placeholder="English" value="{{ old('name') }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label">{{ __('language.language_code') }}</label>
                    <input name="code" class="form-control" required placeholder="en" value="{{ old('code') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('language.translation_file') }}</label>
                    <input type="file" name="file" class="form-control" accept=".xlsx,.xls" required>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-primary w-100">{{ __('language.preview') }}</button>
                </div>
            </form>
            <div class="small text-muted mt-2">{{ __('language.serbian_fallback') }}</div>
        </div>
    </div>

    <div class="row g-3">
        @foreach($languages as $language)
            @php($languageStats = $stats[$language->id])
            <div class="col-lg-6">
                <div class="card h-100 {{ $language->is_active ? 'border-success' : '' }}">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <strong>{{ $language->name }} <span class="text-muted">({{ $language->code }})</span></strong>
                        @if($language->is_active)
                            <span class="badge bg-success">{{ __('language.active_language') }}</span>
                        @endif
                    </div>
                    <div class="card-body">
                        <div class="mb-2">
                            {{ __('language.translated') }}: <strong>{{ $languageStats['translated'] }}/{{ $languageStats['total'] }}</strong>
                            · {{ __('language.missing') }}: <strong>{{ $languageStats['missing'] }}</strong>
                        </div>
                        @unless($language->is_active)
                            <form method="POST" action="{{ route('admin.languages.activate', $language) }}" class="mb-3">
                                @csrf
                                <button class="btn btn-sm btn-success">{{ __('language.activate') }}</button>
                            </form>
                        @endunless

                        @if($language->imports->isNotEmpty())
                            <div class="small fw-semibold mb-1">Istorija verzija</div>
                            <div class="list-group list-group-flush">
                                @foreach($language->imports as $import)
                                    <div class="list-group-item px-0 d-flex justify-content-between align-items-center gap-2">
                                        <span>
                                            v{{ $import->version }} · {{ $import->row_count }} prevoda
                                            <small class="text-muted d-block">{{ $import->created_at?->format('d.m.Y H:i') }}</small>
                                        </span>
                                        @if((int)$language->current_version !== (int)$import->version)
                                            <form method="POST" action="{{ route('admin.languages.rollback', [$language, $import]) }}">
                                                @csrf
                                                <button class="btn btn-sm btn-outline-secondary">{{ __('language.rollback') }}</button>
                                            </form>
                                        @else
                                            <span class="badge bg-secondary">{{ __('language.version') }} {{ $import->version }}</span>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
