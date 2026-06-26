@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="mb-0">Nabavke</h1>
    </div>
    
    <div class="d-flex gap-2 flex-wrap align-items-center">
        <a href="{{ route('nabavke.nalog.form') }}" class="btn btn-warning btn-outline-dark">Nov nalog</a>
        <a href="{{ route('nabavke.nalozi') }}" class="btn btn-outline-dark">Lista naloga</a>
        <a href="{{ route('nabavke.placeni-materijali') }}" class="btn btn-outline-primary">
            <i class="bi bi-table"></i> Lista plaćenih materijala
        </a>
        @include('nabavke.partials.placeni-materijali-import-form', [
            'buttonLabel' => 'Uvezi u bazu materijala',
            'inputWidth' => 'width: 220px;',
        ])
        @if(\App\Support\UpitPonudaAccess::canSendGlobal(auth()->user()))
            <a href="{{ route('upit-ponuda.global') }}" class="btn btn-outline-primary">
                <i class="bi bi-envelope-plus"></i> Slanje upita za ponudu
            </a>
        @endif
    </div>
</div>
@endsection