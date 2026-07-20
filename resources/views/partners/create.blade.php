@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h6>Dodaj novog poslovnog partnera</h6>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('partners.store') }}">
        @csrf

        @include('partners.partials._form_fields')

        @include('partners.partials._kontakti_inline')

        @include('partners.partials._kategorije_radova', ['partner' => null])

        <button type="submit" class="btn btn-warning mt-3 w-100"><small>Sačuvaj</small></button>
    </form>
</div>
@endsection
