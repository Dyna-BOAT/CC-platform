<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <link rel="icon" type="image/x-icon"
        href="https://images.squarespace-cdn.com/content/v1/5d89d4eaafd4fc4e074e17c3/b73f9cda-44d1-4315-b61e-41197e6bbfc9/favicon.ico">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Structura Concept</title>

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <!-- Tailwind & Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/tailwindcss@3.3.3/dist/tailwind.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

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
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        }
    </style>
    @stack('head')
</head>

<body>
    <div class="min-vh-100 bg-washlight pt-2 mt-1">
        @isset($header)
        <header class="bg-warning shadow-sm mb-4">
            <div class="container py-4">
                {{ $header }}
            </div>
        </header>
        @endisset

        <main>
            @isset($slot)
            {{ $slot }}
            @else
            @yield('content')
            @endisset
        </main>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    @stack('scripts')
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

    .bg-washlight {
        background-color: #f8f9fa;
    }

    /* TinyMCE toolbar z-index fix */
    .tox.tox-tinymce {
        z-index: 2000 !important;
    }
</style>