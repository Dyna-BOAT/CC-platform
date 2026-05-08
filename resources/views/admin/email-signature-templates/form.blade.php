@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $isEdit = $template->exists ?? false;
    $headerUrl = $isEdit ? $template->headerImageUrl() : null;
    $footerUrl = $isEdit ? $template->footerImageUrl() : null;
@endphp
<div class="container py-3" style="max-width: 900px;">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h3 class="mb-0">{{ $isEdit ? 'Izmeni šablon' : 'Novi šablon potpisa' }}</h3>
        <a href="{{ route('admin.email-signatures.index') }}" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Nazad na listu
        </a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          action="{{ $isEdit ? route('admin.email-signatures.update', $template) : route('admin.email-signatures.store') }}"
          enctype="multipart/form-data" class="card p-3">
        @csrf
        @if($isEdit) @method('PUT') @endif

        <div class="mb-3">
            <label class="form-label fw-semibold">Naziv šablona</label>
            <input type="text" name="name" class="form-control" required
                value="{{ old('name', $template->name) }}"
                placeholder="npr. Maj 2026 — HUGS Foundation">
            <div class="form-text">Interni naziv da lakše prepoznate šablon u listi.</div>
        </div>

        <hr>

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label fw-semibold">Slika (gornja, npr. logo)</label>
                @if($headerUrl)
                    <div class="mb-2">
                        <img src="{{ $headerUrl }}" style="max-width:100%;max-height:160px;object-fit:contain;border:1px solid #eee;padding:6px;">
                        <div class="form-check mt-1">
                            <input type="checkbox" name="remove_header_image" value="1" class="form-check-input" id="rm_header">
                            <label class="form-check-label" for="rm_header">Ukloni postojeću sliku</label>
                        </div>
                    </div>
                @endif
                <input type="file" name="header_image" accept="image/*" class="form-control">
                <div class="form-text">Preporučena širina: do 600 px. PNG sa providnom pozadinom radi najbolje.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold">Slika (donja, npr. mesečni vizual)</label>
                @if($footerUrl)
                    <div class="mb-2">
                        <img src="{{ $footerUrl }}" style="max-width:100%;max-height:160px;object-fit:contain;border:1px solid #eee;padding:6px;">
                        <div class="form-check mt-1">
                            <input type="checkbox" name="remove_footer_image" value="1" class="form-check-input" id="rm_footer">
                            <label class="form-check-label" for="rm_footer">Ukloni postojeću sliku</label>
                        </div>
                    </div>
                @endif
                <input type="file" name="footer_image" accept="image/*" class="form-control">
                <div class="form-text">Preporučena širina: do 600 px.</div>
            </div>
        </div>

        <hr>

        <div class="mb-3">
            <label class="form-label fw-semibold">Tekst koji se menja mesečno</label>
            <textarea name="body_html" class="form-control" rows="6" placeholder="Paragraf koji se prikazuje između dve slike u potpisu mejla...">{{ old('body_html', $template->body_html) }}</textarea>
            <div class="form-text">Dozvoljeni tagovi: &lt;p&gt;, &lt;br&gt;, &lt;strong&gt;, &lt;em&gt;, &lt;u&gt;, &lt;a&gt;, &lt;ul&gt;, &lt;ol&gt;, &lt;li&gt;.</div>
        </div>

        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label fw-semibold">Tekst pre linka</label>
                <input type="text" name="learn_more_text" class="form-control"
                    value="{{ old('learn_more_text', $template->learn_more_text) }}"
                    placeholder="npr. Learn more">
            </div>
            <div class="col-md-8">
                <label class="form-label fw-semibold">URL (Learn more / saznaj više)</label>
                <input type="text" name="learn_more_url" class="form-control"
                    value="{{ old('learn_more_url', $template->learn_more_url) }}"
                    placeholder="https://structuraconcept.com/focus-on-the-future">
            </div>
        </div>

        <hr>

        <div class="form-check mb-3">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="form-check-input" id="is_active"
                {{ old('is_active', $template->is_active) ? 'checked' : '' }}>
            <label for="is_active" class="form-check-label">
                <strong>Aktivan šablon</strong> — koristi ovaj šablon u svim mejlovima koji se šalju iz aplikacije.
            </label>
            <div class="form-text">Aktiviranje ovog šablona automatski deaktivira sve ostale.</div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-success">
                <i class="bi bi-save"></i> Sačuvaj
            </button>
            <a href="{{ route('admin.email-signatures.index') }}" class="btn btn-outline-secondary">Otkaži</a>
        </div>
    </form>
</div>
@endsection
