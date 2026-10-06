@php
    $photoWeek = $weekStart ?? request('week');
@endphp
@if(\Illuminate\Support\Facades\Schema::hasTable('report_photo_attachments'))
    @php
        $reportPhotos = \App\Models\ReportPhotoAttachment::query()
            ->where('project_id', $project->id)
            ->where('is_report_attachment', true)
            ->when($photoWeek, fn ($q) => $q->whereDate('week_start', $photoWeek))
            ->with('user:id,name')
            ->latest('picked_at')
            ->get();
    @endphp
    <div class="card mb-4">
        <div class="card-header fw-semibold d-flex justify-content-between align-items-center flex-wrap gap-2">
            <span>Prilozi iz Google Photos</span>
            @if(auth()->user()?->hasAnyRole(array_merge(['admin', 'superadmin'], \App\Support\PodizvodjacKontaktDirectoryAccess::AG_SITE_LEAD_ROLES)))
                <a href="{{ route('projects.foto-izvestaj', ['project' => $project, 'week' => $photoWeek]) }}" class="btn btn-sm btn-outline-dark">Foto za izveštaj</a>
            @endif
        </div>
        <div class="card-body">
            @if($reportPhotos->isEmpty())
                <p class="text-muted mb-0">Nema označenih slika za ovu nedelju.</p>
            @else
                <div class="d-flex flex-wrap gap-2">
                    @foreach($reportPhotos as $photo)
                        <a href="{{ route('projects.foto-izvestaj.image', [$project, $photo]) }}" target="_blank" rel="noopener" class="text-center text-decoration-none">
                            <img src="{{ route('projects.foto-izvestaj.image', [$project, $photo]) }}"
                                 alt="{{ $photo->filename }}"
                                 style="width: 120px; height: 90px; object-fit: cover;"
                                 class="rounded border d-block">
                            <span class="small text-muted d-block text-truncate" style="max-width: 120px;">{{ $photo->user?->name }}</span>
                            @if($photo->taken_at)
                                <span class="small text-muted d-block">{{ $photo->taken_at->format('d.m.Y') }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endif
