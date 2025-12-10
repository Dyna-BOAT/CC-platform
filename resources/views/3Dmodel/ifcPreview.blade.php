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
        // window.initIfcViewer("{{ asset('storage/ifc/1.ifc') }}");
        window.ifcFileUrl = "http://localhost:8001/storage/ifc/1.ifc";
        window.initIfcViewer();
    });
</script>

@endsection