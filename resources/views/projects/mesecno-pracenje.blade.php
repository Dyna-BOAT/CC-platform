@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="mb-0">📅 Mesečno praćenje projekta — {{ $project->name }}</h3>
            <div class="text-muted small">
                Stranica za mesečni pregled (popunjavanje po šablonu).
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">
                ← Nazad na projekat
            </a>
        </div>
    </div>

    <div class="alert alert-info mb-3">
        Ova sekcija je dodata kao nova kartica. Sledeći korak je da prebacimo šablon iz Excel-a u unosna polja i dodamo čuvanje po projektu/mesecu.
    </div>

    <div class="card">
        <div class="card-header bg-light">
            <strong>2. Mesečno praćenje (šablon)</strong>
        </div>
        <div class="card-body">
            <div class="text-muted">
                Placeholder. Reci mi da li želiš da se vodi po mesecu (dropdown Jan–Dec + godina) i da li se snima više zapisa (svaki mesec novi) ili jedna forma koja se “prepisuje”.
            </div>
        </div>
    </div>
</div>
@endsection

