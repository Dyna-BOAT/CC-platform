@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-4" style="max-width:1000px;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h3 class="mb-0">{{ __('menu.templates') }}</h3>
        <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary">{{ __('ui.back') }}</a>
    </div>
    <div class="alert alert-info">{{ __('menu.admin_help') }}</div>

    <div class="row g-3">
        @foreach($templates as $template)
            @php
                $nameKey = 'menu.template.'.$template->code.'.name';
                $descriptionKey = 'menu.template.'.$template->code.'.description';
                $templateName = __($nameKey) === $nameKey ? $template->name : __($nameKey);
                $templateDescription = __($descriptionKey) === $descriptionKey ? $template->description : __($descriptionKey);
            @endphp
            <div class="col-md-6">
                <div class="card h-100 {{ $template->is_enabled ? 'border-success' : '' }}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h5 class="mb-0">{{ $templateName }}</h5>
                            <span class="badge {{ $template->is_enabled ? 'bg-success' : 'bg-secondary' }}">
                                {{ $template->is_enabled ? __('menu.enabled') : __('menu.disabled') }}
                            </span>
                        </div>
                        <p class="text-muted">{{ $templateDescription }}</p>
                        <form method="POST" action="{{ route('admin.menu-templates.update', $template) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="is_enabled" value="{{ $template->is_enabled ? 0 : 1 }}">
                            <button class="btn {{ $template->is_enabled ? 'btn-outline-danger' : 'btn-success' }}"
                                    @disabled($template->code === 'template_1' && $template->is_enabled)>
                                {{ $template->is_enabled ? __('menu.disable') : __('menu.enable') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
