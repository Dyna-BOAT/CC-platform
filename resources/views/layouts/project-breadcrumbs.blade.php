@php
    $routeName = (string) request()->route()?->getName();
    $currentLabel = match (true) {
        $routeName === 'projects.overview' => __('menu.breadcrumb.project_overview'),
        str_starts_with($routeName, 'plan.podugovaranja.index') => __('menu.breadcrumb.contracting_update'),
        str_starts_with($routeName, 'plan.podugovaranja.plan') => __('menu.breadcrumb.contracting_phases'),
        str_starts_with($routeName, 'plan.odobrena-ponuda.') => __('menu.breadcrumb.approved_offer_schedule'),
        $routeName === 'plan-ugovaranja-projekta',
        str_starts_with($routeName, 'plan-ugovaranja.') => __('nav.contracting_plan'),
        str_starts_with($routeName, 'dinamika.') => __('nav.execution_schedule'),
        str_starts_with($routeName, 'plan-nabavka.') => __('dashboard.procurement'),
        str_starts_with($routeName, 'projects.communication-') => __('nav.communication_matrix'),
        $routeName === 'projects.show',
        str_starts_with($routeName, 'projects.folder') => __('ui.documents'),
        str_starts_with($routeName, 'finances.') => __('nav.finances'),
        str_starts_with($routeName, 'model.ifc-models.') => __('menu.breadcrumb.model_3d'),
        str_starts_with($routeName, 'lista-upita-ponuda'),
        str_starts_with($routeName, 'projects.sendUpitPonuda') => __('dashboard.send_rfq'),
        default => null,
    };
@endphp

<nav class="project-breadcrumb-wrap" aria-label="{{ __('menu.breadcrumb.navigation') }}">
    <ol class="breadcrumb mb-0">
        <li class="breadcrumb-item">
            <a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i><span class="d-none d-sm-inline ms-1">{{ __('ui.dashboard') }}</span></a>
        </li>
        <li class="breadcrumb-item">
            <a href="{{ route('projects.index') }}">{{ __('ui.projects') }}</a>
        </li>
        <li class="breadcrumb-item {{ $currentLabel === null ? 'active' : '' }}" @if($currentLabel === null) aria-current="page" @endif>
            @if($currentLabel !== null)
                <a href="{{ route('projects.overview', $uiMenuProject) }}">{{ $uiMenuProject->name }}</a>
            @else
                <span>{{ $uiMenuProject->name }}</span>
            @endif
        </li>
        @if($currentLabel !== null)
            <li class="breadcrumb-item active" aria-current="page">{{ $currentLabel }}</li>
        @endif
    </ol>
</nav>

<style>
    .project-breadcrumb-wrap{margin:1rem 1.5rem 0;padding:.65rem .9rem;background:#fff;border:1px solid #dbe4ec;border-radius:9px;box-shadow:0 2px 9px #18354f0d}
    .project-breadcrumb-wrap .breadcrumb{flex-wrap:nowrap;overflow:hidden}
    .project-breadcrumb-wrap .breadcrumb-item{white-space:nowrap}
    .project-breadcrumb-wrap .breadcrumb-item.active{overflow:hidden;text-overflow:ellipsis;color:#526a7e}
    .project-breadcrumb-wrap a{color:#365d7a;text-decoration:none}
    .project-breadcrumb-wrap a:hover{text-decoration:underline}
    @media(max-width:575.98px){
        .project-breadcrumb-wrap{margin:.75rem .65rem 0;padding:.55rem .7rem;font-size:.82rem}
        .project-breadcrumb-wrap .breadcrumb-item:nth-child(2){display:none}
        .project-breadcrumb-wrap .breadcrumb-item:nth-child(3)::before{display:none}
    }
</style>
