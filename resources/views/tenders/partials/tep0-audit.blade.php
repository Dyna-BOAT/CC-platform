@if($tender->tep0_updated_at)
    <div class="text-muted small mt-2 mb-0 border-top pt-2">
        <i class="bi bi-person-check"></i>
        Poslednji unos:
        <strong>{{ $tender->tep0UpdatedBy?->name ?? 'Nepoznat korisnik' }}</strong>,
        {{ $tender->tep0_updated_at->timezone(config('app.timezone'))->format('d.m.Y H:i') }}
    </div>
@else
    <div class="text-muted small mt-2 mb-0 border-top pt-2">
        <i class="bi bi-info-circle"></i> TEP 0 još nije unet.
    </div>
@endif
