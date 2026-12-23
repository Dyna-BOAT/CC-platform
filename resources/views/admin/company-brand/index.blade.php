@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width:720px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="mb-0">Izgled firme</h3>
        <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary">{{ __('ui.back') }}</a>
    </div>

    <p class="text-muted">Naziv i logo se vide na prijavi, početnoj strani i u meniju. Dok logo nije postavljen, ostaje Structura Concept.</p>

    <div class="card">
        <div class="card-body">
            <div class="mb-4">
                <img src="{{ $logoUrl }}" alt="{{ $displayName }}" style="max-height:96px; max-width:280px;">
            </div>

            <form method="POST" action="{{ route('admin.company-brand.update') }}" enctype="multipart/form-data">
                @csrf
                <div class="mb-3">
                    <label for="display_name" class="form-label">Naziv firme</label>
                    <input id="display_name" name="display_name" type="text" class="form-control" maxlength="120"
                           value="{{ old('display_name', $displayName) }}" required>
                    @error('display_name')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>
                <div class="mb-3">
                    <label for="logo" class="form-label">Logo (PNG, JPG ili WEBP, do 2 MB)</label>
                    <input id="logo" name="logo" type="file" class="form-control" accept="image/png,image/jpeg,image/webp">
                    @error('logo')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                </div>
                <button class="btn btn-warning" type="submit">Sačuvaj</button>
            </form>

            @if($hasCustomLogo)
                <form method="POST" action="{{ route('admin.company-brand.clear-logo') }}" class="mt-3">
                    @csrf
                    <button class="btn btn-outline-secondary" type="submit">Vrati podrazumevani logo</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection
