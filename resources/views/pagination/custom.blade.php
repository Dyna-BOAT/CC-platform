@if ($paginator->hasPages())
<nav>
    <ul class="pagination mt-4" style="gap: 6px; float:right;">
        {{-- Prethodna --}}
        @if ($paginator->onFirstPage())
            <li class="page-item disabled">
                <span class="page-link border-0 text-muted bg-light rounded-pill shadow-sm px-3 py-1 outline-dark">
                    Prethodna
                </span>
            </li>
        @else
            <li class="page-item">
                <a class="page-link border-0 bg-white text-orange rounded-pill shadow-sm px-3 py-1 hover-bg-orange"
                   href="{{ $paginator->previousPageUrl() }}">
                    Prethodna
                </a>
            </li>
        @endif

        {{-- Brojevi stranica --}}
        @foreach ($elements as $element)
            @if (is_string($element))
                <li class="page-item disabled">
                    <span class="page-link border-0 text-muted bg-light rounded-pill shadow-sm">{{ $element }}</span>
                </li>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    <li class="page-item {{ $page == $paginator->currentPage() ? 'active' : '' }}">
                        @if ($page == $paginator->currentPage())
                            <span class="page-link border-0 bg-orange text-white fw-bold rounded-pill shadow-sm px-3 py-1">
                                {{ $page }}
                            </span>
                        @else
                            <a class="page-link border-0 bg-white text-orange rounded-pill shadow-sm px-3 py-1 hover-bg-orange"
                               href="{{ $url }}">
                                {{ $page }}
                            </a>
                        @endif
                    </li>
                @endforeach
            @endif
        @endforeach

        {{-- Sledeća --}}
        @if ($paginator->hasMorePages())
            <li class="page-item">
                <a class="page-link border-0 bg-white text-orange fw-semibold rounded-pill shadow-sm px-3 py-1 hover-bg-orange"
                   href="{{ $paginator->nextPageUrl() }}">
                    Sledeća
                </a>
            </li>
        @else
            <li class="page-item disabled">
                <span class="page-link border-0 text-muted bg-light rounded-pill shadow-sm px-3 py-1">
                    Sledeća
                </span>
            </li>
        @endif
    </ul>
</nav>

<style>
.text-orange {
    color: black !important;
}
.bg-orange {
    background-color: #ffc107 !important;
}
.hover-bg-orange:hover {
    background-color: #ffc107 !important;
    color: black !important;
    transition: 0.3s;
}
</style>
@endif
