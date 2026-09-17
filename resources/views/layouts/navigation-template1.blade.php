@auth
<nav class="navbar navbar-expand-lg border-bottom bg-light px-3 py-2" aria-label="{{ __('menu.main_navigation') }}">
    <a class="navbar-brand d-flex align-items-center" href="{{ route('dashboard') }}">
        <img src="{{ asset('images/SC_logo_crna_slova.png') }}" alt="Structura Concept" style="height:54px;">
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#templateOneNavigation"
            aria-controls="templateOneNavigation" aria-expanded="false" aria-label="{{ __('menu.open_navigation') }}">
        <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="templateOneNavigation">
        <ul class="navbar-nav me-auto mb-2 mb-lg-0 ui-template1-navlinks">
            @foreach(($uiMenuSections ?? []) as $section)
                <li class="nav-item dropdown">
                    <button class="nav-link dropdown-toggle btn btn-link" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi {{ $section['icon'] }}"></i>
                        {{ __($section['label']) }}
                    </button>
                    <ul class="dropdown-menu">
                        @foreach($section['items'] as $item)
                            @continue(isset($item['modal']))
                            <li>
                                @if(($item['method'] ?? 'get') === 'post')
                                    <form method="POST" action="{{ $item['url'] }}">
                                        @csrf
                                        @foreach($item['fields'] as $name => $value)
                                            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                        @endforeach
                                        <button class="dropdown-item"><i class="bi {{ $item['icon'] }} me-2"></i>{{ ($item['literal'] ?? false) ? $item['label'] : __($item['label']) }}</button>
                                    </form>
                                @else
                                    <a class="dropdown-item {{ !empty($item['active']) && request()->routeIs($item['active']) ? 'active' : '' }}" href="{{ $item['url'] }}">
                                        <i class="bi {{ $item['icon'] }} me-2"></i>{{ ($item['literal'] ?? false) ? $item['label'] : __($item['label']) }}
                                    </a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </li>
            @endforeach
        </ul>
        <div class="d-flex align-items-center justify-content-lg-end flex-wrap gap-2 w-100 mt-2 pt-2 border-top ui-template1-account">
            <a href="{{ route('profile.edit') }}" class="btn btn-sm btn-outline-secondary text-wrap lh-sm ui-template1-user-name">
                {{ auth()->user()->name }}
            </a>
            <button id="themeToggle" onclick="toggleTheme()" class="btn btn-sm btn-outline-secondary" aria-label="{{ __('nav.toggle_dark_mode') }}">🌙</button>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="btn btn-sm btn-outline-dark">{{ __('ui.logout') }}</button>
            </form>
        </div>
    </div>
</nav>
<style>
    #templateOneNavigation{flex-wrap:wrap!important}
    .ui-template1-navlinks{flex:0 0 100%;width:100%}
    .ui-template1-account{flex:0 0 100%;width:100%;max-width:none}
    .ui-template1-user-name{max-width:230px;white-space:normal;overflow-wrap:anywhere}
    @media(max-width:991.98px){
        .ui-template1-account{max-width:none;justify-content:flex-start!important}
        .ui-template1-user-name{max-width:100%;text-align:left}
    }
</style>
@endauth
