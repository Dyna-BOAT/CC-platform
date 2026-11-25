@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-11 col-xl-10">
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-warning d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h4 class="mb-0"><i class="bi bi-diagram-3"></i> Uputstvo: Predmer, analiza ponuda i predlog na saglasnost</h4>
                    <div class="d-flex gap-2 flex-wrap">
                        <a href="{{ route('uputstvo.plan-ugovaranja') }}" class="btn btn-sm btn-light">Plan ugovaranja</a>
                        <a href="{{ route('uputstvo.pracenje-ponuda') }}" class="btn btn-sm btn-light">Saglasnosti</a>
                        <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-light">← Sva uputstva</a>
                    </div>
                </div>
                <div class="card-body">
                    <p class="lead mb-0">
                        Tok: <strong>predmer</strong> iz izlazne → <strong>analiza ponuda</strong> podizvođača →
                        <strong>predlog na saglasnost</strong> (čekiranje parametara + saglasnost na dokumentu) → predlog / ugovor.
                    </p>
                </div>
            </div>

            {{-- Gde su dugmad --}}
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-light">
                    <h5 class="mb-0"><i class="bi bi-cursor"></i> 1. Gde se nalaze dugmad</h5>
                </div>
                <div class="card-body">
                    <p class="mb-3">
                        Ulaz: projekat → kartica <strong>Plan ugovaranja</strong>
                        (<code>/plan-ugovaranja-projekta/{projekat}</code>).
                    </p>

                    <h6 class="fw-semibold">A) Traka iznad tabele (ceo projekat)</h6>
                    <div class="table-responsive mb-4">
                        <table class="table table-sm table-bordered align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Dugme</th>
                                    <th>Šta radi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><span class="badge bg-outline-primary border text-dark">Uvezi iz izlazne</span></td>
                                    <td>Kopira predmer/predračun sa prihvaćene izlazne tenderske ponude u projekat i otvara draft u pripremi predmera.</td>
                                </tr>
                                <tr>
                                    <td><span class="badge border text-dark">Analiza ponuda</span></td>
                                    <td>Otvara <strong>poređenje / analizu ponuda</strong> (<code>/poredjenje-ponuda/novo</code>) sa projektnim BOQ-om kao bazom.</td>
                                </tr>
                                <tr>
                                    <td><span class="badge border text-dark">Priprema predmera</span></td>
                                    <td>Pregled / potvrda uvezenog predmera (kategorije, dinamika).</td>
                                </tr>
                                <tr>
                                    <td><span class="badge border text-dark">Gantt prikaz</span> / <span class="badge border text-dark">Analiza pokrivanja</span></td>
                                    <td>Praćenje rokova/količina (GK) i pokrivenosti plana.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <h6 class="fw-semibold">B) Na svakoj stavci plana (kolona „Predlog ugovaranja”)</h6>
                    <div class="table-responsive mb-0">
                        <table class="table table-sm table-bordered align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Dugme / polje</th>
                                    <th>Šta radi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><span class="badge bg-warning text-dark">Čekiranje parametara</span></td>
                                    <td>Otvara modal: sistem unapred označi ispunjene parametre; potvrda otključava upload predloga.</td>
                                </tr>
                                <tr>
                                    <td><span class="badge bg-success">Parametri OK</span></td>
                                    <td>Čekiranje je već potvrđeno za tu stavku.</td>
                                </tr>
                                <tr>
                                    <td>Upload fajla predloga</td>
                                    <td><strong>Disabled</strong> dok čekiranje nije potvrđeno. Posle potvrde — fajl ide na Drive (Predlog ugovora).</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="alert alert-info mt-3 mb-0">
                        Na istoj stavci, u bloku <strong>Odobrena ponuda</strong>, ako postoji fajl saglasnosti videćete link
                        <a href="#" class="pe-none">Saglasnost</a> (Drive). Detaljnije u odeljku 3.
                    </div>
                </div>
            </div>

            {{-- Ko ima pristup --}}
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-light">
                    <h5 class="mb-0"><i class="bi bi-shield-lock"></i> 2. Ko ima pristup</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Funkcija</th>
                                    <th>Ko</th>
                                    <th>Napomena</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>Plan ugovaranja (pregled / izmena)</td>
                                    <td>Korisnici sa pristupom projektu (koordinatori, nabavka, pravna, direktori…)</td>
                                    <td>Kartica na projektu</td>
                                </tr>
                                <tr>
                                    <td><strong>Analiza ponuda / poređenje</strong></td>
                                    <td>
                                        Ulogovani korisnici sa pristupom tender/projekat komercijali
                                        (blokira se ulogama bez komercijalnog pristupa — <code>BlockTenderCommercialAccess</code>)
                                    </td>
                                    <td>Ruta <code>/poredjenje-ponuda</code></td>
                                </tr>
                                <tr>
                                    <td>Priprema predmera</td>
                                    <td>
                                        <strong>admin / superadmin</strong>,
                                        <strong>koordinator*</strong>,
                                        <strong>Rukovodilac radova na gradilištu AG</strong>
                                    </td>
                                    <td><code>UserRoleAccess::canPreparePredmer</code></td>
                                </tr>
                                <tr>
                                    <td>Analiza / saglasnosti (tenderski ekran)</td>
                                    <td>
                                        Isti kao priprema predmera + direktori (Direktor, Izvršni, Operativni, Istraživanje…),
                                        tehnički direktori, Pravnik, Menadžer gradilišne dokumentacije,
                                        Rukovodilac TP / MEP, Referent tehničke pripreme
                                    </td>
                                    <td><code>UserRoleAccess::canOpenAnalizaPonuda</code></td>
                                </tr>
                                <tr>
                                    <td>Analiza pokrivanja (plan)</td>
                                    <td>Koordinator projekta, Direktor, Izvršni direktor, admin</td>
                                    <td>Middleware na ruti</td>
                                </tr>
                                <tr>
                                    <td>Upload ugovora podizvođača</td>
                                    <td><strong>Pravnik</strong>, admin / superadmin (i legacy „Rukovodilac pravne službe”)</td>
                                    <td>Na stavci plana</td>
                                </tr>
                                <tr>
                                    <td>Čekiranje parametara + predlog ugovora</td>
                                    <td>Ko može da snimi plan ugovaranja na projektu</td>
                                    <td>Bez potvrđenog čekiranja upload predloga je blokiran</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="small text-muted mb-0">
                        Tenderska <em>analiza ponuda / saglasnosti</em> i <em>analiza paketa u realizaciji</em> su povezane, ali nisu isti ekran:
                        prva obrađuje ulazne dokumente i saglasnost po fajlu; druga poredi Excel pakete u realizaciji.
                    </p>
                </div>
            </div>

            {{-- Saglasnost --}}
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-light">
                    <h5 class="mb-0"><i class="bi bi-file-earmark-check"></i> 3. Kako se vidi da je dobijena saglasnost</h5>
                </div>
                <div class="card-body">
                    <p>
                        Saglasnost se veže za <strong>konkretan dokument ponude</strong>
                        (<code>PonudaDokument.saglasnost_google_file_id</code> (fajl na Drive-u), ne „u vazduhu” na celu listu.
                    </p>

                    <h6 class="fw-semibold mt-3">Gde proveriti</h6>
                    <ol class="mb-3">
                        <li>
                            <strong>Plan ugovaranja → stavka</strong> — ako je vezana odobrena ponuda i postoji saglasnost,
                            pored bedža „Odobrena ponuda” stoji link <strong>Saglasnost</strong> (otvara Drive).
                        </li>
                        <li>
                            <strong>Čekiranje parametara</strong> — stavka „Saglasnost na odobrenom dokumentu“:
                            sistem stavlja <em>OK</em> samo ako na vezanom dokumentu postoji fajl saglasnosti;
                            inače <em>Nedostaje</em> (možete staviti <em>Ne važi</em> uz napomenu).
                        </li>
                        <li>
                            <strong>Analiza ponuda / saglasnosti</strong> (tender) — status i upload saglasnosti po fajlu.
                            Detaljno: <a href="{{ route('uputstvo.pracenje-ponuda') }}">Uputstvo: Praćenje ponuda i saglasnosti</a>.
                        </li>
                        <li>
                            <strong>Kontrolni panel direktora</strong> —
                            <a href="{{ route('saglasnosti.ponude.index') }}">Saglasnosti na ponude</a>.
                        </li>
                    </ol>

                    <div class="alert alert-warning mb-0">
                        <strong>Nema linka „Saglasnost”</strong> na stavci = na vezanom odobrenom dokumentu nije upisan
                        <code>saglasnost_google_file_id</code>. Prvo završite saglasnost u analizi ponuda, pa se vratite na čekiranje / predlog.
                    </div>
                </div>
            </div>

            {{-- Redosled --}}
            <div class="card shadow-sm mb-4">
                <div class="card-header bg-light">
                    <h5 class="mb-0"><i class="bi bi-list-ol"></i> 4. Preporučeni redosled rada</h5>
                </div>
                <div class="card-body">
                    <ol class="mb-0">
                        <li>Prihvati izlaznu tendersku ponudu (predmer/predračun u paketu).</li>
                        <li>Na planu ugovaranja: <strong>Uvezi iz izlazne</strong> → potvrdi draft u pripremi predmera.</li>
                        <li>Pošalji upite / primi ulazne ponude → po potrebi <strong>Analiza ponuda</strong>.</li>
                        <li><strong>Predlog na saglasnost</strong>: odobri ulaznu i uradi saglasnost na dokumentu; na stavci plana <strong>Čekiranje parametara</strong> → Potvrdi.</li>
                        <li>Upload <strong>predloga ugovora</strong>, zatim (Pravnik) ugovor podizvođača.</li>
                        <li>Količine / situacije: Gantt → uvoz/praćenje GK iz odobrene ponude.</li>
                    </ol>
                </div>
            </div>

            <div class="text-muted small">
                Tehnička mapa: <code>docs/REALIZACIJA_PREDMER_ANALIZA_UGOVOR.md</code>
            </div>
        </div>
    </div>
</div>
@endsection
