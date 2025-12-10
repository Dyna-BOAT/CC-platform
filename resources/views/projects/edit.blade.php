@extends('layouts.app')
@section('content')
<div class="container mx-auto p-6"> 
    <h1 class="text-2xl font-bold mb-4">Izmeni projekat</h1>

    @if ($errors->any())
        <div class="mb-4 p-2 bg-red-100 text-red-800 rounded">
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('projects.update', $project) }}" method="POST" class="space-y-4">
        @csrf
        @method('PUT')

        <div>
            <label for="name" class="form-label">Naziv</label>
            <input type="text" name="name" id="name" value="{{ old('name', $project->name) }}" class="form-control" required>
        </div>

        <div>
            <label for="email" class="form-label">Email</label>
            <input type="email" name="email" id="email" value="{{ old('email', $project->email) }}" class="form-control" required>
        </div>

        <div>
            <label for="password" class="form-label">Password</label>
            <input type="text" name="password" id="password" value="{{ old('password', $project->password) }}" class="form-control" required>
        </div>

        <div>
            <label for="investitor" class="form-label">Investitor</label>
            <input type="text" name="investitor" id="investitor" value="{{ old('investitor', $project->investitor) }}" class="form-control">
        </div>

        <div>
            <label for="google_client_id" class="form-label">Google Client ID</label>
            <input type="text" name="google_client_id" id="google_client_id" value="{{ old('google_client_id', $project->google_client_id) }}" class="form-control">
        </div>

        <div>
            <label for="google_client_secret" class="form-label">Google Client Secret</label>
            <input type="text" name="google_client_secret" id="google_client_secret" value="{{ old('google_client_secret', $project->google_client_secret) }}" class="form-control">
        </div>
        <div>
            <label for="google_refresh_token" class="form-label">Google Refresh Token</label>
            <input type="text" name="google_refresh_token" id="google_refresh_token" value="{{ old('google_refresh_token', $project->google_refresh_token) }}" class="form-control">
        </div>  
        <div>
            <label for="google_folder_id" class="form-label">Google Folder ID</label>
            <input type="text" name="google_folder_id" id="google_folder_id" value="{{ old('google_folder_id', $project->google_folder_id) }}" class="form-control">
        </div>


        <div>
            <button type="submit" class="btn btn-primary">Sačuvaj izmene</button>
            <a href="{{ route('projects.index') }}" class="btn btn-secondary">Otkaži</a>
        </div>
    </form> 
</div>
@endsection 