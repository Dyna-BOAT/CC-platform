@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4 uput-stampa">
    <div class="row justify-content-center">
        <div class="col-lg-11 col-xl-10">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3 no-print">
                <div>
                    <a href="{{ route('uputstvo.index') }}" class="small">← Sva uputstva</a>
                </div>
                <button type="button" class="btn btn-dark" onclick="window.print()">Štampaj</button>
            </div>

            <header class="mb-4">
                <p class="small text-muted mb-1">Structura Concept · uputstvo za štampu</p>
                <h1 class="h3 fw-bold mb-2">Analiza ponuda</h1>
                <p class="mb-2">
                    Ekran je <strong>Saglasnosti na ponude</strong> za jedan tender
                    (<code>/analiza-ponuda/{tender}</code>).
                    Jedan red je jedna ponuda (partner). Svaki fajl te ponude obrađuje se posebno.
                </p>
                <p class="mb-0 small text-muted">
                    Štampa: dugme <strong>Štampaj</strong> ili Ctrl+P. U dijalogu štampača uključite pozadinu ako želite sive zaglavlja tabela.
                    Kraći vodiči:
                    <a href="{{ route('uputstvo.pracenje-ponuda') }}">Praćenje ponuda i saglasnosti</a>,
                    <a href="{{ route('uputstvo.analiza-ponuda-poredjenje') }}">Poređenje Excela</a>.
                </p>
            </header>

            <section class="uput-block">
                <h2>1. Kako se otvara</h2>
                <ol>
                    <li>Lista projekata → na projektu <strong>Saglasnosti na ponude</strong>.</li>
                    <li>Isti ekran: <strong>Lista upita za ponudu</strong> → gore desno <strong>Saglasnosti na ponude</strong>.</li>
                    <li>Pregled projekta → dugme ka analizi tog tendera.</li>
                </ol>
                <p class="mb-0">Ponude su već na listi upita (upload ili prilog iz maila). Ovaj ekran ih ne šalje; ovde se čitaju, odobravaju i vezuju dalje.</p>
            </section>

            <section class="uput-block">
                <h2>2. Gornja traka</h2>
                <table class="table table-sm table-bordered">
                    <thead class="table-light">
                        <tr><th>Stavka</th><th>Šta radi</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>Filtriraj po grupi radova</strong></td>
                            <td>Padajuća lista: <em>Sve grupe</em>, <em>Nema kategorije</em>, ili jedna grupa (šifra i naziv).</td>
                        </tr>
                        <tr>
                            <td><strong>Filtriraj</strong></td>
                            <td>Primenjuje izabranu grupu. Ispod ostaju samo kartice te grupe. Poruka <em>Nema ponuda za izabranu grupu radova</em> znači da u filteru nema redova.</td>
                        </tr>
                        <tr>
                            <td><strong>Uputstvo</strong></td>
                            <td>Otvara ovo uputstvo u novom tabu.</td>
                        </tr>
                        <tr>
                            <td><strong>Poređenje Excel</strong></td>
                            <td>Otvara novu obradu predmera i Excel ponuda. Dugmad tog ekrana su u odeljku 10.</td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section class="uput-block">
                <h2>3. Kartica grupe</h2>
                <p>Svaka grupa radova je posebna kartica. Naslov je <em>šifra – naziv – vrsta — Saglasnosti na ponude</em>. Grupa bez kategorije nosi naslov <em>Nema kategorije</em>.</p>
                <p class="mb-0">Tabela ima sedam kolona: <strong>Ponudjač</strong>, <strong>Datum</strong>, <strong>Vrednost</strong>, <strong>Tip</strong>, <strong>Status ponude</strong>, <strong>Kategorije</strong>, <strong>Dokumenti ponude</strong>.</p>
            </section>

            <section class="uput-block">
                <h2>4. Jedan red ponude</h2>
                <p>Ove stavke važe za celu ponudu (sve fajlove tog partnera u toj grupi).</p>
                <table class="table table-sm table-bordered">
                    <thead class="table-light">
                        <tr><th>Stavka / dugme</th><th>Šta radi</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>Naziv ponuđača</strong></td>
                            <td>Partner, pa naziv sa liste, pa upisano ime. Crta ako ništa od toga nije upisano.</td>
                        </tr>
                        <tr>
                            <td><strong>Istorija</strong></td>
                            <td>Prozor <em>Istorija aktivnosti</em>: ko je šta evidentirao. <strong>Otvori na stranici</strong> vodi na punu istoriju. <strong>Zatvori</strong> gasi prozor.</td>
                        </tr>
                        <tr>
                            <td><strong>Datum</strong></td>
                            <td>Dan kada je ponuda evidentirana (dd.mm.gggg).</td>
                        </tr>
                        <tr>
                            <td><strong>Vrednost</strong> i olovka ✎</td>
                            <td>Iznos radova. Olovka otvara <em>Izmeni vrednost radova</em>. Format sa tačkom za hiljade i zarezom za decimale (npr. 1.250.000,00). <strong>Sačuvaj</strong> upisuje iznos. <strong>Otkaži</strong> zatvara bez izmene.</td>
                        </tr>
                        <tr>
                            <td><strong>Tip</strong> i olovka ✎</td>
                            <td>Lista: <em>Rad</em>, <em>Materijal</em>, <em>Rad i Materijal</em>. Olovka snima izbor. Sama promena liste još nije sačuvana dok se olovka ne pritisne.</td>
                        </tr>
                        <tr>
                            <td><strong>Revizija</strong> (prekidač)</td>
                            <td>Uključeno: ponuda je vraćena na reviziju. Obavezan je prozor <em>Vraćeno na reviziju — komentar</em>. <strong>Sačuvaj</strong> pamti komentar, ko je uneo i vreme. Prazan komentar se ne prima. <strong>Odustani</strong> vraća prekidač. Isključivanje prekidača skida reviziju i briše komentar.</td>
                        </tr>
                        <tr>
                            <td>Olovka pored revizije</td>
                            <td>Vidi je onaj ko je uneo komentar, i administrator. Otvara <em>Izmeni komentar — vraćeno na reviziju</em>.</td>
                        </tr>
                        <tr>
                            <td><strong>Odustali</strong> (prekidač)</td>
                            <td>Partner je odustao od cele ponude. Prozor <em>Evidencija odustajanja</em>: kućica <em>Ponudilac je odustao</em> i <em>Kratak komentar</em> (obavezan dok je oznaka uključena, do 255 znakova). <strong>Sačuvaj</strong> / <strong>Otkaži</strong>. Ispod prekidača ostaju komentar, ime i datum. Prekidač je siv ako nemate pravo da označite odustajanje.</td>
                        </tr>
                        <tr>
                            <td><strong>Kategorije</strong> i olovka ✎</td>
                            <td>Bedževi već vezanih stavki: grupa (sivo), vrsta (plavo), pozicija (žuto), materijal (tamno plavo). Olovka otvara <em>Kategorije radova</em>. Pretraga grupe, vrste i pozicije; izabrano se skida bedžom. Za materijal: pretraga po planu nabavke projekta; Enter dodaje slobodan naziv. <strong>Sacuvaj</strong> upisuje vezu. <strong>Otkazi</strong> zatvara prozor.</td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section class="uput-block">
                <h2>5. Dokumenti ponude (po fajlu)</h2>
                <p>Kolona <strong>Dokumenti ponude</strong>. Ako ima više fajlova, iznad stoji broj i tekst <em>saglasnost po fajlu</em>. Svaki fajl je posebna kartica. <em>Nema fajlova</em> znači da na toj ponudi još nema dokumenta.</p>
                <table class="table table-sm table-bordered">
                    <thead class="table-light">
                        <tr><th>Stavka / dugme</th><th>Šta radi</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>Ime fajla</strong></td>
                            <td>PDF i slika otvaraju pregled u pregledaču. Ostali tipovi otvaraju fajl na Drive-u.</td>
                        </tr>
                        <tr>
                            <td>Bedž <strong>Odbijena</strong></td>
                            <td>Taj fajl je potpisan kao odbijen. Prelaz mišem pokazuje razlog.</td>
                        </tr>
                        <tr>
                            <td>Bedž <strong>Odobrena</strong></td>
                            <td>Kućica odobrenja je sačuvana. Ispod imena stoji <em>Odobrio ime · datum i vreme</em>.</td>
                        </tr>
                        <tr>
                            <td>Kućica <strong>Uračunato</strong></td>
                            <td>Ovaj fajl ulazi u izlaznu ponudu ka investitoru. Čekiranje se upisuje tek dugmetom <strong>Sačuvaj odobrenu ponudu</strong> na dnu kartice.</td>
                        </tr>
                        <tr>
                            <td>Kućica <strong>Odobrena</strong></td>
                            <td>Otvara prozor <em>Odobrenje ponude</em>. Lista <strong>Odobrava</strong>: Ivan Tanasković, Jelica Rađen, Zorica Brđanin Josić, Nemanja Košević, Marko Rodić (nalog koji postoji bira se kao korisnik; lice bez naloga ostaje kao ime). <strong>Potvrdi odobrenje</strong> čekira kućicu i pamti izbor. <strong>Otkaži</strong> vraća kućicu. Kućica je siva ako nemate pravo na taj dokument. Skidanje čekiranja skida odobrenje; i to se upisuje dugmetom <strong>Sačuvaj odobrenu ponudu</strong>.</td>
                        </tr>
                        <tr>
                            <td><strong>Saglasnost</strong> (sivo, upload)</td>
                            <td>Još nema fajla saglasnosti. Prozor <em>Upload saglasnosti</em> pokazuje ime dokumenta. Polje <em>Fajl saglasnosti</em> prima PDF, Word, Excel ili sliku. <strong>Upload</strong> kači fajl uz taj dokument. <strong>Otkazi</strong> zatvara prozor.</td>
                        </tr>
                        <tr>
                            <td><strong>Saglasnost</strong> (zeleno)</td>
                            <td>Fajl saglasnosti već postoji. Klik otvara taj fajl na Drive-u.</td>
                        </tr>
                        <tr>
                            <td><strong>Revizija</strong> (žuto)</td>
                            <td>Vidi se kad je anotacijom potpisana revizija tog fajla. Otvara fajl revizije na Drive-u.</td>
                        </tr>
                        <tr>
                            <td><strong>Odbijena</strong> (crveno)</td>
                            <td>Vidi se kad je anotacijom potpisano odbijanje tog fajla. Otvara anotirani odbijeni dokument. Ostali fajlovi iste ponude ostaju u obradi.</td>
                        </tr>
                        <tr>
                            <td><strong>Obrada</strong></td>
                            <td>Otvara prozor <em>Nastavi obradu — predmer → kategorije</em> za Excel tog fajla. Stavke i dugmad su u odeljku 9. Ako tender nema projekat, prozor javlja da predmer nije moguće otvoriti.</td>
                        </tr>
                        <tr>
                            <td><strong>Anotiraj</strong></td>
                            <td>Dok saglasnost još nije potpisana. PDF i slika idu u crtač. Excel i tekst idu u kopiju na Drive-u. Alatke su u odeljku 8.</td>
                        </tr>
                        <tr>
                            <td><strong>Nastavi</strong></td>
                            <td>Isto dugme posle postojeće saglasnosti: sledeći potpis na istom fajlu.</td>
                        </tr>
                        <tr>
                            <td>Kanta (obriši)</td>
                            <td>Vidi se samo dok ponuda ima više dokumenata, i samo vlasniku unosa, onome ko je stavio fajl, ili administratoru. Potvrda: <em>Obrisati dokument …? Ostali dokumenti ove ponude ostaju.</em> Poslednji fajl se ovde ne briše.</td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section class="uput-block">
                <h2>6. Podnožje kartice grupe</h2>
                <table class="table table-sm table-bordered">
                    <thead class="table-light">
                        <tr><th>Dugme</th><th>Šta radi</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>Upload analiza</strong></td>
                            <td>Prozor <em>Upload analiza fajlova</em>. <em>Izaberi fajlove</em> prima više fajlova odjednom (radna analiza grupe, na Drive). <strong>Upload</strong> šalje. <strong>Otkazi</strong> zatvara. Na grupi <em>Nema kategorije</em> umesto dugmeta stoji da je upload nedostupan.</td>
                        </tr>
                        <tr>
                            <td>Linkovi <strong>Analiza:</strong></td>
                            <td>Imena već otpremljenih fajlova analize te grupe. Svaki link otvara fajl na Drive-u.</td>
                        </tr>
                        <tr>
                            <td><strong>Sačuvaj odobrenu ponudu</strong></td>
                            <td>Upisuje kućice <em>Uračunato</em> i <em>Odobrena</em> za sve dokumente te kartice, zajedno sa izabranim odobravaocem. Na dokumentu ostaje <em>Odobrio: ime · datum</em>. Kad je u grupi odobren tačno jedan dokument, stavke plana ugovaranja te grupe dobijaju tu ponudu i status <em>U toku ugovaranja</em> (već ugovorena stavka ostaje <em>Ugovoreno</em>).</td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <section class="uput-block">
                <h2>7. Stavke plana ugovaranja</h2>
                <p>Ispod tabele, kad grupa već ima stavke plana. Naslov broji stavke. Svaki red je preklop:</p>
                <ul>
                    <li>Bedž statusa: <em>U toku ugovaranja</em>, <em>Ugovoreno</em> ili <em>Nije ugovoreno</em>.</li>
                    <li>Šifra ugovaranja, kooperant, kratak opis, vrednost.</li>
                    <li>Bedž <em>Nema stavki u dinamickom planu</em> kad na toj stavci nema redova dinamike te verzije.</li>
                </ul>
                <p class="mb-0">Otvoren red pokazuje grupu, vrstu i poziciju, pa tabelu dinamike: šifra, opis, podpozicija, početak, kraj, vrednost, status aktivnosti. Ako redova nema, stoji upozorenje da u dinamičkom planu nema stavki.</p>
            </section>

            <section class="uput-block">
                <h2>8. Anotacija dokumenta</h2>
                <h3>PDF i slika — prozor „Anotacija dokumenta”</h3>
                <table class="table table-sm table-bordered">
                    <thead class="table-light">
                        <tr><th>Dugme</th><th>Šta radi</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>↖</td><td>Selekcija i skrol. Pomeranje i izbor već nacrtanog.</td></tr>
                        <tr><td>✓</td><td>Stikliranje.</td></tr>
                        <tr><td>✗</td><td>Precrtavanje.</td></tr>
                        <tr><td>T</td><td>Tekst na dokumentu.</td></tr>
                        <tr><td>✎</td><td>Slobodna olovka.</td></tr>
                        <tr><td>− / + / 1:1</td><td>Umanjenje, uvećanje, povratak na prirodnu veličinu.</td></tr>
                        <tr><td>↶</td><td>Korak unazad.</td></tr>
                        <tr><td>🗑</td><td>Briše oznake na stranici.</td></tr>
                        <tr><td>‹ / ›</td><td>Prethodna i sledeća stranica PDF-a.</td></tr>
                        <tr><td><strong>Potpiši dokument</strong></td><td>Stavlja potpis na crtež pre snimanja odluke.</td></tr>
                        <tr><td>Status napomene</td><td>Lista: <em>Saglasan</em>, <em>Za reviziju</em>, <em>Odbija</em>.</td></tr>
                        <tr><td><strong>Sačuvaj napomenu i status</strong></td><td>Pamti napomenu i izabrani status. Potpis saglasnosti još ne ide ovim dugmetom.</td></tr>
                        <tr><td><strong>Potpiši saglasnost</strong></td><td>Snima anotirani fajl kao saglasnost. Dugme na kartici dokumenta posle toga piše <strong>Nastavi</strong>, a zeleno <strong>Saglasnost</strong> otvara fajl.</td></tr>
                        <tr><td><strong>Potpiši za reviziju</strong></td><td>Snima fajl revizije. Na kartici se pojavljuje žuto <strong>Revizija</strong>.</td></tr>
                        <tr><td><strong>Potpiši kao odbijenu</strong></td><td>Snima odbijeni fajl. Na kartici bedž i crveno dugme <strong>Odbijena</strong>. Ostali dokumenti ponude ostaju.</td></tr>
                        <tr><td><strong>Zatvori</strong></td><td>Gasi prozor.</td></tr>
                    </tbody>
                </table>
                <h3>Excel i tekst — prozor „Kopija za izmenu na Drive-u”</h3>
                <p>Aplikacija pravi kopiju za izmenu. <strong>Otvori za izmenu</strong> vodi na tu kopiju.</p>
                <ul class="mb-0">
                    <li><strong>Sačuvaj samo napomenu</strong> — napomena bez potpisa odluke.</li>
                    <li><strong>Potpiši saglasnost</strong>, <strong>Potpiši za reviziju</strong>, <strong>Potpiši kao odbijenu</strong> — ista tri ishoda kao na PDF-u.</li>
                    <li><strong>Otkaži</strong> — zatvara prozor.</li>
                </ul>
            </section>

            <section class="uput-block">
                <h2>9. Obrada — predmer u kategorije</h2>
                <p>Dugme <strong>Obrada</strong> na fajlu. Excel stavke tog dokumenta vezuju se na šifarnik: grupa → vrsta → pozicija → podpozicija. POZ i šifra ostaju odvojena polja radi uparivanja sa predmerom.</p>
                <table class="table table-sm table-bordered">
                    <thead class="table-light">
                        <tr><th>Stavka / dugme</th><th>Šta radi</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><strong>Ponovo učitaj Excel</strong></td>
                            <td>Ponovo čita stavke iz fajla odobrene ponude.</td>
                        </tr>
                        <tr>
                            <td><strong>Pretraga stavki</strong></td>
                            <td>Sužava tabelu po šifri, POZ-u ili opisu.</td>
                        </tr>
                        <tr>
                            <td><strong>Grupa</strong> (filter)</td>
                            <td><em>Sve grupe</em> ili jedna grupa šifarnika.</td>
                        </tr>
                        <tr>
                            <td><strong>Samo nepovezane</strong></td>
                            <td>Ostaju redovi kojima još nisu dodeljeni vrsta ili pozicija.</td>
                        </tr>
                        <tr>
                            <td>Kolone reda</td>
                            <td>POZ, šifra, opis, jedinica, ugovorena količina, pretraga kategorije, padajuće liste grupe / vrste / pozicije / podpozicije, predlog.</td>
                        </tr>
                        <tr>
                            <td><strong>Prihvati (skor)</strong></td>
                            <td>Kad je poklapanje između 40 i 69. Popunjava grupu, vrstu, poziciju i podpoziciju iz predloga. Skor 70 i više već stoji kao predlog za vezu, bez ovog dugmeta.</td>
                        </tr>
                        <tr>
                            <td><strong>Sačuvaj</strong></td>
                            <td>Upisuje dodele, redovi ostaju na proveri.</td>
                        </tr>
                        <tr>
                            <td><strong>Potvrdi povezivanje</strong></td>
                            <td>Upisuje dodele i potvrđuje vezu stavki sa šifarnikom.</td>
                        </tr>
                    </tbody>
                </table>
                <p class="mb-0">Ako fajl nije Excel, prazan je ili je oštećen, iznad tabele stoji razlog (<em>Nema Excela</em>, <em>Fajl nije Excel</em>, <em>Excel je oštećen</em>, <em>Excel je prazan</em>) i link <em>Otvori fajl</em>.</p>
            </section>

            <section class="uput-block">
                <h2>10. Poređenje Excel</h2>
                <h3>Otvaranje (posle dugmeta Poređenje Excel)</h3>
                <table class="table table-sm table-bordered">
                    <thead class="table-light">
                        <tr><th>Stavka / dugme</th><th>Šta radi</th></tr>
                    </thead>
                    <tbody>
                        <tr><td><strong>Naslov</strong></td><td>Ime ove obrade.</td></tr>
                        <tr><td>Predmer</td><td>Uzima se iz tenderske dokumentacije, osim ako administrator na listi Analiza ponuda izabere <em>Samo sa računara</em>. Tada se predmer otprema sa računara. Drive link i dalje može da zameni izbor.</td></tr>
                        <tr><td><strong>Pretraga po kategoriji radova</strong></td><td>Sužava dokumente sa liste upita.</td></tr>
                        <tr><td><strong>Izaberi ponude sa liste upita</strong></td><td>Excel dokumenti koji ulaze u grid.</td></tr>
                        <tr><td><strong>+ Dodaj dokument</strong></td><td>Ručni red: oznaka, partner, tip angažovanja (Rad / Materijal / Rad i materijal), Excel upload ili Drive link.</td></tr>
                        <tr><td><strong>Otvori predmer</strong> / <strong>Uporedi sada</strong></td><td>Pokreće obradu. <em>Otvori predmer</em> stoji dok nijedna ponuda nije unapred izabrana; <em>Uporedi sada</em> kad ponude već jesu.</td></tr>
                    </tbody>
                </table>
                <h3>Ekran gotove obrade — blok Postavka</h3>
                <table class="table table-sm table-bordered">
                    <thead class="table-light">
                        <tr><th>Stavka / dugme</th><th>Šta radi</th></tr>
                    </thead>
                    <tbody>
                        <tr><td><strong>← Lista</strong></td><td>Spisak poređenja tog tendera ili projekta.</td></tr>
                        <tr><td><strong>Log pripreme</strong></td><td>Tok pripreme fajlova. Vidi ga korisnik sa tim pravom.</td></tr>
                        <tr><td><strong>Lista upita i ponuda</strong></td><td>Vraća na listu upita tendera.</td></tr>
                        <tr><td><strong>Preuzmi izlaznu (ZIP)</strong></td><td><em>Bez dodatnih pozicija</em> ili <em>Sa dodatnim pozicijama</em>. Excel predmera sa izabranim cenama, izgled sheeta ostaje kao kod investitora. Član tima tendera i administrator preuzimaju ZIP u svakom trenutku, i dok nisu izabrane sve pozicije. Ostali ga preuzimaju kad je za svaku poziciju pokriven rad i materijal (jedna puna ponuda, ili posebno rad i posebno materijal).</td></tr>
                        <tr><td><strong>Sačuvaj verziju</strong></td><td>Snimak obrade. Izbor cene i izmena ćelije već se čuvaju čim se urade; ovo pravi verziju.</td></tr>
                        <tr><td><strong>Objavi v…</strong></td><td>Pored je lista <em>Bez dodatnih pozicija</em> / <em>Sa dodatnim pozicijama</em>. Objava otvara formu izlazne ponude i prilaže ZIP. Posle objave izmene te analize više ne prolaze. Dugme se vidi na neobjavljenoj verziji.</td></tr>
                        <tr><td><strong>FI % (TEP 0)</strong></td><td>Prikaz procenta sa tendera. <em>nije unesen</em> znači da se cena ponude još ne može izabrati. <strong>Izmena na TEP 0</strong> vodi na listu tendera.</td></tr>
                        <tr><td><strong>Format cene</strong></td><td>Kako se pišu cene posle FI. Izmena se čuva odmah.</td></tr>
                        <tr><td><strong>Preuzmi dokument obrade</strong></td><td>Skida pregled onoga što je trenutno u tabeli.</td></tr>
                        <tr><td><strong>Opis pozicije</strong></td><td>Kolona po kojoj se uparuju predmer i ponuda (zatim šifra / rb). Ako header nije „opis/naziv“, izaberite pravu kolonu. Izmena ponovo uparuje stavke; izabrane cene ostaju.</td></tr>
                        <tr><td><strong>Jedinična cena</strong></td><td>Kolona predmera na koju ide FI. Prvo kolone koje liče na cenu, zatim ostale.</td></tr>
                        <tr><td><strong>Količina</strong> i <strong>Cena ukupno</strong></td><td>U bloku <em>Formula obračuna i uparivanje</em>, pored opisa i jedinične. Izmena količine ili jedinične odmah računa ukupno reda: jedinična puta količina. Ako su rad i materijal razdvojeni i oba izabrana, ukupno je zbir jediničnih puta količina. Isto važi za predmer, ponudu i verziju.</td></tr>
                        <tr><td><strong>Sheetovi rekapitulacije</strong></td><td>Kućice kolona zbira na sheetu koji je rekapitulacija.</td></tr>
                        <tr><td><strong>Formula obračuna</strong></td><td>Opis, jedinična, količina i cena ukupno. Jedinična u predmeru prima zbir izabranih jediničnih, pa FI. Ukupno reda je taj iznos puta količina, odmah. Svaka izmena računa vezane Excel formule i rekapitulaciju sheeta. <strong>Obradi formule</strong> računa samo otvoreni sheet. Svaka izmena u Postavci se čuva odmah.</td></tr>
                    </tbody>
                </table>
                <h3>Postavke — namena sheeta i kolona</h3>
                <p>Postavke kažu programu šta je koji sheet i koja kolona ulazi u obračun. Bez toga grid pogađa po nazivu zaglavlja.</p>
                <table class="table table-sm table-bordered">
                    <thead class="table-light">
                        <tr><th>Postavka</th><th>Šta važi sada</th></tr>
                    </thead>
                    <tbody>
                        <tr><td><strong>Oznaka sheeta</strong></td><td>Na listi sheetova predmera, po fajlu i sheetu: <em>Bez oznake</em>, <em>Samo materijal</em>, <em>OPIS</em>, <em>LEGENDA</em>, <em>Prilog</em>, <em>Rekapitulacija</em>. OPIS, LEGENDA, Prilog i Rekapitulacija nisu pozicije za izbor cene. Uz oznaku stoje <em>Spreman</em> i komentar sheeta.</td></tr>
                        <tr><td><strong>Kolone obračuna</strong></td><td>U bloku Postavka, jedan izbor za celu analizu, po nazivu zaglavlja: opis (uparivanje), jedinična, količina, cena ukupno. Ako predmer ima odvojene kolone, uključuje se uparivanje JC rada i JC materijala. Isti naziv važi na svakom sheetu koji ga ima.</td></tr>
                        <tr><td><strong>Po sheetu</strong></td><td>Ako jedinica mere, količina, cena ukupno ili jedinična nisu prepoznate na tom sheetu, izaberite kolonu u bloku <em>Po sheetu — potvrda kolona</em>. Prazno ostaje automatski. Tu su i varijante <em>jedinična cena rada</em> i <em>jedinična cena materijala</em>: kad su obe izabrane, ukupno je njihov zbir puta količina.</td></tr>
                        <tr><td><strong>Sheetovi rekapitulacije</strong></td><td>Već po sheetu: kućice kolona koje ulaze u zbir tog rekap sheet-a.</td></tr>
                    </tbody>
                </table>
                <p class="mb-0">Potvrda kolona je po sheetu za jedinicu mere, količinu, ukupno, jediničnu, jediničnu rada i jediničnu materijala. Oznaka sheeta (pozicije, rekapitulacija, opis, legenda, prilog, samo materijal) i dalje stoji na listi sheetova predmera.</p>
                <h3>Filteri redova i rad u tabeli</h3>
                <table class="table table-sm table-bordered">
                    <thead class="table-light">
                        <tr><th>Dugme</th><th>Šta radi</th></tr>
                    </thead>
                    <tbody>
                        <tr><td><strong>Sve</strong> / <strong>Nove</strong> / <strong>Samo u predmeru</strong></td><td>Sve pozicije, stavke iz ponude bez para u predmeru, ili stavke predmera bez para u ponudi.</td></tr>
                        <tr><td><strong>Fali rad, materijal ili količina</strong></td><td>Skoči na pozicije gde fali rad, materijal ili količina. F3 i strelice idu na sledeću.</td></tr>
                        <tr><td><strong>Naknadna pozicija</strong></td><td>Redovi ubačeni ručno.</td></tr>
                        <tr><td>Ikone na ponudi</td><td>Izmenjen opis, Δ cena i Δ količina nisu posebni filteri. Stoje kao ikone na koloni ponude. Filter Δ isporuka je isključen.</td></tr>
                        <tr><td><strong>Selektuj ćelije</strong></td><td>Režim kopiranja. Jedan klik = ćelija, zeleno. Shift = pravougaonik. Ctrl = dodaj ili skini ćeliju. Dugme tada piše <em>Kopiraj (broj)</em> i stavlja oznaku u clipboard. <strong>Prekini kopiranje</strong> ili Escape gasi režim. Dok traje, olovka, stoperica, unos, dupli klik za cenu i pečat ne rade.</td></tr>
                        <tr><td><strong>Pronađi vrednost…</strong></td><td>Pretraga teksta ili broja u ćelijama (kao Find u Excelu). Pogodci: svetložuta pozadina; trenutni: svetloplava. Brojač npr. <em>3 / 12</em>. <kbd>Ctrl</kbd>+<kbd>F</kbd> / <kbd>Cmd</kbd>+<kbd>F</kbd> fokusira polje. <kbd>F3</kbd> / ↓ sledeći, <kbd>Shift</kbd>+<kbd>F3</kbd> / ↑ prethodni. <kbd>Escape</kbd> briše pretragu. Brojevi se porede i u različitim formatima. Ako je pogodak na drugom sheet tabu, tab se otvara.</td></tr>
                        <tr><td>Pečat pored naziva ponude</td><td>Poseban izbor, nije zelena selekcija za kopiranje. Klik na pečat označava jedinične cene te ponude tamnim okvirom. Traka iznad tabele broji ih i ima <strong>Potvrdi pečat</strong> i <strong>Otkaži</strong>. Dok pečat traje, <strong>Selektuj ćelije</strong> je neaktivno. <strong>FI % za pečat</strong> u prozoru računa izlaznu jediničnu: jedinična puta (1 + FI / 100). Ako nijedna jedinična nije označena, u prozoru stoji <em>Sve jedinične ove ponude</em>.</td></tr>
                        <tr><td>Ikona clipboard u zaglavlju kolone</td><td>Van režima kopiranja: cela kolona svih redova.</td></tr>
                        <tr><td>Dupli klik na jediničnu cenu ponude</td><td>Bira tu ponudu za poziciju. Drugi dupli klik na istu je skida. Tip ponude određuje slot (puna, samo rad, samo materijal). Rad i materijal mogu biti dve ponude. Bez FI izbor ne prolazi. Jedinična i ukupno u predmeru se upišu odmah (zbir, pa FI). Vezane formule i rekapitulacija sheeta krenu u istom prolazu.</td></tr>
                        <tr><td><strong>1. Obradi formule</strong></td><td>Prvi korak. Računa formule samo na sheetu koji je otvoren: jedinične, ukupno i zbirne ćelije tog sheeta. U zbir ulazi poslednja uneta vrednost. Drugi sheet ostaje na poslednjem obračunu dok ga ne otvoriš i ne klikneš ponovo. Svaka izmena već računa formule koje je čitaju.</td></tr>
                        <tr><td><strong>2. Učitaj rekapitulaciju</strong></td><td>Drugi korak. Ne računa. Otvara Excel sheet rekapitulacije da se pročitaju zbirovi posle prvog dugmeta.</td></tr>
                        <tr><td><strong>3. FI lista po sheetovima</strong></td><td>Treći korak. Snima uporedni zbir po sheetu, bez FI i sa FI, iz poslednjih jediničnih, količina i FI. Nije Excel prolaz. Lista na ekranu drži poslednji snimak dok se ovo dugme, ili Osveži na listi analiza, ne klikne. U tabeli <strong>Međuzbirovi i podgrupe ispod predmera</strong> broj pored naziva grupe je broj različitih pozicija u tom zbiru. Vidi se od dve. Bez broja je tačno jedna pozicija, a šifra se na redu ne ispisuje. Broj ukupnog reda nije zbir brojeva podgrupa, jer ista pozicija ulazi i u svoju grupu i u red koji je sabira.</td></tr>
                        <tr><td>Dupli klik na cenu predmera</td><td>Zadržava cenu investitora.</td></tr>
                        <tr><td>Olovka na ćeliji</td><td>Na jediničnoj ceni predmera otvara izmenu FI i iznosa. Na ostalim kolonama predmera čuva izmenu u ćeliji: original ostaje, izmena je ispod. Čuva se na izlasku iz polja ili na Enter. Escape vraća prethodni tekst. <strong>Otkaži</strong> zatvara unos.</td></tr>
                        <tr><td>Stoperica</td><td>Prozor <em>Istorija izmena</em> za tu ćeliju: ko je upisao, kada, i koji tekst. Najnovija je prva. Vidi se kad izmena postoji. Brisanje ostaje u istoriji kao <em>Obrisano</em>.</td></tr>
                        <tr><td>Plus na početku reda</td><td>Naknadna pozicija odmah ispod tog reda.</td></tr>
                        <tr><td><strong>Sheet predmera</strong></td><td>Padajuća lista: koji sheet ulazi u filter. Iznad grida su i <strong>tabovi</strong> (jedan sheet + rekapitulacija; dugme <em>Svi</em> prikazuje sve). Rekapitulacija sabira sheetove označene kao spremni.</td></tr>
                        <tr><td>Oko pored fajla ili ponude</td><td>Sakriva tu kolonu. Izbor se pamti za vas.</td></tr>
                        <tr><td><strong>Čitaj komentare</strong></td><td>Nalazi AI analize tenderske dokumentacije, ako je odrađena.</td></tr>
                        <tr><td><strong>Sheetovi ponuda</strong></td><td>Po sheetu: spremnost i komentar. Značka broji koliko je sheetova spremno.</td></tr>
                        <tr><td><strong>Dodaj ponudu u ovu obradu</strong></td><td>Dokumenti sa liste upita koji još nisu u gridu. Ctrl bira više. <strong>Dodaj u obradu</strong> ih ubacuje; već izabrane cene ostaju.</td></tr>
                        <tr><td><strong>Dodaj ponudu za ručnu kalkulaciju</strong></td><td>Vidi se dok izlazna nije objavljena. Prozor traži oznaku, partnera (opciono) i tip: Rad, Materijal, ili Rad i materijal. U gridu kolona nosi bedž <em>Ručna kalkulacija</em>. Opis, jedinica, količina i ostale kolone od opisa nadalje prate predmer tog sheeta. Jedinična cena je prazna dok se ne upiše.</td></tr>
                        <tr><td>Olovka i digitron na jediničnoj ceni</td><td>Olovka na ponudi čuva tekst odmah. Ako taj tekst ima znak =, jedinična cena je broj posle poslednjeg =. Digitron je na kolonama ponude i na jediničnoj predmera: brojevi, + − × ÷, <strong>zagrade ( )</strong>, zarez. <strong>=</strong> izračuna izraz (npr. <code>(120+30)×1,1=165</code>). <strong>Sačuvaj izraz</strong> čuva celu formulu. Ako je cena ponude izabrana, predmer te pozicije se odmah preračuna (zbir, FI, ukupno). Digitron na predmeru upisuje taj broj kao jediničnu ćelije, ukupno je jedinična puta količina. Olovka na predmeru otvara FI i iznos. Kad je FI jednom unesen, isti prozor ga menja ponovo. Svaka izmena računa vezane formule i rekapitulaciju sheeta.</td></tr>
                        <tr><td><strong>Ručni unos cena (bez Excela)</strong></td><td>Količina je iz predmera. Unosi se jedinična. Ukupno u prozoru je jedinična puta količina. <strong>Sačuvaj cene</strong> upisuje. <strong>Otkaži</strong> zatvara.</td></tr>
                        <tr><td><strong>Sačuvaj red</strong> / <strong>Na kraj</strong></td><td>Snimanje ručno ubačene pozicije, ili ubacivanje na kraj tabele.</td></tr>
                    </tbody>
                </table>
                <p class="mb-0">Zeleno obaveštenje <em>Izlazna ponuda je objavljena</em> znači da je dokument obrade gotov. U tom stanju količine za Gantt izvođenja prvo dolaze iz ove obrade, po kooperantu: stavka je rad, materijal, ili oba. Excel ponude se čita ako gotova obrada za tog kooperanta nema izabranih redova.</p>
            </section>

            <section class="uput-block">
                <h2>11. Redosled jednog dokumenta</h2>
                <ol class="mb-0">
                    <li>Fajl je na listi upita.</li>
                    <li>Na analizi otvorite ime fajla i proverite tip, vrednost i kategoriju ponude.</li>
                    <li>Po potrebi: <strong>Anotiraj</strong> (napomena, pa potpis saglasnosti, revizije ili odbijanja) ili <strong>Saglasnost</strong> kao gotov upload.</li>
                    <li>Kućica <strong>Uračunato</strong> ako fajl ulazi u izlaznu ponudu.</li>
                    <li>Kućica <strong>Odobrena</strong>, izbor ko odobrava, pa na dnu kartice <strong>Sačuvaj odobrenu ponudu</strong>.</li>
                    <li><strong>Obrada</strong> vezuje Excel stavke tog fajla na šifarnik.</li>
                    <li><strong>Poređenje Excel</strong> bira cene po poziciji. Svaka izmena računa vezane formule i rekapitulaciju sheeta. <strong>Obradi formule</strong> računa samo otvoreni sheet. <strong>Sačuvaj verziju</strong>, zatim <strong>Objavi</strong> kad je dokument gotov.</li>
                </ol>
            </section>
        </div>
    </div>
</div>

<style>
    .uput-stampa h2 {
        font-size: 1.15rem;
        font-weight: 700;
        margin: 0 0 .6rem;
        padding-bottom: .25rem;
        border-bottom: 1px solid #dee2e6;
    }
    .uput-stampa h3 {
        font-size: 1rem;
        font-weight: 650;
        margin: 1rem 0 .4rem;
    }
    .uput-stampa .uput-block { margin-bottom: 1.5rem; }
    .uput-stampa table { font-size: .92rem; }
    .uput-stampa td:first-child { width: 32%; }
    @media print {
        .no-print,
        .ui-sidebar,
        .ui-sidebar-toggle,
        .ui-sidebar-overlay,
        .ui-sidebar-collapse { display: none !important; }
        .ui-level2-shell { margin: 0 !important; padding: 0 !important; }
        .uput-stampa { padding: 0 !important; }
        .uput-stampa a { color: #000; text-decoration: none; }
        .uput-block { break-inside: auto; }
        h2, h3, tr { break-inside: avoid; break-after: avoid; }
        tr { break-inside: avoid; }
        table { break-inside: auto; }
        body { background: #fff !important; }
        @page { margin: 14mm; }
    }
</style>
@endsection
