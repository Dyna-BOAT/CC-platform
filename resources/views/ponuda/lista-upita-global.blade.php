@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1"><i class="bi bi-list-check me-2"></i>{{ __('dashboard.rfq_list') }}</h2>
            <div class="text-muted small">Pregled poslatih upita za ponudu po tenderima i projektima</div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="{{ route('uputstvo.pracenje-ponuda') }}" class="btn btn-sm btn-outline-info" target="_blank" rel="noopener">
                <i class="bi bi-question-circle me-1"></i> Uputstvo
            </a>
            @if(\App\Support\UpitPonudaAccess::canSendGlobal(auth()->user()))
                <a href="{{ route('upit-ponuda.global') }}" class="btn btn-sm btn-success">
                    <i class="bi bi-envelope-plus me-1"></i> {{ __('dashboard.send_rfq') }}
                </a>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    @include('ponuda.partials.global-pretraga-ponuda', [
        'idPrefix' => 'Lista',
        'formRouteName' => 'lista-upita-ponuda.global',
        'formClearParams' => [],
        'formShowAllParams' => ['pretraga' => 1],
        'ponudePretraga' => $ponudePretraga ?? null,
        'posiljaociPretraga' => $posiljaociPretraga ?? collect(),
        'tenders' => $tenders ?? collect(),
        'projects' => $projects ?? collect(),
    ])
</div>
@endsection
