@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="mb-0">Nabavke</h1>
    </div>
    
    <div class="d-flex gap-2">
        <a href="{{ route('nabavke.nalog.form') }}" class="btn btn-warning btn-outline-dark">Nov nalog</a>
        <a href="{{ route('nabavke.nalozi') }}" class="btn btn-outline-dark">Lista naloga</a>
    </div>
</div>
@endsection