@php
    $videoPath = 'uputstvo/zapisnik-sastanka/' . $filename;
    $videoExists = file_exists(public_path($videoPath));
@endphp

<div class="mb-4" id="video-{{ $anchor ?? \Illuminate\Support\Str::slug($title) }}">
    <h5 class="h6 text-secondary fw-semibold mb-2">
        <i class="bi bi-play-circle text-primary"></i> {{ $title }}
    </h5>
    @if ($videoExists)
        <div class="text-center">
            <video
                controls
                preload="metadata"
                playsinline
                class="rounded border shadow-sm bg-dark"
                style="max-width: 100%; max-height: min(70vh, 640px); width: auto;"
            >
                <source src="{{ asset($videoPath) }}" type="video/mp4">
                Vaš pregledač ne podržava reprodukciju videa.
            </video>
        </div>
        @isset($caption)
            <p class="text-muted small mt-2 mb-0">{{ $caption }}</p>
        @endisset
    @else
        <div class="alert alert-secondary border small mb-0">
            <i class="bi bi-film"></i>
            Video „{{ $title }}” još nije postavljen.
            Dodajte fajl <code>public/{{ $videoPath }}</code>.
        </div>
    @endif
</div>
