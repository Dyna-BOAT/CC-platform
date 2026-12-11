@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="lg-container">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <h5 class="mb-0">Poslovni Partneri</h5>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('partners.import.form') }}" class="btn btn-outline-dark btn-sm">Import (Excel)</a>
            <a href="{{ route('partners.export-template') }}" class="btn btn-outline-secondary btn-sm">Template</a>
            <a href="{{ route('partners.create') }}" class="btn btn-primary btn-sm">Dodaj Novog Partnera</a>
        </div>
    </div>

    <!-- Napredna pretraga -->
    <form method="GET" action="{{ route('partners.index') }}" class="card p-3 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="mb-0">Napredna pretraga</h6>
        </div>
        <div class="row g-3">
            <div class="col-md-6">
                <label for="search" class="form-label">Pretraga po nazivu, PIB-u ili OIB-u, mestu ili delatnosti</label>
                <input type="text"
                       name="search"
                       id="search"
                       class="form-control"
                       placeholder="npr. naziv, PIB, OIB, Beograd, Zagreb, armatura..."
                       value="{{ request('search') }}">
                <div class="form-text">Firme uloge „Ostalo“ nisu u listi; nađete ih samo pretragom po PIB-u ili OIB-u.</div>
            </div>
            {{-- Uloga partnera — filter sakriven; kolona `tip` ostaje u bazi.
            <div class="col-md-3">
                <label for="tip" class="form-label">Uloga partnera</label>
                <select name="tip" id="tip" class="form-select">
                    <option value="">Sve uloge</option>
                    @foreach(\App\Models\PoslovniPartner::tipOptions() as $value => $label)
                        @continue($value === \App\Models\PoslovniPartner::TIP_OSTALO)
                        <option value="{{ $value }}" {{ request('tip') == $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            --}}
            {{-- Status uklonjen iz napredne pretrage (ostaje na formi/kartici).
            <div class="col-md-3">
                <label for="partner_status" class="form-label">Status</label>
                <select name="partner_status" id="partner_status" class="form-select">
                    <option value="">Svi statusi</option>
                    <option value="proveriti_bilanse" @selected(request('partner_status') === 'proveriti_bilanse')>Proveriti bilanse</option>
                    <option value="aktivan" @selected(request('partner_status') === 'aktivan')>Aktivan</option>
                    <option value="potencijalni_partner" @selected(request('partner_status') === 'potencijalni_partner')>Potencijalni partner</option>
                    <option value="nije_za_saradnju" @selected(request('partner_status') === 'nije_za_saradnju')>Nije za saradnju</option>
                </select>
            </div>
            --}}
            <div class="col-md-4">
                <label for="tip_partnera" class="form-label">Tip partnera</label>
                @php
                    $selectedTipPartneraFilter = \App\Support\PoslovniPartnerTaxonomy::normalizeList(request('tip_partnera'));
                @endphp
                <select name="tip_partnera[]" id="tip_partnera" class="form-select js-filter-tip-partnera" multiple>
                    @foreach($tipPartneraOptions as $value => $label)
                        <option value="{{ $value }}" @selected(in_array($value, $selectedTipPartneraFilter, true))>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="delatnost" class="form-label">Delatnost</label>
                @php
                    $selectedDelatnostFilter = \App\Support\PoslovniPartnerTaxonomy::normalizeList(request('delatnost'));
                @endphp
                <select name="delatnost[]" id="delatnost" class="form-select js-filter-delatnost" multiple>
                    @foreach($delatnostOptions as $value => $label)
                        <option value="{{ $value }}"
                                @selected(in_array($value, $selectedDelatnostFilter, true))>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="mesto" class="form-label">Mesto</label>
                <input type="text" name="mesto" id="mesto" class="form-control" value="{{ request('mesto') }}" placeholder="npr. Beograd">
            </div>
            <div class="col-md-2">
                <label for="drzava" class="form-label">Država</label>
                <input type="text" name="drzava" id="drzava" class="form-control" value="{{ request('drzava') }}" placeholder="npr. Srbija">
            </div>
            <div class="col-md-12 d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-outline-dark btn-sm">Pretraži</button>
                @if(request()->hasAny(['search', 'tip', 'tip_partnera', 'delatnost', 'mesto', 'drzava', 'partner_status']))
                    <a href="{{ route('partners.index') }}" class="btn btn-secondary btn-sm">Očisti filtere</a>
                @endif
            </div>
        </div>
    </form>

    @if($partners->isEmpty())
    <div class="alert alert-info">Nema rezultata za zadatu pretragu.</div>
    @else
    @php
        // Pregled ocena: svi mogu videti (uvek).
        // Ocenjivanje: samo određene uloge.
        $canRate = auth()->check() && auth()->user()->hasAnyRole([
            'Rukovodilac službe nabavke',
            'Rukovodilac sluzbe nabavke',
            'Project Manager',
            'Rukovodilac gradilista',
            'Rukovodilac radova na gradilištu AG',
            'Rukovodilac radova na gradilistu AG',
            'Koordinator projekta',
            'Koordinator radova za HVAC',
            'Koordinator radova za ViK',
            'Koordinator radova na gradilištu opremanje',
            'Rukovodilac sektora opremanja',
            'Rukovodilac službe tehnicke pripreme',
            'Rukovodilac sluzbe tehnicke pripreme',
            'admin',
            'superadmin',
        ]);
        $uid = auth()->id();
    @endphp
    <div class="table-responsive">
    <table class="table table-striped mb-0">
        <thead>
            <tr>
                <th class="text-nowrap">Naziv</th>
                <th class="text-nowrap">Tip partnera</th>
                <th class="text-nowrap">Delatnost</th>
                <th class="text-nowrap">Primarna delatnost</th>
                <th class="text-nowrap">PIB / OIB</th>
                {{-- <th>Uloga</th> --}}
                <th class="text-nowrap">Status</th>
                <th class="text-nowrap">Ocena</th>
                <th class="text-nowrap">Poslednja promena</th>
                <th class="text-nowrap">Akcije</th>
            </tr>
        </thead>
        <tbody>
            @foreach($partners as $partner)
            <tr>
                <td>
                    <div class="fw-semibold">{{ $partner->naziv }}</div>
                    @if(!empty($partner->email))
                        <div class="small text-muted">{{ $partner->email }}</div>
                    @endif
                    @if(!empty($partner->website))
                        <div class="small">
                            <a href="{{ \Illuminate\Support\Str::startsWith($partner->website, ['http://','https://']) ? $partner->website : ('https://' . $partner->website) }}"
                               target="_blank" rel="noopener noreferrer">
                                {{ $partner->website }}
                            </a>
                        </div>
                    @endif
                </td>
                <td style="min-width:180px;">
                    <div class="small">{{ \App\Models\PoslovniPartner::tipPartneraLabels($partner->tip_partnera) }}</div>
                </td>
                <td style="min-width:220px;">
                    <div class="small">{{ \App\Models\PoslovniPartner::delatnostLabels($partner->delatnost) }}</div>
                </td>
                <td style="min-width:220px;">
                    <div class="small" style="white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit((string)($partner->primarna_delatnost ?? ''), 250) }}</div>
                </td>
                <td>{{ \App\Models\PoslovniPartner::poreznaOznaka($partner->drzava) }} {{ $partner->pib }}</td>
                {{-- <td>{{ \App\Models\PoslovniPartner::tipLabel($partner->tip) }}</td> --}}
                <td style="min-width:190px;">
                    @php
                        $st = (string)($partner->partner_status ?? '');
                        $badge = match ($st) {
                            'proveriti_bilanse' => ['label' => 'Proveriti bilanse', 'class' => 'text-bg-warning'],
                            'aktivan' => ['label' => 'Aktivan', 'class' => 'text-bg-success'],
                            'potencijalni_partner' => ['label' => 'Potencijalni partner', 'class' => 'text-bg-info'],
                            'nije_za_saradnju' => ['label' => 'Nije za saradnju', 'class' => 'text-bg-danger'],
                            default => ['label' => '—', 'class' => 'text-bg-secondary'],
                        };
                    @endphp
                    <span class="badge {{ $badge['class'] }}">{{ $badge['label'] }}</span>
                    @if(!empty($partner->partner_status_komentar))
                        <div class="small text-muted mt-1" style="white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit((string)$partner->partner_status_komentar, 200) }}</div>
                    @endif
                </td>
                <td style="min-width:220px;">
                    @php
                        $ratings = $partner->ratings ?? collect();
                        $avg = $ratings->count() ? round($ratings->avg('stars'), 1) : null;
                        $my = $uid ? $ratings->firstWhere('user_id', $uid) : null;
                        $raters = $ratings->pluck('user.name')->filter()->unique()->values();
                    @endphp
                    @if($avg !== null)
                        <div class="small">
                            <span class="fw-semibold">{{ $avg }}</span>/5
                            <span class="text-muted">({{ $ratings->count() }})</span>
                        </div>
                        @if($raters->count() > 0)
                            @php
                                $shown = $raters->take(3);
                                $more = $raters->count() - $shown->count();
                            @endphp
                            <div class="small text-muted" title="{{ $raters->join(', ') }}">
                                Ocenili: {{ $shown->join(', ') }}@if($more > 0) +{{ $more }}@endif
                            </div>
                        @endif
                    @else
                        <div class="small text-muted">—</div>
                    @endif

                    @if($canRate)
                        <button type="button"
                                class="btn btn-sm btn-outline-primary mt-1 js-open-rating"
                                data-bs-toggle="modal"
                                data-bs-target="#partnerRatingModal"
                                data-partner-id="{{ $partner->id }}"
                                data-partner-name="{{ $partner->naziv }}"
                                data-stars="{{ $my->stars ?? '' }}"
                                data-comment="{{ $my->comment ?? '' }}">
                            {{ $my ? 'Izmeni' : 'Oceni' }}
                        </button>
                    @endif
                </td>
                <td>{{ $partner->updatedBy ? $partner->updatedBy->name : 'N/A' }} ({{ $partner->updated_at ? $partner->updated_at->format('d.m.Y H:i') : 'N/A' }})</td>
                <td class="text-nowrap">
                    <a href="{{ route('poslovni-partner.panel', $partner) }}" class="btn btn-sm btn-info">Prikaži</a>
                    @if(!empty($canManagePartners) && $canManagePartners)
                        <a href="{{ route('partners.edit', $partner) }}" class="btn btn-sm btn-warning">Izmeni</a>
                        <form method="POST" action="{{ route('partners.destroy', $partner) }}" class="d-inline"
                              onsubmit="return confirm('Obrisati partnera „{{ $partner->naziv }}”? Kontakti i ocene idu sa njim. Ako je vezan za ugovore/planove, brisanje neće proći.');">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Obriši partnera">Obriši</button>
                        </form>
                    @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    </div>

    @if($canRate)
        <!-- Modal: Partner rating -->
        <div class="modal fade" id="partnerRatingModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="POST" id="partnerRatingForm" action="">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title" id="partnerRatingTitle">Ocena partnera</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-2">
                                <label class="form-label">Zvezdice</label>
                                <select class="form-select" name="stars" id="partnerRatingStars" required>
                                    <option value="">Izaberi...</option>
                                    @for($i=1;$i<=5;$i++)
                                        <option value="{{ $i }}">{{ $i }}</option>
                                    @endfor
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Komentar</label>
                                <textarea class="form-control" name="comment" id="partnerRatingComment" rows="3"></textarea>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Otkaži</button>
                            <button type="submit" class="btn btn-primary btn-sm">Sačuvaj</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @push('scripts')
        <script>
        document.addEventListener('DOMContentLoaded', function(){
            const modalEl = document.getElementById('partnerRatingModal');
            const form = document.getElementById('partnerRatingForm');
            const titleEl = document.getElementById('partnerRatingTitle');
            const starsEl = document.getElementById('partnerRatingStars');
            const commentEl = document.getElementById('partnerRatingComment');
            const urlTpl = @json(url('partner/__ID__/rating'));

            modalEl?.addEventListener('show.bs.modal', function (event) {
                const btn = event.relatedTarget;
                if (!btn) return;
                const pid = btn.getAttribute('data-partner-id');
                const name = btn.getAttribute('data-partner-name') || '';
                const stars = btn.getAttribute('data-stars') || '';
                const comment = btn.getAttribute('data-comment') || '';

                if (titleEl) titleEl.textContent = `Oceni: ${name}`;
                if (form) form.action = urlTpl.replace('__ID__', pid);
                if (starsEl) starsEl.value = stars;
                if (commentEl) commentEl.value = comment;
            });
        });
        </script>
        @endpush
    @endif
    @endif
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (!window.jQuery || !jQuery.fn.select2) {
        return;
    }
    const $ = jQuery;
    $('.js-filter-tip-partnera').select2({
        width: '100%',
        placeholder: 'Svi tipovi',
        allowClear: true,
        closeOnSelect: false
    });
    $('.js-filter-delatnost').select2({
        width: '100%',
        placeholder: 'Pretražite delatnost…',
        allowClear: true,
        closeOnSelect: false
    });
});
</script>
@endpush
@endsection