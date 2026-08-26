@php
    $folder = $folder ?? 'proces-ponuda';
    $imagePath = 'media/' . $folder . '/' . $filename;
    $imageExists = file_exists(public_path($imagePath));
@endphp

<figure class="mb-0 mt-3">
    @if ($imageExists)
        <img src="{{ asset($imagePath) }}"
             alt="{{ $alt ?? ($caption ?? '') }}"
             class="img-fluid rounded border shadow-sm"
             style="max-width: 100%;">
        @isset($caption)
            <figcaption class="text-muted small mt-2 mb-0">{{ $caption }}</figcaption>
        @endisset
        @isset($legend)
            <ol class="small mb-0 mt-2 ps-3">
                @foreach ($legend as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ol>
        @endisset
    @else
        <div class="alert alert-secondary border small mb-0">
            Snimak ekrana još nije u
            <code>public/{{ $imagePath }}</code>.
        </div>
    @endif
</figure>
