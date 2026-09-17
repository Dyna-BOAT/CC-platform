@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width:1100px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="mb-0">{{ __('language.preview') }}: {{ $stage['name'] }} ({{ $stage['code'] }})</h3>
        <a href="{{ route('admin.languages.index') }}" class="btn btn-outline-secondary">{{ __('ui.back') }}</a>
    </div>

    @if($stage['errors'])
        <div class="alert alert-danger">
            <strong>Excel nije spreman za objavu:</strong>
            <ul class="mb-0">@foreach($stage['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @else
        <div class="alert alert-success">
            Validno je {{ count($stage['translations']) }} prevoda.
            Nedostaje {{ count($missing) }} pojmova koji će ostati na srpskom.
        </div>
    @endif

    <div class="table-responsive mb-3" style="max-height:60vh;">
        <table class="table table-sm table-bordered align-middle">
            <thead class="table-dark position-sticky top-0">
                <tr><th>Ključ</th><th>Srpski pojam</th><th>Prevod</th><th>Status</th></tr>
            </thead>
            <tbody>
                @foreach($source as $key => $serbian)
                    @php($translated = $stage['translations'][$key] ?? '')
                    <tr>
                        <td><code>{{ $key }}</code></td>
                        <td>{{ $serbian }}</td>
                        <td>{{ $translated ?: '—' }}</td>
                        <td>
                            <span class="badge {{ $translated ? 'bg-success' : 'bg-warning text-dark' }}">
                                {{ $translated ? __('language.translated') : __('language.missing') }}
                            </span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if(!$stage['errors'])
        <form method="POST" action="{{ route('admin.languages.publish') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <button class="btn btn-success">{{ __('language.publish') }}</button>
        </form>
    @endif
</div>
@endsection
