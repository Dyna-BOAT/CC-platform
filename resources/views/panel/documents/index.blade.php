@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="col-md-12 mt-4" style="overflow:hidden;">
    @foreach($project->folders as $folder)
    <div class="card mb-3 col-md-6"  style="float:left;">
        <div class="card-header">
            <h5>{{ $folder->structureFolder->name }}</h5>
            <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#assignRoleModal{{ $folder->id }}">
                Dodeli rolu
            </button>
        </div>
        <div class="card-body">
            @if($folder->structureFolder->description)
            <p>{{ $folder->structureFolder->description }}</p>
            @endif

            @if($folder->roles->isNotEmpty())
            <h6>Roles:</h6>
            @foreach($folder->roles as $role)
            <span class="badge bg-success me-1">{{ $role->name }}</span>
            @endforeach
            @else
            <p>No roles assigned.</p>
            @endif
        </div>
    </div>
    <!-- Modal -->
    <div class="modal fade" id="assignRoleModal{{ $folder->id }}" tabindex="-1" aria-labelledby="assignRoleLabel{{ $folder->id }}" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST" action="{{ route('folders.assignRoleStore', $folder->id) }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="assignRoleLabel{{ $folder->id }}">Dodeli rolu: {{ $folder->structureFolder->name }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="role_id{{ $folder->id }}" class="form-label">Izaberi rolu</label>
                            <select class="form-select" id="role_id{{ $folder->id }}" name="role_id" required>
                                <option value="">-- Izaberi --</option>
                                @foreach($roles as $role)
                                <option value="{{ $role->id }}">{{ $role->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                        <button type="submit" class="btn btn-primary">Dodeli rolu</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @endforeach
</div>

@endsection