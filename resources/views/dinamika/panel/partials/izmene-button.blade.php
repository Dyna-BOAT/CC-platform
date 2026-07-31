@php
    $kreirao = $stavka->user?->name;
    $izmenio = $stavka->updatedBy?->name;
    $potvrdio = $stavka->potvrdioUser?->name;
    $createdAtFmt = $stavka->created_at ? \Carbon\Carbon::parse($stavka->created_at)->format('d.m.Y H:i') : null;
    $updatedAtFmt = $stavka->updated_at ? \Carbon\Carbon::parse($stavka->updated_at)->format('d.m.Y H:i') : null;
    $potvrdjenoAtFmt = $stavka->potvrdjena_verzija_at ? \Carbon\Carbon::parse($stavka->potvrdjena_verzija_at)->format('d.m.Y H:i') : null;
@endphp
<button type="button"
    class="btn btn-sm btn-outline-secondary js-dinamika-izmene-popover"
    data-stavka-id="{{ $stavka->id }}"
    data-kreirao="{{ e($kreirao ?? '—') }}"
    data-kreirao-at="{{ e($createdAtFmt ?? '') }}"
    data-izmenio="{{ e($izmenio ?? '') }}"
    data-izmenio-at="{{ e($updatedAtFmt ?? '') }}"
    data-potvrdio="{{ e($potvrdio ?? '') }}"
    data-potvrdio-at="{{ e($potvrdjenoAtFmt ?? '') }}"
    title="Ko je kreirao / izmenio / potvrdio">
    <i class="bi bi-clock-history"></i> Izmene
</button>
