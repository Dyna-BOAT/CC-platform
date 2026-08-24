@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    @include('plan.ugovaranja.partials.predmer-kategorije-body', ['embed' => false])
</div>
@endsection
