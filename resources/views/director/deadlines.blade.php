@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $tone = $tone ?? '';
    $scopedProject = $scopedProject ?? null;
    $selectedProjectId = $selectedProjectId ?? null;
    $selectedTenderId = $selectedTenderId ?? null;
    $isProjectScope = $scopedProject !== null;

    $baseRoute = $isProjectScope ? 'projects.deadlines' : 'director.deadlines';
    $baseParams = $isProjectScope
        ? ['project' => $scopedProject]
        : array_filter([
            'projekat' => $selectedProjectId ?: null,
            'tender' => $selectedTenderId ?: null,
        ]);

    $link = function (array $extra = []) use ($baseRoute, $baseParams, $source, $tone, $month, $showAll) {
        return route($baseRoute, array_filter(array_merge($baseParams, [
            'izvor' => $source ?: null,
            'ton' => $tone ?: null,
            'mesec' => $month->format('Y-m'),
            'sve' => $showAll ? 1 : null,
        ], $extra), fn ($v) => $v !== null && $v !== ''));
    };

    $toneLink = function (string $key) use ($link, $tone) {
        return $link(['ton' => $tone === $key ? null : $key]);
    };

    $sources = $isProjectScope
        ? [
            '' => 'Sve',
            'nabavka' => 'Plan nabavke',
            'ugovaranje' => 'Plan ugovaranja',
        ]
        : [
            '' => 'Sve',
            'nabavka' => 'Plan nabavke',
            'ugovaranje' => 'Plan ugovaranja',
            'tender' => 'Rok tendera',
        ];
    $toneIcon = [
        'kasni' => 'bi-exclamation-lg',
        'istice' => 'bi-clock',
        'planiran' => 'bi-flag',
    ];
@endphp
<div class="container-fluid py-4" style="max-width: 1180px;">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h4 mb-1">
                @if($isProjectScope)
                    Kalendar rokova — {{ $scopedProject->name }}
                @else
                    Rokovi projekata
                @endif
            </h1>
            <p class="text-muted small mb-0">
                @if($isProjectScope)
                    Plan nabavke i plan ugovaranja za ovaj projekat.
                @else
                    Kompletan pregled rokova — filtriraj po projektu, tenderu ili tipu plana.
                @endif
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @foreach($sources as $key => $label)
                <a href="{{ $link(['izvor' => $key !== '' ? $key : null, 'ton' => $tone ?: null]) }}"
                   class="btn btn-sm {{ $source === $key ? 'btn-dark' : 'btn-outline-dark' }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>

    @unless($isProjectScope)
        <form method="GET" action="{{ route('director.deadlines') }}" class="row g-2 align-items-end mb-3">
            <input type="hidden" name="mesec" value="{{ $month->format('Y-m') }}">
            @if($source !== '')
                <input type="hidden" name="izvor" value="{{ $source }}">
            @endif
            @if($tone !== '')
                <input type="hidden" name="ton" value="{{ $tone }}">
            @endif
            @if($showAll)
                <input type="hidden" name="sve" value="1">
            @endif
            <div class="col-12 col-md-4">
                <label class="form-label small mb-1" for="filter-projekat">Projekat</label>
                <select class="form-select form-select-sm" id="filter-projekat" name="projekat" onchange="this.form.submit()">
                    <option value="">Svi projekti</option>
                    @foreach(($filterProjects ?? collect()) as $p)
                        <option value="{{ $p->id }}" @selected((int) $selectedProjectId === (int) $p->id)>{{ $p->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small mb-1" for="filter-tender">Tender</label>
                <select class="form-select form-select-sm" id="filter-tender" name="tender" onchange="this.form.submit()" @disabled($selectedProjectId)>
                    <option value="">Svi tenderi</option>
                    @foreach(($filterTenders ?? collect()) as $t)
                        <option value="{{ $t->id }}" @selected((int) $selectedTenderId === (int) $t->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
                @if($selectedProjectId)
                    <div class="small text-muted mt-1">Filter tendera je isključen dok je izabran projekat.</div>
                @endif
            </div>
            <div class="col-12 col-md-4">
                <a href="{{ route('director.deadlines', array_filter(['mesec' => $month->format('Y-m'), 'izvor' => $source ?: null, 'ton' => $tone ?: null, 'sve' => $showAll ? 1 : null])) }}"
                   class="btn btn-outline-secondary btn-sm">Poništi filter projekta/tendera</a>
            </div>
        </form>
    @endunless

    <div class="d-flex flex-wrap gap-2 small mb-3">
        @foreach([
            'planiran' => ['Planiran', '#1f6b4a', $counts['planiran'] ?? 0],
            'istice' => ['Ističe', '#e7b089', $counts['istice'] ?? 0],
            'kasni' => ['Kasni', '#c45c26', $counts['kasni'] ?? 0],
        ] as $key => [$label, $color, $count])
            <a href="{{ $toneLink($key) }}"
               class="text-decoration-none text-dark border rounded-pill px-2 py-1 {{ $tone === $key ? 'border-dark fw-semibold' : 'border-light' }}">
                <span class="d-inline-block rounded-circle me-1" style="width:.7rem;height:.7rem;background:{{ $color }};"></span>{{ $label }} {{ $count }}
            </a>
        @endforeach
        <span class="text-muted align-self-center">u {{ $month->translatedFormat('F') }}</span>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <a class="btn btn-sm btn-outline-secondary" href="{{ $link(['mesec' => $prevMonth]) }}">←</a>
                        <strong>{{ $month->translatedFormat('F Y') }}</strong>
                        <a class="btn btn-sm btn-outline-secondary" href="{{ $link(['mesec' => $nextMonth]) }}">→</a>
                    </div>
                    <div class="row g-0 text-center small text-muted mb-1">
                        @foreach(['PON','UTO','SRI','ČET','PET','SUB','NED'] as $name)
                            <div class="col">{{ $name }}</div>
                        @endforeach
                    </div>
                    @foreach($weeks as $week)
                        <div class="row g-0 text-center">
                            @foreach($week as $cell)
                                <div class="col py-2">
                                    <div class="mx-auto d-flex align-items-center justify-content-center rounded-circle {{ $cell['today'] ? 'border border-dark' : '' }}"
                                         style="width:2.1rem;height:2.1rem;{{ $cell['tone'] === 'planiran' ? 'background:#1f6b4a;color:#fff;' : ($cell['tone'] === 'istice' ? 'background:#f3d2b6;color:#6b3d1e;' : ($cell['tone'] === 'kasni' ? 'background:#c45c26;color:#fff;' : '')) }}{{ $cell['in_month'] ? '' : 'opacity:.35;' }}">
                                        {{ $cell['day'] }}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                    <div class="d-flex justify-content-between align-items-center border rounded p-3 mt-3">
                        <div class="d-flex gap-2 align-items-center">
                            <i class="bi bi-calendar3 text-success"></i>
                            <div>
                                <div class="fw-semibold small">Prikaz rokova</div>
                                <div class="text-muted" style="font-size:.8rem;">Pregled rokova po danima, za izabrani mesec i naredni period.</div>
                            </div>
                        </div>
                        @if(! $showAll && $total > count($list))
                            <a href="{{ $link(['sve' => 1]) }}" class="btn btn-sm btn-outline-secondary">Pogledaj sve rokove</a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100">
                <div class="list-group list-group-flush">
                    @forelse($list as $item)
                        <a href="{{ $item['url'] }}" class="list-group-item list-group-item-action py-3">
                            <div class="d-flex gap-3">
                                <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0"
                                     style="width:2.4rem;height:2.4rem;{{ $item['tone'] === 'kasni' ? 'background:#f8e6dc;color:#c45c26;' : ($item['tone'] === 'istice' ? 'background:#f8efe6;color:#a15a32;' : 'background:#e7f2ec;color:#1f6b4a;') }}">
                                    <i class="bi {{ $item['milestone'] ? 'bi-flag' : ($toneIcon[$item['tone']] ?? 'bi-calendar') }}"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <div class="d-flex justify-content-between gap-2">
                                        <strong>{{ $item['title'] }}</strong>
                                        <i class="bi bi-chevron-right text-muted"></i>
                                    </div>
                                    <div class="small text-muted">{{ $item['source_label'] }} · {{ $item['project'] }}</div>
                                    <div class="small">{{ $item['kind'] }}: {{ $item['who'] }}</div>
                                    <div class="small text-muted">{{ $item['what'] }}</div>
                                    <div class="small text-muted mt-1"><i class="bi bi-calendar3"></i> {{ $item['date_label'] }}</div>
                                </div>
                            </div>
                        </a>
                    @empty
                        <div class="list-group-item text-muted">{{ $tone !== '' ? 'Nema rokova sa ovim statusom u izabranom mesecu.' : 'Nema rokova u ovom periodu.' }}</div>
                    @endforelse
                </div>
                @if(! $showAll && $total > count($list))
                    <div class="card-footer bg-white text-center">
                        <a href="{{ $link(['sve' => 1]) }}" class="small text-decoration-none">Pogledaj sve rokove ({{ $total }})</a>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
