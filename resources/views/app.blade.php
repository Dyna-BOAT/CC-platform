<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="light">
<head>
    <meta charset="utf-8">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('favicon.png') }}?v=2">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title inertia>{{ $companyBrandName ?? 'Structura Concept' }}</title>
    <meta name="company-brand" content="{{ $companyBrandName ?? 'Structura Concept' }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>

    @vite(['resources/js/inertia.js', 'resources/css/offer-comparison.css'])
    @inertiaHead
</head>
<body>
    @if(($uiMenuTemplateCode ?? 'level_2') === 'level_2')
        @include('layouts.sidebar-level2')
    @else
        @include('layouts.navigation-template1')
    @endif

    <div class="d-flex flex-column min-vh-100 bg-washlight {{ ($uiMenuTemplateCode ?? 'level_2') === 'level_2' ? 'ui-level2-shell' : '' }}">
        <main class="flex-fill">
            @if(isset($uiMenuProject) && $uiMenuProject)
                @include('layouts.project-breadcrumbs')
            @endif
            <div>
                @inertia
            </div>
        </main>

        <footer class="bg-white border-top mt-auto">
            <div class="container py-3 d-flex justify-content-between align-items-center">
                <div class="small text-muted">&copy; {{ date('Y') }} {{ $companyBrandName ?? 'Structura Concept' }}</div>
                <div>
                    <nav class="d-flex gap-3 small">
                        @auth
                            @if(auth()->user()->hasAnyRole(['admin', 'superadmin']))
                                <a href="{{ route('admin.languages.index') }}" class="text-decoration-none">
                                    {{ __('language.admin_title') }}
                                </a>
                            @endif
                        @endauth
                        <a href="{{ route('uputstvo.index') }}" class="text-decoration-none">{{ __('ui.instructions') }}</a>
                        <a href="{{ route('kategorije.spisak') }}" class="text-decoration-none">{{ __('ui.work_categories') }}</a>
                    </nav>
                </div>
            </div>
        </footer>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
