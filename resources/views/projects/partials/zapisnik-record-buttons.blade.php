@php
    $btnClass = $btnClass ?? 'btn-sm';
    $fullWidth = $fullWidth ?? false;
@endphp
<div class="d-flex flex-wrap gap-1 {{ $fullWidth ? 'flex-column' : '' }}">
    <form method="POST" action="{{ route('meeting.zapisnik.create') }}" class="{{ $fullWidth ? 'w-100' : 'd-inline' }}">
        @csrf
        <input type="hidden" name="project_id" value="{{ $project->id }}">
        <input type="hidden" name="meeting_type" value="interni">
        <input type="hidden" name="record_mode" value="mic">
        <button type="submit" class="btn btn-danger {{ $btnClass }} {{ $fullWidth ? 'w-100' : '' }}" title="Mikrofon — sastanak uživo">
            <small>Snimi sastanak</small>
        </button>
    </form>
    <form method="POST" action="{{ route('meeting.zapisnik.create') }}" class="{{ $fullWidth ? 'w-100' : 'd-inline' }}">
        @csrf
        <input type="hidden" name="project_id" value="{{ $project->id }}">
        <input type="hidden" name="meeting_type" value="interni">
        <input type="hidden" name="record_mode" value="tab">
        <button type="submit" class="btn btn-primary {{ $btnClass }} {{ $fullWidth ? 'w-100' : '' }}" title="Mikrofon + zvuk taba (Teams / Meet / Zoom)">
            <small>Snimi online sastanak</small>
        </button>
    </form>
</div>
