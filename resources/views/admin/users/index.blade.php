@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container">
    <h1>Korisnici i role</h1>
@if(auth()->user()->hasRole('superadmin'))
    @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <table class="table">
        <thead>
            <tr>
                <th>Ime</th>
                <th>Email</th>
                <th>Role</th>
                <th>Akcija</th>
            </tr>
        </thead>
        <tbody>
            @foreach($users as $user)
            <tr>
                <form method="POST" action="{{ route('admin.users.updateRoles', $user) }}">
                    @csrf
                    <td>{{ $user->name }}</td>
                    <td>{{ $user->email }}</td>
                    <td>
                        <select name="roles[]" multiple class="form-control">
                            @foreach($roles as $role)
                            <option value="{{ $role->name }}" @if($user->hasRole($role->name)) selected @endif>
                                {{ $role->name }}
                            </option>
                            @endforeach
                        </select>
                    </td>
                    <td>
                        <button type="submit" class="btn btn-primary btn-sm">Sačuvaj</button>
                    </td>
                </form>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
@else
<p>Nemate pristup ovoj stranici.</p>
@endif
@endsection