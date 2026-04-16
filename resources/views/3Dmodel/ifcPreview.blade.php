@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<style>
    body,
    html {
        margin: 0;
        height: 100%;
        overflow: hidden;
    }

    #viewer-container {
        width: 100%;
        height: 100vh;
    }
</style>

<div id="viewer-container"></div>

@vite('resources/js/app.js')

<script>
    document.addEventListener('DOMContentLoaded', () => {
        // Serve from same origin (storage:link required)
        window.ifcFileUrls = @json($ifcUrls ?? [($ifcUrl ?? asset('storage/ifc/' . ($ifcFileName ?? '1.ifc')))]);
        try {
            console.log('IFC URLs:', window.ifcFileUrls, 'count=', Array.isArray(window.ifcFileUrls) ? window.ifcFileUrls.length : '(not array)');
        } catch (e) {}
        // Use ThreeJS + IFCLoader (web-ifc-three) instead of web-ifc-viewer wrapper
        window.initIfcThreeViewer(window.ifcFileUrls);
    });
</script>

@endsection