@props([
    'id',
    'name' => null,
])

@php
    $name = $name ?? $id;
@endphp

<div class="input-group password-toggle-group">
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="password"
        {{ $attributes->merge(['class' => 'form-control']) }}
    >
    <button
        type="button"
        class="btn btn-outline-secondary password-toggle-btn"
        tabindex="-1"
        aria-label="Prikaži lozinku"
        title="Prikaži lozinku"
    >
        <span class="password-toggle-show" aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8zM1.173 8a13.133 13.133 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5c2.12 0 3.879 1.168 5.168 2.457A13.133 13.133 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5c-2.12 0-3.879-1.168-5.168-2.457A13.134 13.134 0 0 1 1.172 8z"/>
                <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
            </svg>
        </span>
        <span class="password-toggle-hide d-none" aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M13.359 11.238 15 12.879l-1.06 1.06-1.62-1.621A12.025 12.025 0 0 1 8 13.5c-2.12 0-3.879-1.168-5.168-2.457A13.134 13.134 0 0 1 1.172 8l.195-.288C1.702 7.232 2.197 6.592 2.832 5.957 4.121 4.668 5.88 3.5 8 3.5c1.062 0 2.062.22 2.958.607l1.4-1.4 1.06 1.06-1.4 1.4A7.02 7.02 0 0 1 14.828 8 12.03 12.03 0 0 1 13.36 11.238z"/>
                <path d="M11.297 9.176a3.5 3.5 0 0 0-4.474-4.474l.823-.823a2.5 2.5 0 1 1 3.182 3.182z"/>
                <path d="m2.853 2.146 12 12-.708.708-12-12z"/>
            </svg>
        </span>
    </button>
</div>
