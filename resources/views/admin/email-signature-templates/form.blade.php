@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $isEdit = $template->exists ?? false;
    $headerUrl = $isEdit ? $template->headerImageUrl() : null;
    $footerUrl = $isEdit ? $template->footerImageUrl() : null;
    $defaultCompanyName = 'STRUCTURA CONCEPT doo';
    $defaultCompanyAddress = 'Južni bulevar 84, 11000 Belgrade';
    $defaultCompanyWebsite = 'www.structuraconcept.com';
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
        <p class="text-muted small mb-3">
            Redosled u mejlu: logo (280 px) → podaci iz naloga → firma → linija → naslov → tekst → Learn more → velika slika (520 px).
        </p>

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label fw-semibold">Logo (gornja slika)</label>
                @if($headerUrl)
                    <div class="mb-2">
                        <img src="{{ $headerUrl }}" style="max-width:280px;max-height:160px;object-fit:contain;border:1px solid #eee;padding:6px;">
                        <div class="form-check mt-1">
                            <input type="checkbox" name="remove_header_image" value="1" class="form-check-input" id="rm_header">
                            <label class="form-check-label" for="rm_header">Ukloni postojeću sliku</label>
                        </div>
                    </div>
                @endif
                <input type="file" name="header_image" accept="image/*" class="form-control">
                <div class="form-text">Širina u mejlu: 280 px. PNG sa providnom pozadinom radi najbolje.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-semibold">Velika slika (donja)</label>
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
                <div class="form-text">Širina u mejlu: 520 px (ista kao ceo blok potpisa).</div>
            </div>
        </div>

        <hr>

        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <label class="form-label fw-semibold">Naziv firme</label>
                <input type="text" name="company_name" class="form-control"
                    value="{{ old('company_name', $template->company_name ?? $defaultCompanyName) }}"
                    placeholder="{{ $defaultCompanyName }}">
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold">Adresa</label>
                <input type="text" name="company_address" class="form-control"
                    value="{{ old('company_address', $template->company_address ?? $defaultCompanyAddress) }}"
                    placeholder="{{ $defaultCompanyAddress }}">
            </div>
            <div class="col-md-4">
                <label class="form-label fw-semibold">Sajt</label>
                <input type="text" name="company_website" class="form-control"
                    value="{{ old('company_website', $template->company_website ?? $defaultCompanyWebsite) }}"
                    placeholder="{{ $defaultCompanyWebsite }}">
            </div>
        </div>
        <div class="form-text mb-3">Prikazuje se u jednom redu ispod ličnog dela potpisa (iz profila).</div>

        <hr>

        <div class="mb-3">
            <label class="form-label fw-semibold">Naslov mesečnog teksta</label>
            <input type="text" name="body_title" class="form-control"
                value="{{ old('body_title', $template->body_title) }}"
                placeholder="npr. STRUCTURA CONCEPT supports the HUGS Foundation">
        </div>

        <div class="mb-3">
            <label class="form-label fw-semibold">Tekst (ispod naslova)</label>
            <textarea name="body_html" class="form-control" rows="6" placeholder="Paragraf koji se menja mesečno...">{{ old('body_html', $template->body_html) }}</textarea>
            <div class="form-text">Dozvoljeni tagovi: &lt;p&gt;, &lt;br&gt;, &lt;strong&gt;, &lt;em&gt;, &lt;u&gt;, &lt;a&gt;, &lt;ul&gt;, &lt;ol&gt;, &lt;li&gt;.</div>
        </div>

        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label fw-semibold">Tekst pre linka</label>
                <input type="text" name="learn_more_text" class="form-control"
                    value="{{ old('learn_more_text', $template->learn_more_text ?: 'Learn more') }}"
                    placeholder="Learn more">
            </div>
            <div class="col-md-8">
                <label class="form-label fw-semibold">URL (pre velike slike)</label>
                <input type="text" name="learn_more_url" class="form-control"
                    value="{{ old('learn_more_url', $template->learn_more_url) }}"
                    placeholder="structuraconcept.com/focus-on-the-future">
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
