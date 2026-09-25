<section>
    <header class="mb-3">
        <h2 class="h5">{{ __('menu.choose_template') }}</h2>
        <p class="text-muted small mb-0">{{ __('menu.choose_help') }}</p>
    </header>

    <div class="row g-3">
        @forelse($menuTemplates as $template)
            @php
                $selected = app(\App\Services\UiMenuTemplateService::class)->resolveCode($user) === $template->code;
                $nameKey = 'menu.template.'.$template->code.'.name';
                $descriptionKey = 'menu.template.'.$template->code.'.description';
                $templateName = __($nameKey) === $nameKey ? $template->name : __($nameKey);
                $templateDescription = __($descriptionKey) === $descriptionKey ? $template->description : __($descriptionKey);
            @endphp
            <div class="col-md-6">
                <div class="card h-100 {{ $selected ? 'border-primary' : '' }}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-center">
                            <strong>{{ $templateName }}</strong>
                            @if($selected)<span class="badge bg-primary">{{ __('menu.current') }}</span>@endif
                        </div>
                        <p class="small text-muted mt-2">{{ $templateDescription }}</p>
                        @unless($selected)
                            <form method="POST" action="{{ route('profile.menu-template') }}">
                                @csrf
                                <input type="hidden" name="menu_template_code" value="{{ $template->code }}">
                                <button class="btn btn-sm btn-outline-primary">{{ __('menu.use_template') }}</button>
                            </form>
                        @endunless
                    </div>
                </div>
            </div>
        @empty
            <div class="text-muted">{{ __('menu.no_templates') }}</div>
        @endforelse
    </div>
</section>
