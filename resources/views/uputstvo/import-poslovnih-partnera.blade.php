@extends('layouts.app')
@include('layouts.navigation')

@section('content')
@php
    $tipPartnera = config('poslovni-partner-taxonomy.tip_partnera', []);
    $delatnosti = config('poslovni-partner-taxonomy.delatnosti', []);
@endphp
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-11 col-xl-10">
            <div class="card shadow-sm">
                <div class="card-header bg-info text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h4 class="mb-0"><i class="bi bi-people"></i> Uputstvo: Poslovni partneri i Excel import</h4>
                    <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-light">← Sva uputstva</a>
                </div>
                <div class="card-body">
                    <p class="lead mb-3">
                        Poslovni partneri imaju <strong>ulogu</strong>, <strong>tip partnera</strong>, <strong>delatnost</strong>
                        i naprednu pretragu. Excel import podržava nova polja.
                    </p>

                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <a href="{{ route('partners.index') }}" class="btn btn-sm btn-outline-dark" target="_blank">Lista partnera</a>
                        <a href="{{ route('partners.create') }}" class="btn btn-sm btn-outline-primary" target="_blank">Dodaj partnera</a>
                        <a href="{{ route('partners.import.form') }}" class="btn btn-sm btn-outline-secondary" target="_blank">Import</a>
                        <a href="{{ route('partners.export-template') }}" class="btn btn-sm btn-outline-success" target="_blank">
                            <i class="bi bi-file-earmark-excel"></i> Preuzmi template
                        </a>
                    </div>

                    <div class="accordion" id="partnerUputstvoAccordion">

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pu-h-pojmovi">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pu-c-pojmovi" aria-expanded="true" aria-controls="pu-c-pojmovi">
                                    1) Uloga, tip partnera i delatnost
                                </button>
                            </h2>
                            <div id="pu-c-pojmovi" class="accordion-collapse collapse show"
                                 aria-labelledby="pu-h-pojmovi" data-bs-parent="#partnerUputstvoAccordion">
                                <div class="accordion-body">
                                    <ul class="mb-3">
                                        <li><strong>Uloga partnera</strong> (<code>tip</code>) — investitor, podizvođač, dobavljač, projektant, ostalo. Ostaje na formi dodaj/izmena; <em>nije</em> u naprednoj pretrazi.</li>
                                        <li><strong>Tip partnera</strong> — poslovna kategorija (npr. Građevinski radovi). Može se izabrati više vrednosti.</li>
                                        <li><strong>Delatnost</strong> — konkretna oblast rada. Može se izabrati više vrednosti; lista se filtrira unosom teksta.</li>
                                        <li><strong>Status</strong> — ostaje na formi/kartici; <em>nije</em> u naprednoj pretrazi.</li>
                                        <li><strong>Prihod (2025)</strong> i <strong>Broj zaposlenih</strong> — vide i menjaju samo <strong>Istraživanje i razvoj</strong> i <strong>admin</strong>.</li>
                                    </ul>
                                    <p class="mb-0 small text-muted">
                                        Na listi partnera u tabeli se prikazuje <strong>Tip partnera</strong> (ne uloga). Napredna pretraga: tekst, tip partnera, delatnost, mesto, država.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pu-h-import">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pu-c-import" aria-expanded="false" aria-controls="pu-c-import">
                                    2) Excel import — koraci
                                </button>
                            </h2>
                            <div id="pu-c-import" class="accordion-collapse collapse"
                                 aria-labelledby="pu-h-import" data-bs-parent="#partnerUputstvoAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-3">
                                        <li>Preuzmite <strong>template</strong> (dugme iznad ili sa stranice Import).</li>
                                        <li>Popunite jedan red po partneru; za više kontakata istog partnera ponovite red sa istim PIB-om (za Hrvatsku: OIB) i drugim kontaktom.</li>
                                        <li>Uploadujte <code>.xlsx</code> na <a href="{{ route('partners.import.form') }}">Import</a>.</li>
                                        <li>Partner sa istim PIB-om ili OIB-om u <strong>istoj državi</strong> se ne menja. Isti broj u drugoj državi je novi partner.</li>
                                    </ol>
                                    <div class="alert alert-warning py-2 mb-0 small">
                                        Više tipova / delatnosti u jednoj ćeliji odvojite sa <code>|</code> ili <code>;</code>
                                        (ne zarezom — nazivi delatnosti sadrže zareze). Dozvoljeni su i <strong>ključevi</strong> i puni <strong>nazivi</strong>.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pu-h-kolone">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pu-c-kolone" aria-expanded="false" aria-controls="pu-c-kolone">
                                    3) Kolone u template-u
                                </button>
                            </h2>
                            <div id="pu-c-kolone" class="accordion-collapse collapse"
                                 aria-labelledby="pu-h-kolone" data-bs-parent="#partnerUputstvoAccordion">
                                <div class="accordion-body">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle mb-0">
                                            <thead class="table-light">
                                                <tr>
                                                    <th>Kolona</th>
                                                    <th>Obavezno</th>
                                                    <th>Opis</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr><td><code>partner_naziv</code></td><td>Ne</td><td>Naziv firme. Ako je prazan, red mora imati PIB ili OIB.</td></tr>
                                                <tr><td><code>partner_tip</code></td><td>Ne*</td><td>Uloga: investitor, podizvodjac, dobavljac, projektant, ostalo</td></tr>
                                                <tr><td><code>partner_email</code></td><td>Ne</td><td>Email firme</td></tr>
                                                <tr><td><code>partner_pib</code></td><td>Ne</td><td>PIB. Za državu Hrvatska ovde ide OIB. Isti broj u drugoj državi je drugi partner.</td></tr>
                                                <tr><td><code>partner_identifikacioni_broj</code></td><td>Ne</td><td>Matični / ID broj</td></tr>
                                                <tr><td><code>partner_mesto</code> / <code>partner_drzava</code></td><td>Ne</td><td>Lokacija</td></tr>
                                                <tr><td><code>partner_tip_partnera</code></td><td>Ne</td><td>Jedan ili više tipova (<code>|</code>)</td></tr>
                                                <tr><td><code>partner_delatnost</code></td><td>Ne</td><td>Jedna ili više delatnosti (<code>|</code>)</td></tr>
                                                <tr><td><code>partner_primarna_delatnost</code></td><td>Ne</td><td>Slobodan tekstualni opis</td></tr>
                                                <tr><td><code>partner_status</code></td><td>Ne</td><td>proveriti_bilanse, aktivan, potencijalni_partner, nije_za_saradnju</td></tr>
                                                <tr><td><code>partner_status_komentar</code></td><td>Ne</td><td>Komentar uz status</td></tr>
                                                <tr><td><code>partner_prihod_2025</code></td><td>Ne</td><td>Samo IR / admin pri importu</td></tr>
                                                <tr><td><code>partner_broj_zaposlenih</code></td><td>Ne</td><td>Samo IR / admin pri importu</td></tr>
                                                <tr><td><code>partner_subcategory_id</code></td><td>Ne</td><td>ID potkategorije iz sistema</td></tr>
                                                <tr><td><code>partner_broj_dana_placanja</code> / <code>partner_datum_placanja</code></td><td>Ne</td><td>Datum u formatu YYYY-MM-DD</td></tr>
                                                <tr><td><code>kontakt_*</code></td><td>Ne</td><td>Kontakt osoba (ime obavezno ako postoji kontakt)</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                    <p class="small text-muted mt-2 mb-0">* Uloga nije obavezna u Excelu, ali je obavezna na formi u aplikaciji.</p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pu-h-tipovi">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pu-c-tipovi" aria-expanded="false" aria-controls="pu-c-tipovi">
                                    4) Dozvoljeni tipovi partnera (ključ → naziv)
                                </button>
                            </h2>
                            <div id="pu-c-tipovi" class="accordion-collapse collapse"
                                 aria-labelledby="pu-h-tipovi" data-bs-parent="#partnerUputstvoAccordion">
                                <div class="accordion-body">
                                    <ul class="mb-0">
                                        @foreach($tipPartnera as $key => $label)
                                            <li><code>{{ $key }}</code> — {{ $label }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="pu-h-delatnosti">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                        data-bs-target="#pu-c-delatnosti" aria-expanded="false" aria-controls="pu-c-delatnosti">
                                    5) Dozvoljene delatnosti (ključ → naziv)
                                </button>
                            </h2>
                            <div id="pu-c-delatnosti" class="accordion-collapse collapse"
                                 aria-labelledby="pu-h-delatnosti" data-bs-parent="#partnerUputstvoAccordion">
                                <div class="accordion-body">
                                    <div class="table-responsive" style="max-height: 420px; overflow:auto;">
                                        <table class="table table-sm table-striped mb-0">
                                            <thead class="table-light sticky-top">
                                                <tr>
                                                    <th>Ključ</th>
                                                    <th>Naziv</th>
                                                    <th>Podrazumevani tip</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($delatnosti as $key => $item)
                                                    <tr>
                                                        <td><code>{{ $key }}</code></td>
                                                        <td>{{ $item['label'] ?? $key }}</td>
                                                        <td class="small">{{ $tipPartnera[$item['tip_partnera'] ?? ''] ?? ($item['tip_partnera'] ?? '—') }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
