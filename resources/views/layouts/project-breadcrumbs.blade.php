@php
    $routeName = (string) request()->route()?->getName();
    $project = $uiMenuProject;

    $current = match (true) {
        $routeName === 'projects.overview' => [
            'label' => __('menu.breadcrumb.project_overview'),
            'url' => route('projects.overview', $project),
        ],
        $routeName === 'plan.podugovaranja.index',
        str_starts_with($routeName, 'plan.podugovaranja.azuriranje') => [
            'label' => __('menu.breadcrumb.contracting_update'),
            'url' => route('plan.podugovaranja.index', $project),
        ],
        $routeName === 'plan.podugovaranja.plan',
        str_starts_with($routeName, 'plan.podugovaranja.export'),
        str_starts_with($routeName, 'plan.podugovaranja.assign') => [
            'label' => __('menu.breadcrumb.contracting_phases'),
            'url' => route('plan.podugovaranja.plan', $project),
        ],
        str_starts_with($routeName, 'plan.odobrena-ponuda.') => [
            'label' => __('menu.breadcrumb.approved_offer_schedule'),
            'url' => route('plan.odobrena-ponuda.index', $project),
        ],
        $routeName === 'plan-ugovaranja-projekta',
        str_starts_with($routeName, 'plan-ugovaranja.') => [
            'label' => __('nav.contracting_plan'),
            'url' => route('plan-ugovaranja-projekta', $project),
        ],
        str_starts_with($routeName, 'dinamika.') => [
            'label' => __('nav.execution_schedule'),
            'url' => route('dinamika.manage', $project),
        ],
        str_starts_with($routeName, 'plan-nabavka.') => [
            'label' => __('dashboard.procurement'),
            'url' => route('plan-nabavka.project.show', $project),
        ],
        str_starts_with($routeName, 'projects.communication-') => [
            'label' => __('nav.communication_matrix'),
            'url' => route('projects.communication-plan', $project),
        ],
        $routeName === 'projects.show',
        str_starts_with($routeName, 'projects.folder') => [
            'label' => __('ui.documents'),
            'url' => route('projects.folder', ['project' => $project, 'path' => '']),
        ],
        str_starts_with($routeName, 'finances.finansijskiPresek'),
        $routeName === 'finances.finansijskiPresek' => [
            'label' => __('nav.finances'),
            'url' => route('finances.finansijskiPresek', $project),
        ],
        str_starts_with($routeName, 'model.ifc-models.') => [
            'label' => __('menu.breadcrumb.model_3d'),
            'url' => route('model.ifc-models.index', $project),
        ],
        $routeName === 'projects.sendUpitPonuda' => [
            'label' => __('dashboard.send_rfq'),
            'url' => route('projects.sendUpitPonuda', $project),
        ],
        $routeName === 'lista-upita-ponuda' && $project->tender_id => [
            'label' => __('dashboard.send_rfq'),
            'url' => route('lista-upita-ponuda', $project->tender_id),
        ],
        str_starts_with($routeName, 'ugovor-investitor.') => [
            'label' => __('menu.breadcrumb.investor_contract'),
            'url' => route('ugovor-investitor.lista', $project),
        ],
        str_starts_with($routeName, 'lista-faktura-ulazna'),
        str_starts_with($routeName, 'lista-situacija-izlazna') => [
            'label' => __('menu.breadcrumb.invoices'),
            'url' => url()->current(),
        ],
        default => null,
    };

    $crumbs = [
        [
            'label' => __('ui.dashboard'),
            'url' => route('dashboard'),
            'icon' => 'bi-house-door-fill',
            'current' => false,
        ],
        [
            'label' => __('ui.projects'),
            'url' => route('projects.index'),
            'icon' => 'bi-buildings',
            'current' => false,
        ],
        [
            'label' => $project->name,
            'url' => route('projects.overview', $project),
            'icon' => 'bi-briefcase-fill',
            'current' => $current === null || $routeName === 'projects.overview',
        ],
    ];

    if ($current !== null && $routeName !== 'projects.overview') {
        $crumbs[] = [
            'label' => $current['label'],
            'url' => $current['url'],
            'icon' => 'bi-chevron-right',
            'current' => true,
        ];
    }
@endphp

<nav class="project-breadcrumb-wrap" aria-label="{{ __('menu.breadcrumb.navigation') }}">
    <ol class="project-breadcrumb mb-0">
        @foreach($crumbs as $index => $crumb)
            <li class="project-breadcrumb-item {{ $crumb['current'] ? 'is-current' : '' }}">
                @if(! $crumb['current'])
                    <a href="{{ $crumb['url'] }}" class="project-breadcrumb-link">
                        @if(! empty($crumb['icon']) && $index < 3)
                            <i class="bi {{ $crumb['icon'] }}"></i>
                        @endif
                        <span>{{ $crumb['label'] }}</span>
                    </a>
                @else
                    <span class="project-breadcrumb-current" aria-current="page">
                        @if($index < 3)
                            <i class="bi {{ $crumb['icon'] }}"></i>
                        @endif
                        <span>{{ $crumb['label'] }}</span>
                    </span>
                @endif
            </li>
            @if(! $loop->last)
                <li class="project-breadcrumb-sep" aria-hidden="true">
                    <i class="bi bi-chevron-right"></i>
                </li>
            @endif
        @endforeach
    </ol>
</nav>

<style>
    .project-breadcrumb-wrap{
        margin:1rem 1.5rem .25rem;
        padding:.7rem .85rem;
        background:linear-gradient(135deg,#1f364d,#2c4a66);
        border:1px solid #163049;
        border-radius:12px;
        box-shadow:0 4px 14px #0f243840;
    }
    .project-breadcrumb{
        display:flex;
        align-items:center;
        flex-wrap:wrap;
        gap:.35rem;
        list-style:none;
        padding:0;
        margin:0;
    }
    .project-breadcrumb-item{max-width:100%}
    .project-breadcrumb-sep{
        color:#9eb4c8;
        font-size:.75rem;
        line-height:1;
        padding:0 .1rem;
    }
    .project-breadcrumb-link,
    .project-breadcrumb-current{
        display:inline-flex;
        align-items:center;
        gap:.4rem;
        max-width:100%;
        padding:.4rem .75rem;
        border-radius:999px;
        font-size:.88rem;
        font-weight:600;
        line-height:1.2;
        text-decoration:none;
        white-space:nowrap;
        overflow:hidden;
        text-overflow:ellipsis;
    }
    .project-breadcrumb-link{
        background:#ffd400;
        color:#1a2b3c;
        border:1px solid #e6c000;
        box-shadow:0 1px 0 #ffffff55 inset;
        transition:background .15s ease, transform .15s ease, box-shadow .15s ease;
    }
    .project-breadcrumb-link:hover,
    .project-breadcrumb-link:focus{
        background:#ffe566;
        color:#102030;
        text-decoration:none;
        transform:translateY(-1px);
        box-shadow:0 3px 8px #00000033;
    }
    .project-breadcrumb-current{
        background:#ffffff;
        color:#1f364d;
        border:1px solid #d7e2ec;
    }
    .project-breadcrumb-link .bi,
    .project-breadcrumb-current .bi{font-size:.95rem}
    @media(max-width:767.98px){
        .project-breadcrumb-wrap{margin:.75rem .75rem .15rem;padding:.55rem .65rem}
        .project-breadcrumb-link,
        .project-breadcrumb-current{font-size:.8rem;padding:.35rem .6rem}
    }
</style>
