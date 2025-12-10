@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container">
    <h1>Import Konta</h1>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <form method="POST" action="{{ route('kontos.import') }}" enctype="multipart/form-data">
        @csrf
        <input type="file" name="file" required>
        <button type="submit" class="btn btn-primary">Importuj</button>
    </form>
</div>
@endsection
