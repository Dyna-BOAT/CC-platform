<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-bs-theme="light">

<head>
    <meta charset="utf-8">
    <link rel="icon" href="{{ asset('favicon.ico') }}?v=2" sizes="any">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v=2">
    <link rel="apple-touch-icon" href="{{ asset('favicon.png') }}?v=2">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', $companyBrandName ?? 'Structura Concept')</title>
    <meta name="company-brand" content="{{ $companyBrandName ?? 'Structura Concept' }}">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Select2 -->
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <!-- Alpine.js -->
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <!-- <script type="module">
        import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@10/dist/mermaid.esm.min.mjs';
        mermaid.initialize({
            startOnLoad: true
        });
    </script> -->
    @stack('head')
</head>

<body>
    @if(($uiMenuTemplateCode ?? 'level_2') === 'level_2')
        @include('layouts.sidebar-level2')
    @else
        @include('layouts.navigation-template1')
    @endif
    <div class="d-flex flex-column min-vh-100 bg-washlight {{ ($uiMenuTemplateCode ?? 'level_2') === 'level_2' ? 'ui-level2-shell' : '' }}">
        @isset($header)
        <header class="bg-warning shadow-sm">
            <div class="container py-3">
                {{ $header }}
            </div>
        </header>
        @endisset

        <main class="flex-fill">
            @if(isset($uiMenuProject) && $uiMenuProject)
                @include('layouts.project-breadcrumbs')
            @endif
            <!-- <div class="container py-4"> -->
            <div>
                @if (session('success') || session('info') || session('error') || session('warning') || (isset($errors) && $errors->any()))
                    <div class="container py-3">
                        @if (session('success'))
                            <div class="alert alert-success mb-2">{{ session('success') }}</div>
                        @endif
                        @if (session('info'))
                            <div class="alert alert-info mb-2">{{ session('info') }}</div>
                        @endif
                        @if (session('warning'))
                            <div class="alert alert-warning mb-2">{{ session('warning') }}</div>
                        @endif
                        @if (session('error'))
                            <div class="alert alert-danger mb-2">{{ session('error') }}</div>
                        @endif
                        @if (isset($errors) && $errors->any())
                            <div class="alert alert-danger mb-0">
                                <div class="fw-semibold mb-1">{{ __('ui.errors') }}:</div>
                                <ul class="mb-0">
                                    @foreach ($errors->all() as $e)
                                        <li>{{ $e }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                @endif
                @isset($slot)
                {{ $slot }}
                @else
                @yield('content')
                @endisset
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
                        <span class="text-muted" title="{{ __('language.active_language') }}">
                            {{ strtoupper($activePlatformLanguage->code ?? app()->getLocale()) }}
                        </span>
                        <a href="{{ route('uputstvo.index') }}" class="text-decoration-none">{{ __('ui.instructions') }}</a>
                        <a href="{{ route('kategorije.spisak') }}" class="text-decoration-none">{{ __('ui.work_categories') }}</a>
                        <a href="{{ url('/politika-koriscenja') }}" class="text-decoration-none">{{ __('ui.usage_policy') }}</a>
                        <a href="{{ url('/privatnost') }}" class="text-decoration-none">{{ __('ui.privacy') }}</a>
                        <a href="{{ url('/uslovi') }}" class="text-decoration-none">{{ __('ui.terms') }}</a>
                    </nav>
                </div>
            </div>
        </footer>
    </div>
    <!-- Footer -->
   
    <!-- Dark Theme Toggle Script -->
    <script>
        // Load theme from localStorage or default to light
        const savedTheme = localStorage.getItem('theme') || 'light';
        document.documentElement.setAttribute('data-bs-theme', savedTheme);

        // Toggle theme function
        function toggleTheme() {
            const currentTheme = document.documentElement.getAttribute('data-bs-theme');
            const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', newTheme);
            localStorage.setItem('theme', newTheme);
            
            // Update button icon
            const btn = document.getElementById('themeToggle');
            if (btn) {
                btn.innerHTML = newTheme === 'dark' ? '☀️' : '🌙';
            }
        }

        // Update button icon on load
        document.addEventListener('DOMContentLoaded', function() {
            const btn = document.getElementById('themeToggle');
            if (btn) {
                btn.innerHTML = savedTheme === 'dark' ? '☀️' : '🌙';
            }
        });
    </script>

    <script>
        // Disable Bootstrap tooltips globally by removing the attributes and
        // observing the DOM for changes so attributes added later are removed too.
        function disableTooltipsOnce(root = document) {
            root.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function(el){
                el.removeAttribute('data-bs-toggle');
            });
            // remove native title tooltips as well
            root.querySelectorAll('[title]').forEach(function(el){
                // keep data-title if needed for accessibility, but remove browser tooltip
                el.dataset.title = el.getAttribute('title');
                el.removeAttribute('title');
            });
        }

        try { disableTooltipsOnce(); } catch(e){}

        document.addEventListener('DOMContentLoaded', function(){
            try { disableTooltipsOnce(); } catch(e){}
        });

        // MutationObserver to catch dynamic additions/attribute changes
        (function(){
            const observer = new MutationObserver(function(mutations){
                mutations.forEach(function(m){
                    if (m.type === 'childList') {
                        m.addedNodes && m.addedNodes.forEach(function(node){
                            if (node.nodeType === 1) disableTooltipsOnce(node);
                        });
                    }
                    if (m.type === 'attributes') {
                        const target = m.target;
                        if (target && target.getAttribute && (target.hasAttribute('data-bs-toggle') || target.hasAttribute('title'))) {
                            disableTooltipsOnce(target);
                        }
                    }
                });
            });
            observer.observe(document.documentElement || document.body, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['data-bs-toggle','title']
            });
            // stop observing after a short period to avoid long-term overhead
            setTimeout(() => observer.disconnect(), 30000);
        })();
    </script>

    <script>
        window.partnerPoreznaOznaka = function (partner) {
            if (partner && partner.pib_oznaka) {
                return partner.pib_oznaka;
            }
            const raw = String((partner && partner.drzava) || '').trim().toLowerCase().replace(/\s+/g, ' ');
            const value = raw.replace(/^(republika|republic of)\s+/, '');
            return (value === 'hrvatska' || value === 'croatia' || value === 'hr') ? 'OIB' : 'PIB';
        };
    </script>
    @stack('scripts')
    @include('includes.password-toggle')
</body>

</html>

<style>
    body {
        background-color: darkgrey;
    }

    .btn-warning {
        background-color: #FFD400 !important;
    }

    .bg-warning {
        background-color: #FFD400 !important;
    }

    .btn-warning:hover {
        color: black !important;
    }

    /* Primary: tamnija plava (kao stari hover), hover = teget */
    :root {
        --bs-primary: #0b5ed7;
        --bs-primary-rgb: 11, 94, 215;
        --bs-primary-hover: #062a52;
        --bs-link-color: #0b5ed7;
        --bs-link-hover-color: #062a52;
    }

    .btn-primary {
        --bs-btn-color: #fff;
        --bs-btn-bg: #0b5ed7;
        --bs-btn-border-color: #0b5ed7;
        --bs-btn-hover-color: #fff;
        --bs-btn-hover-bg: #062a52;
        --bs-btn-hover-border-color: #051f3d;
        --bs-btn-focus-shadow-rgb: 11, 94, 215;
        --bs-btn-active-color: #fff;
        --bs-btn-active-bg: #051f3d;
        --bs-btn-active-border-color: #041833;
        --bs-btn-disabled-bg: #0b5ed7;
        --bs-btn-disabled-border-color: #0b5ed7;
    }

    .btn-outline-primary {
        --bs-btn-color: #0b5ed7;
        --bs-btn-border-color: #0b5ed7;
        --bs-btn-hover-color: #fff;
        --bs-btn-hover-bg: #062a52;
        --bs-btn-hover-border-color: #051f3d;
        --bs-btn-active-color: #fff;
        --bs-btn-active-bg: #051f3d;
        --bs-btn-active-border-color: #041833;
        --bs-btn-disabled-color: #0b5ed7;
        --bs-btn-disabled-border-color: #0b5ed7;
    }

    .bg-primary {
        background-color: #0b5ed7 !important;
    }

    .text-primary {
        color: #0b5ed7 !important;
    }

    .border-primary {
        border-color: #0b5ed7 !important;
    }

    .link-primary {
        color: #0b5ed7 !important;
    }

    .link-primary:hover,
    .link-primary:focus {
        color: #062a52 !important;
    }

    .bg-washlight {
        background-color: #f8f9fa;
    }

    .bg-darkblue {
        background-color: #184ea3 !important;
        color: #fff !important;
    }

    /* Spreči horizontalni „shift“ / desni prazan prostor na mobilnom */
    html, body {
        max-width: 100%;
        overflow-x: clip;
    }
    body {
        position: relative;
    }

    .lg-container {
        width: 100%;
        max-width: 100%;
        margin-left: auto;
        margin-right: auto;
        padding-left: 0.75rem;
        padding-right: 0.75rem;
        box-sizing: border-box;
    }

    /* TinyMCE toolbar z-index fix */
    .tox.tox-tinymce {
        z-index: 2000 !important;
    }

    /* Dark Theme - Force all backgrounds to black and text to white */
    [data-bs-theme="dark"] body,
    [data-bs-theme="dark"] div,
    [data-bs-theme="dark"] .container,
    [data-bs-theme="dark"] .card,
    [data-bs-theme="dark"] .table,
    [data-bs-theme="dark"] .modal-content,
    [data-bs-theme="dark"] .bg-light,
    [data-bs-theme="dark"] .bg-white,
    [data-bs-theme="dark"] .bg-washlight,
    [data-bs-theme="dark"] nav,
    [data-bs-theme="dark"] header,
    [data-bs-theme="dark"] footer,
    [data-bs-theme="dark"] section,
    [data-bs-theme="dark"] aside {
        background-color: #000000 !important;
    }

    [data-bs-theme="dark"] *:not(.btn):not(.badge):not(.alert):not(.bg-darkblue) {
        color: #ffffff !important;
    }

    [data-bs-theme="dark"] .bg-darkblue {
        background-color: #184ea3 !important;
        color: #fff !important;
    }

    [data-bs-theme="dark"] .btn {
        background-color: #333333 !important;
        color: #ffffff !important;
        border-color: #555555 !important;
    }

    [data-bs-theme="dark"] .btn:hover {
        background-color: #444444 !important;
    }

    [data-bs-theme="dark"] input,
    [data-bs-theme="dark"] textarea,
    [data-bs-theme="dark"] select {
        background-color: #1a1a1a !important;
        color: #ffffff !important;
        border-color: #555555 !important;
    }

    [data-bs-theme="dark"] .form-control,
    [data-bs-theme="dark"] .form-select {
        background-color: #1a1a1a !important;
        color: #ffffff !important;
    }

    [data-bs-theme="dark"] .table {
        background-color: #000000 !important;
    }

    [data-bs-theme="dark"] .table td,
    [data-bs-theme="dark"] .table th {
        background-color: #000000 !important;
        border-color: #333333 !important;
    }

    [data-bs-theme="dark"] a {
        color: #66b3ff !important;
    }

    [data-bs-theme="dark"] a:hover {
        color: #99ccff !important;
    }
</style>