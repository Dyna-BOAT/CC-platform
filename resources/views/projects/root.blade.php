@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container">
    <h1 class="text-xl font-bold mb-4">Root folderi projekta: {{ $project->name }}</h1>

    <div class="mb-4">
        <a href="{{ route('projects.index') }}" class="text-gray-600 underline">← Nazad na listu projekata</a>
    </div>

    <ul class="list-disc ml-6">
        @foreach($rootFolders as $folder)
            <li>
                📁 <a href="{{ route('projects.folder', ['project' => $project->id, 'path' => $folder]) }}" 
                      class="text-blue-600 underline">
                    {{ basename($folder) }}
                </a>
            </li>
        @endforeach
    </ul>
</div>
@endsection
