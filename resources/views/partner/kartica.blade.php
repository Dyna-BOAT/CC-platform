@extends('layouts.app')
@include('layouts.navigation')
@section('content')
@php
    $canSeeFinance = auth()->user()->canSeeFinanceSensitiveValues();
    $canManagePartners = $canManagePartners ?? false;
    $canRatePartners = $canRatePartners ?? false;
    $canSeePartnerResearchFields = $canSeePartnerResearchFields ?? false;
    $myPartnerRating = $canRatePartners
        ? ($partner->ratings ?? collect())->firstWhere('user_id', auth()->id())
        : null;
@endphp
<div class="container py-5">

    <h3>{{ $partner->naziv }}</h3>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('partners.index') }}" class="btn btn-sm btn-outline-secondary">← Lista partnera</a>
        @if($canManagePartners)
            <a href="{{ route('partners.edit', $partner) }}" class="btn btn-sm btn-warning">Izmeni partnera</a>
            <form method="POST" action="{{ route('partners.destroy', $partner) }}" class="d-inline"
                  onsubmit="return confirm('Obrisati partnera „{{ $partner->naziv }}”? Kontakti i ocene idu sa njim. Ako je vezan za ugovore/planove, brisanje neće proći.');">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-danger">Obriši partnera</button>
            </form>
        @endif
    </div>
    <p>
        Email: {{ $partner->email ?? '-' }} <br>
        {{ \App\Models\PoslovniPartner::poreznaOznaka($partner->drzava) }}: {{ $partner->pib ?? '-' }} <br>
        Mesto: {{ $partner->mesto ?? '-' }}, Država: {{ $partner->drzava ?? '-' }} <br>
        Uloga: {{ \App\Models\PoslovniPartner::tipLabel($partner->tip) }} <br>
        Tip partnera: {{ \App\Models\PoslovniPartner::tipPartneraLabels($partner->tip_partnera) }} <br>
        Delatnost: {{ \App\Models\PoslovniPartner::delatnostLabels($partner->delatnost) }} <br>
        @if(!empty($partner->primarna_delatnost))
            Primarna delatnost: {{ $partner->primarna_delatnost }} <br>
        @endif
        @if(!empty($partner->partner_status))
            @php
                $stLabel = match ((string) $partner->partner_status) {
                    'proveriti_bilanse' => 'Proveriti bilanse',
                    'aktivan' => 'Aktivan',
                    'potencijalni_partner' => 'Potencijalni partner',
                    'nije_za_saradnju' => 'Nije za saradnju',
                    default => (string) $partner->partner_status,
                };
            @endphp
            Status: {{ $stLabel }} <br>
            @if(!empty($partner->partner_status_komentar))
                Komentar (status): {{ $partner->partner_status_komentar }} <br>
            @endif
        @endif
        @if(!empty($canSeePartnerResearchFields) && $canSeePartnerResearchFields)
            Prihod (2025):
            {{ $partner->prihod_2025 !== null
                ? number_format((float) $partner->prihod_2025, 2, ',', '.')
                : '—' }} <br>
            Broj zaposlenih: {{ $partner->broj_zaposlenih !== null ? $partner->broj_zaposlenih : '—' }} <br>
        @endif
        Broj dana plaćanja: {{ $partner->broj_dana_placanja !== null ? $partner->broj_dana_placanja : '-' }} <br>
        Datum plaćanja: {{ $partner->datum_placanja ? \Carbon\Carbon::parse($partner->datum_placanja)->format('d.m.Y') : '-' }}
    </p>

    <hr>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">Istorija izmena</h5>
        <span class="small text-muted">ko je šta menjao / dodavao kontakte</span>
    </div>
    @php $partnerActivityEntries = $partnerActivityEntries ?? []; @endphp
    @if(count($partnerActivityEntries) > 0)
        <div class="table-responsive mb-4">
            <table class="table table-sm table-bordered align-middle bg-white">
                <thead class="table-light">
                    <tr>
                        <th style="width:140px;">Datum</th>
                        <th style="width:160px;">Korisnik</th>
                        <th style="width:160px;">Akcija</th>
                        <th>Detalji</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($partnerActivityEntries as $entry)
                        <tr>
                            <td class="small text-nowrap">{{ $entry['at'] ?? '—' }}</td>
                            <td class="small">{{ $entry['user'] ?? '—' }}</td>
                            <td>
                                <span class="badge {{ $entry['badge'] ?? 'bg-secondary' }}">
                                    {{ $entry['action_label'] ?? ($entry['action'] ?? '—') }}
                                </span>
                                @if(!empty($entry['legacy']))
                                    <span class="badge bg-light text-muted border">stari trag</span>
                                @endif
                            </td>
                            <td class="small">
                                @if(!empty($entry['comment']))
                                    <div class="mb-1">{{ $entry['comment'] }}</div>
                                @endif
                                @if(!empty($entry['details']))
                                    <ul class="mb-0 ps-3">
                                        @foreach($entry['details'] as $detail)
                                            <li>{{ $detail }}</li>
                                        @endforeach
                                    </ul>
                                @elseif(empty($entry['comment']))
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-muted mb-4">Još nema sačuvane istorije izmena za ovog partnera.</p>
    @endif

    <hr>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">Kategorije radova partnera</h5>
        <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#kategorijeModal">
            <i class="bi bi-plus-circle"></i> Dodaj kategoriju radova
        </button>
    </div>

    @if($partner->kategorijeRadova->count())
    <div class="alert alert-info">
        <small><strong>Ukupno kategorija:</strong> {{ $partner->kategorijeRadova->count() }}</small>
    </div>
    <table class="table table-sm table-bordered table-hover">
        <thead class="table-light">
            <tr>
                <th>Grupa radova</th>
                <th>Vrsta radova</th>
                <th>Pozicija radova</th>
                <th>Podpozicija radova</th>
                <th style="width: 80px;">Akcije</th>
            </tr>
        </thead>
        <tbody>
            @foreach($partner->kategorijeRadova as $kat)
            <tr>
                <td>
                    @if($kat->grupaRadova)
                        <strong>{{ $kat->grupaRadova->sifra }}</strong> - {{ $kat->grupaRadova->naziv }}
                    @else
                        <span class="text-muted">-</span>
                    @endif
                </td>
                <td>
                    @if($kat->vrstaRadova)
                        <strong>{{ $kat->vrstaRadova->sifra }}</strong> - {{ $kat->vrstaRadova->naziv }}
                    @else
                        <span class="text-muted">-</span>
                    @endif
                </td>
                <td>
                    @if($kat->pozicijaRadova)
                        <strong>{{ $kat->pozicijaRadova->sifra }}</strong> - {{ $kat->pozicijaRadova->naziv }}
                    @else
                        <span class="text-muted">-</span>
                    @endif
                </td>
                <td>
                    @if($kat->podpozicijaRadova)
                        {{ $kat->podpozicijaRadova->naziv }}
                    @else
                        <span class="text-muted">-</span>
                    @endif
                </td>
                <td>
                    <form method="POST" action="{{ route('partner.kategorije.destroy', [$partner->id, $kat->id]) }}" style="display:inline;" onsubmit="return confirm('Da li ste sigurni da želite da uklonite ovu kategoriju?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger" title="Ukloni kategoriju">
                            <i class="bi bi-trash"></i>
                        </button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @else
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle"></i> Nema dodeljenih kategorija radova. Kategorije se automatski dodaju kada pošaljete upit za ponudu.
    </div>
    @endif

    <!-- Modal za dodavanje kategorija radova -->
    <div class="modal fade" id="kategorijeModal" tabindex="-1" aria-labelledby="kategorijeModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('partner.kategorije.store', $partner->id) }}">
                @csrf
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="kategorijeModalLabel">Dodaj kategoriju radova</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-2">
                            <label>Grupa radova *</label>
                            <select name="grupa_radova_id" class="form-control" id="grupaSelect" required>
                                <option value="">Izaberi grupu</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label>Vrsta radova</label>
                            <select name="vrsta_radova_id" class="form-control" id="vrstaSelect">
                                <option value="">Izaberi vrstu</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label>Pozicija radova</label>
                            <select name="pozicija_radova_id" class="form-control" id="pozicijaSelect">
                                <option value="">Izaberi poziciju</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label>Podpozicija radova</label>
                            <select name="podpozicija_radova_id" class="form-control" id="podpozicijaSelect">
                                <option value="">Izaberi podpoziciju</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-success btn-sm">Sačuvaj</button>
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Load grupa radova on modal open
        $('#kategorijeModal').on('show.bs.modal', function() {
            $.get('/ajax/search-grupa', { q: '' }, function(data) {
                $('#grupaSelect').empty().append('<option value="">Izaberi grupu</option>');
                data.forEach(function(item) {
                    $('#grupaSelect').append('<option value="' + item.id + '">' + item.naziv + '</option>');
                });
            });
        });

        // Load vrste when grupa selected
        $('#grupaSelect').change(function() {
            const grupaId = $(this).val();
            $('#vrstaSelect, #pozicijaSelect, #podpozicijaSelect').empty().append('<option value="">Izaberi</option>');
            
            if (grupaId) {
                $.get('/ajax/vrste-radova/' + grupaId, { q: '' }, function(data) {
                    data.forEach(function(item) {
                        $('#vrstaSelect').append('<option value="' + item.id + '">' + item.naziv + '</option>');
                    });
                });
            }
        });

        // Load pozicije when vrsta selected
        $('#vrstaSelect').change(function() {
            const vrstaId = $(this).val();
            $('#pozicijaSelect, #podpozicijaSelect').empty().append('<option value="">Izaberi</option>');
            
            if (vrstaId) {
                $.get('/ajax/pozicije-radova', { q: '', vrste: vrstaId }, function(data) {
                    data.forEach(function(item) {
                        $('#pozicijaSelect').append('<option value="' + item.id + '">' + (item.naziv || item.opis || item.sifra) + '</option>');
                    });
                });
            }
        });

        // Load podpozicije when pozicija selected
        $('#pozicijaSelect').change(function() {
            const pozicijaId = $(this).val();
            $('#podpozicijaSelect').empty().append('<option value="">Izaberi</option>');
            
            if (pozicijaId) {
                $.get('/ajax/podpozicije-radova', { pozicija_id: pozicijaId }, function(data) {
                    data.forEach(function(item) {
                        $('#podpozicijaSelect').append('<option value="' + item.id + '">' + (item.naziv || item.opis) + '</option>');
                    });
                });
            }
        });
    </script>

    <hr>
    
    <h5>Ugovori kao Investitor</h5>
    @if($partner->ugovoriInvestitora->count())
    <table class="table table-sm table-bordered">
        <thead>
            <tr>
                <th>ID</th>
                <th>Projekt</th>
                <th>Početak radova</th>
                <th>Kraj radova</th>
                <th>Vrednost radova</th>
            </tr>
        </thead>
        <tbody>
            @foreach($partner->ugovoriInvestitora as $ugovor)
            <tr>
                <td>{{ $ugovor->id }}</td>
                <td>{{ $ugovor->project->name ?? '-' }}</td>
                <td>{{ $ugovor->pocetak_radova ?? '-' }}</td>
                <td>{{ $ugovor->kraj_radova ?? '-' }}</td>
                <td>@if($canSeeFinance){{ number_format($ugovor->vrednost_radova ?? 0, 2, ',', '.') }}@else<span class="text-muted">—</span>@endif</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @else
    <p>Nema ugovora kao investitor.</p>
    @endif

    <hr>

    <h5>Ugovori i aneksi kao Kooperant (podizvođač)</h5>
    @if(!$canSeeFinance)
        <p class="text-muted small mb-0">
            Pregled ugovora, vrednosti i dokumenata kooperanta je dostupan korisnicima sa ulogama:
            <strong>admin</strong>, <strong>Direktor</strong>, <strong>Izvršni direktor</strong>,
            <strong>Direktor razvoja</strong>, <strong>Istraživanje i razvoj</strong>
            (podešavanje u <code>config/finance_sensitive_roles.php</code>).
        </p>
    @elseif($ugovoriKooperanta->count())
    <p class="text-muted small">Svi ugovori i aneksi (AnexUgovorPodizvodjac) vezani za ovog poslovnog partnera.</p>
    <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle">
            <thead class="table-light">
                <tr>
                    <th>Ugovor / Plan</th>
                    <th>Projekat</th>
                    <th>Šifra / grupa</th>
                    <th>Period</th>
                    <th>Vrednost</th>
                    <th>Dokument</th>
                    <th>Aneksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach($ugovoriKooperanta as $ugovor)
                <tr>
                    <td>
                        <span class="fw-semibold">Ugovor #{{ $ugovor->id }}</span>
                        <br><small class="text-muted">{{ $ugovor->created_at->format('d.m.Y H:i') }}</small>
                    </td>
                    <td>
                        @if($ugovor->planUgovaranja && $ugovor->planUgovaranja->project)
                            <a href="{{ route('projects.show', $ugovor->planUgovaranja->project->id) }}" class="text-decoration-none">{{ $ugovor->planUgovaranja->project->name }}</a>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if($ugovor->planUgovaranja)
                            {{ $ugovor->planUgovaranja->sifra_ugovaranja ?? optional($ugovor->planUgovaranja->grupaRadova)->naziv ?? 'Plan #' . $ugovor->planUgovaranja->id }}
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if($ugovor->planUgovaranja)
                            {{ $ugovor->planUgovaranja->pocetak_ir ? \Carbon\Carbon::parse($ugovor->planUgovaranja->pocetak_ir)->format('d.m.Y') : '—' }}
                            /
                            {{ $ugovor->planUgovaranja->kraj_ir ? \Carbon\Carbon::parse($ugovor->planUgovaranja->kraj_ir)->format('d.m.Y') : '—' }}
                        @else
                            —
                        @endif
                    </td>
                    <td>{{ $ugovor->vrednost ? number_format($ugovor->vrednost, 2, ',', '.') : '—' }}</td>
                    <td>
                        @if($ugovor->google_file_id)
                            <a href="https://drive.google.com/file/d/{{ $ugovor->google_file_id }}/view" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary" title="Otvori ugovor na Drive">📄 Ugovor</a>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                    <td>
                        @if($ugovor->aneksi && $ugovor->aneksi->count())
                            <div class="d-flex flex-column gap-1">
                                @foreach($ugovor->aneksi as $anex)
                                <a href="{{ Storage::disk($anex->storage_disk)->url($anex->path) }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary text-start" title="{{ $anex->original_name ?? 'Aneks' }}">📎 {{ Str::limit($anex->original_name ?? 'Aneks', 25) }}</a>
                                @endforeach
                            </div>
                        @else
                            <span class="text-muted small">—</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @else
    <p class="text-muted">Nema ugovora ni aneksa kao kooperant. Ugovori i aneksi se dodaju u panelu „Ažuriranje ugovaranja” (po projektu).</p>
    @endif

    <hr>

    <h4 class="mt-4">Statistika ponuda</h4>
    @php
    $stats = $partner->ponudeStatistika();
    @endphp
    @if($stats['total'] > 0)
    <ul>
        <li>Ukupno ponuda: {{ $stats['total'] }}</li>
        <li>Odobrene ponude: {{ $stats['approved'] }}</li>
        <li>Ukupna vrednost odobrenih ponuda: @if($canSeeFinance){{ number_format($stats['odobrene_vrednost'], 2, ',', '.') }} RSD@else<span class="text-muted">—</span>@endif</li>
    </ul>
    @else
    <p>Ovaj partner još nema ponuda.</p>
    @endif

    <hr>

    <h5>Statistika slanja upita po emailu</h5>
    <p class="text-muted small mb-2">
        Ukupno poslato upita partneru:
        <strong>{{ (int) ($partner->email_upiti_sent_count ?? 0) }}</strong>.
        Jedno slanje (TO + CC) računa se kao <strong>jedan upit</strong>.
    </p>
    @if(!empty($emailUpitStatsRows))
        <table class="table table-bordered table-sm">
            <thead class="table-light">
                <tr>
                    <th>Email</th>
                    <th>Izvor</th>
                    <th>Uloga</th>
                    <th class="text-end">Upita kao TO</th>
                    <th>Poslednje slanje</th>
                </tr>
            </thead>
            <tbody>
                @foreach($emailUpitStatsRows as $row)
                    <tr>
                        <td>{{ $row['email'] }}</td>
                        <td>{{ $row['source_label'] }}</td>
                        <td>{{ $row['role_label'] }}</td>
                        <td class="text-end fw-semibold">{{ $row['sent_count'] }}</td>
                        <td>
                            @if($row['last_sent_at'])
                                {{ $row['last_sent_at']->format('d.m.Y H:i') }}
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="text-muted mb-0">Još nema sačuvane statistike slanja upita po email adresama.</p>
    @endif

    <hr>

    <!-- Dugme za modal dodavanje kontakta -->
    @if($canManagePartners)
    <button type="button" class="btn btn-primary btn-sm mb-3" data-bs-toggle="modal" data-bs-target="#kontaktEditModal">
        Dodaj kontakt osobu
    </button>
    @endif

    @if($canManagePartners)
    <div class="modal fade" id="kontaktEditModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" id="kontaktEditForm" action="{{ route('partner.kontakt.store', $partner->id) }}">
                @csrf
                <input type="hidden" name="_method" id="kontaktMethod" value="POST">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="kontaktEditTitle">Dodaj kontakt osobu</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-2">
                            <label>Ime i prezime</label>
                            <input type="text" name="ime" id="kontaktIme" class="form-control" required placeholder="npr. Petar Petrović">
                        </div>
                        <div class="mb-2">
                            <label>Email</label>
                            <input type="email" name="email" id="kontaktEmail" class="form-control">
                        </div>
                        <div class="mb-2">
                            <label>Telefon</label>
                            <input type="text" name="telefon" id="kontaktTelefon" class="form-control">
                        </div>
                        <div class="mb-2">
                            <label>Pozicija</label>
                            <input type="text" name="pozicija" id="kontaktPozicija" class="form-control">
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" value="1" id="kontaktInactive" name="inactive">
                            <label class="form-check-label" for="kontaktInactive">Nije aktivan</label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-success btn-sm">Sačuvaj</button>
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Zatvori</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
    @endif

    <!-- Tabela kontakata -->
    <h5>Kontakt osobe</h5>
    <table class="table table-bordered table-sm">
        <thead>
            <tr>
                <th>Ime i prezime</th>
                <th>Email</th>
                <th>Telefon</th>
                <th>Pozicija</th>
                @if($canManagePartners)
                <th></th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($partner->kontakti as $kontakt)
            <tr>
                <td>
                    {{ $kontakt->punoIme() }}
                    @if(!empty($kontakt->inactive))
                        <span class="badge text-bg-secondary ms-1">nije aktivan</span>
                    @endif
                </td>
                <td>{{ $kontakt->email }}</td>
                <td>{{ $kontakt->telefon }}</td>
                <td>{{ $kontakt->pozicija }}</td>
                @if($canManagePartners)
                <td>
                    <button type="button"
                            class="btn btn-sm btn-warning js-edit-kontakt"
                            data-bs-toggle="modal"
                            data-bs-target="#kontaktEditModal"
                            data-id="{{ $kontakt->id }}"
                            data-ime="{{ $kontakt->punoIme() }}"
                            data-email="{{ $kontakt->email }}"
                            data-telefon="{{ $kontakt->telefon }}"
                            data-pozicija="{{ $kontakt->pozicija }}"
                            data-inactive="{{ !empty($kontakt->inactive) ? '1' : '0' }}">
                        Izmeni
                    </button>
                </td>
                @endif
            </tr>
            @empty
            <tr>
                <td colspan="{{ $canManagePartners ? 5 : 4 }}" class="text-center">Nema dodatih kontakata</td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <hr>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <h5 class="mb-0">Ocene i komentari</h5>
        @if($canRatePartners)
            <button type="button"
                    class="btn btn-sm btn-outline-primary"
                    data-bs-toggle="modal"
                    data-bs-target="#partnerRatingModal">
                {{ $myPartnerRating ? 'Izmeni ocenu / komentar' : 'Dodaj ocenu / komentar' }}
            </button>
        @endif
    </div>
    @if(($partner->ratings ?? collect())->count() > 0)
        <table class="table table-bordered table-sm">
            <thead>
                <tr>
                    <th>Ko je ocenio</th>
                    <th>Ocena</th>
                    <th>Komentar</th>
                    <th>Datum</th>
                </tr>
            </thead>
            <tbody>
                @foreach($partner->ratings as $r)
                    <tr>
                        <td>{{ $r->user?->name ?? ('#' . $r->user_id) }}</td>
                        <td class="fw-semibold">{{ $r->stars }}/5</td>
                        <td style="white-space: pre-wrap;">{{ $r->comment }}</td>
                        <td>{{ optional($r->updated_at ?? $r->created_at)->format('d.m.Y H:i') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <div class="text-muted">Nema ocena.</div>
    @endif

    @if($canRatePartners)
        <div class="modal fade" id="partnerRatingModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <form method="POST" action="{{ route('partner.rating.upsert', $partner) }}">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">Ocena / komentar: {{ $partner->naziv }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mb-2">
                                <label class="form-label" for="partnerKarticaRatingStars">Zvezdice</label>
                                <select class="form-select" name="stars" id="partnerKarticaRatingStars" required>
                                    <option value="">Izaberi...</option>
                                    @for($i = 1; $i <= 5; $i++)
                                        <option value="{{ $i }}" @selected((int) ($myPartnerRating->stars ?? 0) === $i)>{{ $i }}</option>
                                    @endfor
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label" for="partnerKarticaRatingComment">Komentar</label>
                                <textarea class="form-control" name="comment" id="partnerKarticaRatingComment" rows="3">{{ $myPartnerRating->comment ?? '' }}</textarea>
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
    @endif

</div>

@if($canManagePartners)
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('kontaktEditModal');
    const form = document.getElementById('kontaktEditForm');
    const methodEl = document.getElementById('kontaktMethod');
    const titleEl = document.getElementById('kontaktEditTitle');
    const imeEl = document.getElementById('kontaktIme');
    const emailEl = document.getElementById('kontaktEmail');
    const telEl = document.getElementById('kontaktTelefon');
    const pozEl = document.getElementById('kontaktPozicija');
    const inactiveEl = document.getElementById('kontaktInactive');
    const storeUrl = @json(route('partner.kontakt.store', $partner->id));
    const updateUrlTpl = @json(url('partner/' . $partner->id . '/kontakt/__ID__'));

    modalEl?.addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        const isEdit = btn && btn.classList.contains('js-edit-kontakt');
        if (!btn || !form) return;

        if (!isEdit) {
            titleEl.textContent = 'Dodaj kontakt osobu';
            form.action = storeUrl;
            methodEl.value = 'POST';
            imeEl.value = '';
            emailEl.value = '';
            telEl.value = '';
            pozEl.value = '';
            if (inactiveEl) inactiveEl.checked = false;
            return;
        }

        const id = btn.getAttribute('data-id') || '';
        titleEl.textContent = 'Izmeni kontakt osobu';
        form.action = updateUrlTpl.replace('__ID__', id);
        methodEl.value = 'PUT';
        imeEl.value = btn.getAttribute('data-ime') || '';
        emailEl.value = btn.getAttribute('data-email') || '';
        telEl.value = btn.getAttribute('data-telefon') || '';
        pozEl.value = btn.getAttribute('data-pozicija') || '';
        if (inactiveEl) inactiveEl.checked = (btn.getAttribute('data-inactive') || '0') === '1';
    });
});
</script>
@endpush
@endif
@endsection