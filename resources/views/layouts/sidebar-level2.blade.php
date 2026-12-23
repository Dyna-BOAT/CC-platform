@auth
<button type="button" class="ui-sidebar-toggle btn btn-warning" id="uiSidebarToggle"
        aria-controls="uiSidebar" aria-expanded="false" aria-label="{{ __('menu.open_navigation') }}">
    <i class="bi bi-list"></i>
</button>
<div class="ui-sidebar-overlay" id="uiSidebarOverlay"></div>
@php
    $uiUnreadNotifications = (int) (auth()->user()?->unreadNotifications()->count() ?? 0);
@endphp
<aside class="ui-sidebar" id="uiSidebar" aria-label="{{ __('menu.main_navigation') }}">
    <a href="{{ route('dashboard') }}" class="ui-sidebar-logo">
        <x-company-logo />
    </a>
    <button type="button" class="ui-sidebar-collapse" id="uiSidebarCollapse"
            aria-label="{{ __('menu.collapse_sidebar') }}" aria-expanded="true">
        <i class="bi bi-chevron-left"></i>
    </button>
    @if($uiMenuProject)
        <div class="ui-project-context">
            <small>{{ __('menu.current_project') }}</small>
            <strong>{{ $uiMenuProject->name }}</strong>
        </div>
    @endif

    <nav class="ui-sidebar-nav">
        @foreach(($uiMenuSections ?? []) as $section)
            @php
                $sectionActive = collect($section['items'])
                    ->contains(fn ($item) => ! empty($item['active']) && request()->routeIs($item['active']));
                $flatItem = (! empty($section['flat']) && count($section['items']) === 1) ? $section['items'][0] : null;
                $sectionHasNotifications = collect($section['items'])->contains(fn ($item) => ($item['key'] ?? '') === 'notifications');
            @endphp
            @if($flatItem && ! isset($flatItem['modal']) && ($flatItem['method'] ?? 'get') !== 'post')
                <a href="{{ $flatItem['url'] }}"
                   class="ui-menu-top-link {{ $sectionActive ? 'active' : '' }}">
                    <span class="ui-menu-top-icon"><i class="bi {{ $section['icon'] }}"></i></span>
                    <span>{{ __($section['label']) }}</span>
                    @if(($flatItem['key'] ?? '') === 'notifications')
                        @include('layouts.partials.unread-notifications-badge')
                    @endif
                </a>
            @else
            <details class="ui-menu-section" @if($sectionActive || $loop->first || $section['key'] === 'project_context') open @endif>
                <summary @class(['is-active' => $sectionActive])>
                    <span class="ui-menu-top-icon"><i class="bi {{ $section['icon'] }}"></i></span>
                    <span>{{ __($section['label']) }}</span>
                    @if($sectionHasNotifications)
                        @include('layouts.partials.unread-notifications-badge')
                    @endif
                </summary>
                <div class="ui-menu-items">
                    @foreach($section['items'] as $item)
                        @if(isset($item['modal']))
                            @continue
                        @elseif(($item['method'] ?? 'get') === 'post')
                            <form method="POST" action="{{ $item['url'] }}">
                                @csrf
                                @foreach($item['fields'] as $name => $value)
                                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                                @endforeach
                                <button><i class="bi {{ $item['icon'] }}"></i><span>{{ ($item['literal'] ?? false) ? $item['label'] : __($item['label']) }}</span></button>
                            </form>
                        @else
                            <a href="{{ $item['url'] }}" class="{{ !empty($item['active']) && request()->routeIs($item['active']) ? 'active' : '' }}">
                                <i class="bi {{ $item['icon'] }}"></i><span>{{ ($item['literal'] ?? false) ? $item['label'] : __($item['label']) }}</span>
                                @if(($item['key'] ?? '') === 'notifications')
                                    @include('layouts.partials.unread-notifications-badge')
                                @endif
                            </a>
                        @endif
                    @endforeach
                </div>
            </details>
            @endif
        @endforeach
    </nav>
    <div class="ui-sidebar-account">
        <a href="{{ route('profile.edit') }}"><i class="bi bi-person-circle"></i><span>{{ auth()->user()->name }}</span></a>
        <button id="themeToggle" onclick="toggleTheme()" aria-label="{{ __('nav.toggle_dark_mode') }}"><i class="bi bi-moon-stars"></i><span>{{ __('nav.toggle_dark_mode') }}</span></button>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button><i class="bi bi-box-arrow-right"></i><span>{{ __('ui.logout') }}</span></button>
        </form>
    </div>
</aside>

<style>
    .ui-sidebar{position:fixed;inset:0 auto 0 0;width:280px;background:#13243a;color:#fff;z-index:1040;display:flex;flex-direction:column;box-shadow:2px 0 12px #0002;transition:width .2s ease,transform .2s ease}
    .ui-sidebar-logo{display:block;background:#13243a;padding:0;margin:0;line-height:0}
    .ui-sidebar-logo img{display:block;width:100%;height:auto;max-height:108px;object-fit:contain;object-position:center}
    .ui-sidebar-collapse{position:absolute;top:94px;right:-14px;width:28px;height:28px;border:1px solid #9eafbf;border-radius:50%;background:#fff;color:#263b4d;display:grid;place-items:center;box-shadow:0 2px 7px #0003;z-index:2}
    .ui-project-context{padding:12px 16px;background:#1d3552;border-bottom:1px solid #ffffff1f}
    .ui-project-context small,.ui-project-context strong{display:block}
    .ui-sidebar-nav{padding:10px;overflow-y:auto;flex:1}
    .ui-menu-section summary{display:flex;gap:10px;align-items:center;padding:10px;border-radius:6px;cursor:pointer;font-weight:600;list-style:none}
    .ui-menu-section summary::-webkit-details-marker{display:none}
    .ui-menu-section summary:hover{background:#ffffff12}
    .ui-menu-section summary.is-active{background:#ffffff12}
    .ui-menu-top-link{display:flex;gap:10px;align-items:center;padding:10px;border-radius:6px;color:#fff;text-decoration:none;font-weight:600}
    .ui-menu-top-link:hover,.ui-menu-top-link.active{background:#ffd400;color:#17202a}
    .ui-menu-top-icon{width:28px;height:28px;display:grid;place-items:center;flex-shrink:0;border-radius:6px;background:#ffd400;color:#13243a;font-size:1.05rem}
    .ui-menu-top-link:hover .ui-menu-top-icon,.ui-menu-top-link.active .ui-menu-top-icon,
    .ui-menu-section summary:hover .ui-menu-top-icon,.ui-menu-section summary.is-active .ui-menu-top-icon{background:#13243a;color:#ffd400}
    .ui-menu-items{padding:2px 0 8px 12px}
    .ui-menu-items a,.ui-menu-items button,.ui-sidebar-account a,.ui-sidebar-account button{width:100%;display:flex;gap:10px;align-items:center;padding:8px 10px;color:#dfe8f2;background:none;border:0;border-radius:6px;text-decoration:none;text-align:left;font-size:.9rem}
    .ui-menu-items a:hover,.ui-menu-items button:hover,.ui-menu-items a.active,.ui-sidebar-account a:hover,.ui-sidebar-account button:hover{background:#ffd400;color:#17202a}
    .ui-notif-badge{margin-left:auto;display:inline-flex;align-items:center;gap:4px;background:#6b1212;color:#fff;border-radius:999px;padding:1px 8px;font-size:.72rem;font-weight:700;line-height:1.35;white-space:nowrap;flex-shrink:0}
    .ui-menu-top-link .ui-notif-badge,.ui-menu-section summary .ui-notif-badge{margin-left:auto}
    .ui-menu-items a:hover .ui-notif-badge,.ui-menu-items a.active .ui-notif-badge,.ui-menu-top-link:hover .ui-notif-badge,.ui-menu-top-link.active .ui-notif-badge,.ui-menu-section summary:hover .ui-notif-badge{background:#4e0d0d;color:#fff}
    .ui-menu-section[open] > summary .ui-notif-badge{display:none}
    .ui-sidebar-account{border-top:1px solid #ffffff24;padding:10px}
    .ui-sidebar-account a span,.ui-sidebar-account button span{min-width:0;white-space:normal;overflow-wrap:anywhere}
    .ui-sidebar-account form{margin:0}
    .ui-sidebar-toggle{display:none;position:fixed;top:10px;left:10px;z-index:1060}
    .ui-sidebar-overlay{display:none;position:fixed;inset:0;background:#0008;z-index:1035}
    .ui-level2-shell .alert-warning{background:#dbe4ec;border-color:#9eafbf;color:#263b4d}
    .ui-level2-dashboard-card{overflow:hidden}
    .ui-level2-dashboard-card .card-header{background:#dbe4ec;color:#263b4d;font-weight:700;padding:14px 16px}
    .ui-level2-dashboard-card .list-group-item{padding:11px 16px;border-color:#e7edf2}
    .ui-level2-dashboard-card .list-group-item:hover{background:#edf2f6;color:#17324a}
    .ui-level2-list-page{max-width:none!important;padding-left:1.5rem!important;padding-right:1.5rem!important}
    .ui-level2-list-page>h4,.ui-level2-list-page .ui-page-title{color:#263b4d;font-weight:700}
    .ui-level2-list-page .table-responsive,.ui-level2-list-page .accordion{background:#fff;border-radius:10px;box-shadow:0 3px 14px #18354f12;overflow:hidden}
    .ui-level2-list-page .table-responsive:has(.project-action-bar){overflow:visible}
    .ui-level2-list-page .table{margin-bottom:0}
    .ui-level2-list-page .table thead th{background:#dbe4ec;color:#263b4d;border-color:#c4d0db;white-space:nowrap}
    .ui-level2-list-page .accordion-item{border-color:#d7e0e8}
    .ui-level2-list-page .accordion-button:not(.collapsed){background:#dbe4ec;color:#263b4d;box-shadow:none}
    .ui-level2-list-page .nav-tabs .nav-link.active{background:#263b4d;color:#fff;border-color:#263b4d}
    @media(min-width:992px){
        .ui-level2-shell{padding-left:280px;transition:padding-left .2s ease}
        .ui-level2-shell.is-sidebar-collapsed{padding-left:76px}
        .ui-sidebar.is-collapsed{width:76px}
        .ui-sidebar.is-collapsed .ui-sidebar-logo img{width:100%;height:auto;max-height:40px;object-fit:contain;object-position:center}
        .ui-sidebar.is-collapsed .ui-project-context,
        .ui-sidebar.is-collapsed summary > span:not(.ui-menu-top-icon):not(.ui-notif-badge),
        .ui-sidebar.is-collapsed .ui-menu-top-link > span:not(.ui-menu-top-icon):not(.ui-notif-badge),
        .ui-sidebar.is-collapsed .ui-menu-items span:not(.ui-notif-badge),
        .ui-sidebar.is-collapsed .ui-sidebar-account span{display:none}
        .ui-sidebar.is-collapsed .ui-sidebar-nav{padding:10px 8px}
        .ui-sidebar.is-collapsed .ui-menu-section summary,
        .ui-sidebar.is-collapsed .ui-menu-top-link{justify-content:center;padding:11px 5px}
        .ui-sidebar.is-collapsed .ui-menu-items{padding-left:0}
        .ui-sidebar.is-collapsed .ui-menu-items a,
        .ui-sidebar.is-collapsed .ui-menu-items button,
        .ui-sidebar.is-collapsed .ui-sidebar-account a,
        .ui-sidebar.is-collapsed .ui-sidebar-account button{justify-content:center;padding:10px 5px}
        .ui-sidebar.is-collapsed .ui-menu-section summary,
        .ui-sidebar.is-collapsed .ui-menu-top-link,
        .ui-sidebar.is-collapsed .ui-menu-items a{position:relative}
        .ui-sidebar.is-collapsed .ui-notif-badge{position:absolute;top:2px;right:2px;margin:0;padding:0 4px;min-width:16px;justify-content:center}
        .ui-sidebar.is-collapsed .ui-notif-word{display:none}
    }
    @media(max-width:991.98px){
        .ui-sidebar{transform:translateX(-102%);transition:transform .2s ease}
        .ui-sidebar-collapse{display:none}
        .ui-sidebar.is-open{transform:translateX(0)}
        .ui-sidebar-toggle{display:block}
        .ui-sidebar-overlay.is-open{display:block}
        .ui-level2-shell{padding-top:58px}
    }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const sidebar = document.getElementById('uiSidebar');
    const toggle = document.getElementById('uiSidebarToggle');
    const overlay = document.getElementById('uiSidebarOverlay');
    const collapse = document.getElementById('uiSidebarCollapse');
    const shell = document.querySelector('.ui-level2-shell');
    if (!sidebar || !toggle || !overlay) return;
    const setCollapsed = (collapsed) => {
        sidebar.classList.toggle('is-collapsed', collapsed);
        shell?.classList.toggle('is-sidebar-collapsed', collapsed);
        if (collapse) {
            collapse.innerHTML = collapsed ? '<i class="bi bi-chevron-right"></i>' : '<i class="bi bi-chevron-left"></i>';
            collapse.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            collapse.setAttribute('aria-label', collapsed ? @json(__('menu.expand_sidebar')) : @json(__('menu.collapse_sidebar')));
        }
    };
    setCollapsed(window.innerWidth >= 992 && localStorage.getItem('uiSidebarCollapsed') === '1');
    collapse?.addEventListener('click', () => {
        const collapsed = !sidebar.classList.contains('is-collapsed');
        setCollapsed(collapsed);
        localStorage.setItem('uiSidebarCollapsed', collapsed ? '1' : '0');
    });
    const close = () => {
        sidebar.classList.remove('is-open');
        overlay.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
    };
    toggle.addEventListener('click', () => {
        const open = !sidebar.classList.contains('is-open');
        sidebar.classList.toggle('is-open', open);
        overlay.classList.toggle('is-open', open);
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
    overlay.addEventListener('click', close);
    sidebar.querySelectorAll('a').forEach(link => link.addEventListener('click', close));
});
</script>
@endauth
