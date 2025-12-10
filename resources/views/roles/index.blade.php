@extends('layouts.app')
@include('layouts.navigation')
@section('content')

<div class="container mt-4">
    <h2 class="mb-4">Lista uloga</h2>

    <table class="table table-bordered">
        <thead>
            <tr>
                <th>ID</th>
                <th>Naziv uloge</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach($roles as $role)
            <tr>
                <td>{{ $role->id }}</td>
                <td>{{ $role->name }}</td>
                <td>
                      <button class="btn btn-sm btn-primary"
                        data-bs-toggle="modal"
                        data-bs-target="#editRoleModal"
                        data-id="{{ $role->id }}"
                        data-name="{{ $role->name }}">
                        Izmeni
                    </button>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>

<!-- Modal za izmenu uloge -->
<div class="modal fade" id="editRoleModal" tabindex="-1" aria-labelledby="editRoleModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="PUT" id="editRoleForm" action="{{ route('role.update', $role->id) }}">
            @csrf
            @method('PUT')
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editRoleModalLabel">Izmena uloge</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="roleName" class="form-label">Naziv uloge</label>
                        <input type="text" class="form-control" id="roleName" name="name" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-success">Sačuvaj izmene</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const editModal = document.getElementById('editRoleModal');
    editModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        const id = button.getAttribute('data-id');
        const name = button.getAttribute('data-name');

        // Popunjavanje forme u modalu
        const form = document.getElementById('editRoleForm');
        form.querySelector('#roleName').value = name;
    });
});
</script>
@endsection