@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-lg-11 col-xl-10">
            <div class="card shadow-sm">
                <div class="card-header bg-info text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h4 class="mb-0"><i class="bi bi-table"></i> Uputstvo: Analiza ponuda — poređenje Excela</h4>
                    <a href="{{ route('uputstvo.index') }}" class="btn btn-sm btn-light">← Sva uputstva</a>
                </div>
                <div class="card-body">
                    <p class="lead mb-3">
                        Sa strane <strong>Analiza ponuda</strong> dugme <code>Poređenje Excel</code> otvara obradu:
                        predmer investitora i pristigle Excel ponude u jednoj tabeli.
                        Svaka stavka ispod je jedna funkcija tog ekrana.
                    </p>
                    <p class="mb-3">
                        Saglasnost, odobrenje i anotacija fajla ostaju na analizi ponuda.
                        To je opisano u uputstvu
                        <a href="{{ route('uputstvo.pracenje-ponuda') }}">Praćenje ponuda i saglasnosti</a>.
                    </p>
                    <div class="alert alert-warning">
                        <strong>Obračun.</strong>
                        Izabrana jedinična ide u nultu kalkulaciju bez FI. Jedan FI, iz kolone ispred nulte, dodaje se na tu nultu jediničnu. FI se ne čuva na ponudi.
                        Svaka izmena ponovo računa vezane Excel formule, zbirne ćelije i rekapitulaciju sheeta. U njih ulazi poslednja uneta vrednost.
                        Redosled za tačan obračun: <strong>1. Obradi formule</strong> računa samo sheet koji je otvoren. Za drugi sheet otvori ga i klikni ponovo.
                        <strong>2. Učitaj rekapitulaciju</strong> ne računa, samo otvara Excel sheet da se zbirovi pročitaju.
                        <strong>3. FI lista po sheetovima</strong> i <strong>Osveži</strong> snimaju uporedni zbir po sheetu, bez FI i sa FI. Lista se menja tek tim klikom.
                        U međuzbirovima broj pored naziva grupe je broj različitih pozicija u tom zbiru. Vidi se od dve. Bez broja je tačno jedna pozicija. Broj ukupnog reda nije zbir brojeva podgrupa.
                        FI na jediničnoj predmera, kad je jednom unesen, ponovo se menja olovkom ili klikom na procenat.
                    </div>

                    <div class="accordion" id="analizaPoredjenjeAccordion">

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-otvaranje">
                                <button class="accordion-button" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-otvaranje" aria-expanded="true">
                                    1. Otvaranje poređenja
                                </button>
                            </h2>
                            <div id="ap-c-otvaranje" class="accordion-collapse collapse show" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <ol class="mb-0">
                                        <li>Na projektu otvorite <strong>Analiza ponuda</strong>.</li>
                                        <li>Gore desno kliknite <code>Poređenje Excel</code>.</li>
                                        <li>Unesite naslov. Označite Excel dokumente iz tenderske dokumentacije koje želite u poređenje (ne morate sve).</li>
                                        <li>Izaberite pristigle Excel ponude i pokrenite poređenje. Veliki grid se otvara po sheetu — manje fajlova = brže.</li>
                                    </ol>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-marza">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-marza">
                                    2. FI iz TEP 0
                                </button>
                            </h2>
                            <div id="ap-c-marza" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <p>Polje <strong>FI % (TEP 0)</strong> samo prikazuje procenat sa tendera. Ovde se ne kuca.</p>
                                    <ul class="mb-0">
                                        <li>Dok piše <em>nije unesen</em>, cena u predmeru se ne može izabrati.</li>
                                        <li>Link <code>Izmena na TEP 0</code> vodi na listu tendera, gde se procenat unosi.</li>
                                        <li>FI ide samo na jediničnu cenu. Ukupno je ta jedinična pomnožena količinom iz predmera.</li>
                                        <li>Pored je format broja posle FI. Izmena se čuva odmah.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-formula">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-formula">
                                    3. Formula obračuna i kolona za FI
                                </button>
                            </h2>
                            <div id="ap-c-formula" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <p>Iznad tabele, blok <strong>Kolone predmera</strong> (opis, cena, formula).</p>
                                    <ul class="mb-0">
                                        <li><strong>Opis pozicije</strong> — kolona po kojoj se <em>uparuju</em> predmer i ponuda (zatim šifra / redni broj). Prvo su kolone koje liče na opis / naziv, ispod ostale (npr. „Tekst radova“). Ako Excel nema standardan naziv, ovde izaberite pravu kolonu. Izmena ponovo uparuje stavke i čuva već izabrane cene.</li>
                                        <li>Red u predmer sheet-u prepoznaje se kao pozicija ako ima vrednost u označenoj koloni za <strong>JM ili količinu</strong> (ili u obe); opis i šifra nisu dodatni uslov. Zbirni redovi i sheetovi rekapitulacije ostaju izuzeci.</li>
                                        <li><strong>Jedinična cena</strong> — kolona predmera na koju se dodaje FI. Prvo su kolone koje liče na cenu, ispod su sve ostale.</li>
                                        <li><strong>Formula obračuna</strong> — tri kolone predmera tendera u gridu:
                                            jedinična (npr. PRICE / CENA), količina (npr. QUANTITY / KOLIČINA) i cena ukupno.
                                            U zaglavlju te kolone dobijaju iste oznake.</li>
                                        <li>Ispred ponuda uvek stoje kolona <strong>FI</strong> i kolone <strong>nulte kalkulacije</strong> (isti skup kao ručna kalkulacija, bez opisa). U nultu jediničnu ide sirovi izbor. FI se dodaje samo na tu nultu jediničnu. Podrazumevani procenat je TEP 0. Ako nije unesen, piše <em>nije unesen</em>, a nulta i dalje prima sirovu cenu.</li>
                                        <li>Sa FI je nulta jedinična puta (1 + FI/100). Taj obračun se upisuje u jediničnu i ukupno predmera, i odatle ulazi u formule, rekapitulaciju, FI listu i izlaznu. Ako procenat nije sačuvan, u predmer ulazi sirova nulta jedinična.</li>
                                        <li>Ista kolona ukupno kod ponude ostaje iznos iz fajla ponude. Obračun sa FI ne ide tamo.</li>
                                        <li><strong>Sheetovi rekapitulacije</strong> — čekirajte kolone zbira na sheetu koji je rekapitulacija, ne pozicija.</li>
                                        <li>Svaka izmena u ovom bloku se čuva odmah i osveži tabelu.</li>
                                        <li><strong>Po sheetu</strong> — ako JM, količina, ukupno ili jedinična nisu prepoznati, izaberite kolonu za taj sheet. Prazno je automatski. Jedinična rada i jedinična materijala su posebne kolone: ukupno je njihov zbir puta količina.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-sheet">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-sheet">
                                    4. Sheet predmera
                                </button>
                            </h2>
                            <div id="ap-c-sheet" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">Padajuća lista <strong>Sheet predmera</strong> iznad tabele menja koji sheet ulazi u poređenje / filter. Tabela i popunjenost u gridu važe za taj izbor.</p>
                                    <p class="mb-2">Iznad grida, kad ima više sheetova, stoje <strong>tabovi</strong> (jedan sheet po kliku). Podrazumevano je otvoren prvi sheet sa pozicijama, a <strong>rekapitulacija</strong> ostaje vidljiva. Dugme <code>Svi</code> prikazuje sve sheetove odjednom.</p>
                                    <p class="mb-0">U bloku <strong>Tenderska dokumentacija</strong> po fajlu i sheetu stoje uloga sheeta, oznaka <em>Spreman</em> i komentar. Sheetovi <em>opis</em>, <em>legenda</em>, <em>prilog</em> i <em>rekapitulacija</em> nisu pozicije za izbor cene. Rekapitulacija sabira sheetove označene kao spremni.</p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-filter">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-filter">
                                    5. Filteri redova
                                </button>
                            </h2>
                            <div id="ap-c-filter" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <ul class="mb-0">
                                        <li><code>Sve</code> — sve pozicije aktivnog sheeta.</li>
                                        <li><code>Nove</code> — stavke koje postoje u ponudi, a nema ih u predmeru.</li>
                                        <li><code>Samo u predmeru</code> — stavke investitora bez para u ponudi.</li>
                                        <li><code>Fali rad, materijal ili količina</code> — skok na te pozicije. F3 i strelice idu dalje.</li>
                                        <li><code>Naknadna pozicija</code> — red ubačen ručno, ispod postojeće stavke.</li>
                                        <li>Izmenjen opis, Δ cena i Δ količina su ikone na koloni ponude, ne filter dugmad. Filter Δ isporuka je isključen.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-find">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-find">
                                    6. Pretraga po vrednosti
                                </button>
                            </h2>
                            <div id="ap-c-find" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">Pored filtera je polje <strong>Pronađi vrednost…</strong> — traži tekst ili broj u ćelijama predmera i ponuda (kao Find u Excelu).</p>
                                    <ul class="mb-0">
                                        <li>Dok kucate, ćelije koje se poklapaju dobijaju <strong>svetložutu</strong> pozadinu (žuti okvir).</li>
                                        <li><strong>Trenutni</strong> pogodak (na koji skočite) je <strong>svetloplav</strong> (plavi okvir). Brojač pored piše npr. <em>3 / 12</em>.</li>
                                        <li><kbd>Ctrl</kbd>+<kbd>F</kbd> (ili <kbd>Cmd</kbd>+<kbd>F</kbd> na Macu) fokusira polje.</li>
                                        <li><kbd>Enter</kbd> ili dugme ↓ / <kbd>F3</kbd> — sledeći pogodak. <kbd>Shift</kbd>+<kbd>Enter</kbd> / ↑ / <kbd>Shift</kbd>+<kbd>F3</kbd> — prethodni.</li>
                                        <li><kbd>Escape</kbd> briše pretragu i skida oznake.</li>
                                        <li>Brojevi se porede i kad su drugačije formatirani (npr. <code>1.234,56</code> i <code>1234.56</code>).</li>
                                        <li>Ako je pogodak na drugom sheet tabu, taj tab se otvara automatski.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-izbor">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-izbor">
                                    7. Izbor cene (dupli klik)
                                </button>
                            </h2>
                            <div id="ap-c-izbor" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <ul class="mb-0">
                                        <li>Dupli klik na jediničnu cenu ponude bira tu ponudu za poziciju. Drugi dupli klik na istu je skida.</li>
                                        <li>Dupli klik na cenu predmera zadržava cenu investitora.</li>
                                        <li>Tip ponude određuje slot: puna ponuda, samo rad ili samo materijal. Rad i materijal mogu biti dve različite ponude.</li>
                                        <li>Izbor ne traži unet FI. Ponuda se pamti samo kao izabrana. FI se ne čuva na ponudi.</li>
                                        <li>Izabrana jedinična, ili zbir izabranih, upisuje se u <strong>nultu kalkulaciju</strong> bez FI. Ukupno nulte je taj zbir puta količina predmera.</li>
                                        <li>Izbor se čuva odmah. Dugme <code>Sačuvaj verziju</code> pravi snimak, ne čeka se za sam izbor.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-olovka">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-olovka">
                                    8. Olovka i stoperica (izmena ćelije)
                                </button>
                            </h2>
                            <div id="ap-c-olovka" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <ul class="mb-0">
                                        <li><strong>Olovka</strong> otvara polje na toj ćeliji. Tekst se čuva čim izađete iz polja ili pritisnete Enter. Escape vraća prethodni tekst. <code>Otkaži</code> zatvara unos bez čuvanja.</li>
                                        <li><strong>Stoperica</strong> otvara prozor <em>Istorija izmena</em> za tu ćeliju. Svaki upis olovkom ili digitronom ostaje: ko, kada i tekst. Najnovija izmena je prva. Brisanje je red <em>Obrisano</em>.</li>
                                        <li>Ćelija predmera može da se izmeni i kad nijedna ponuda nije izabrana. Ta uneta vrednost ulazi u formule. Svaka izmena ćelije ponovo računa formule koje je čitaju, zbir tog reda i rekapitulaciju sheeta. U njih ulazi poslednja uneta vrednost. Ako je izmena na jediničnoj već izabrane ponude, predmer se preračuna: zbir sirovih jediničnih, zatim FI (ako se FI rada i materijala razlikuje, svaka ponuda dobije svoj FI). Ukupno reda je ta jedinična puta količina.</li>
                                        <li>Dupli klik na tu brojčanu izmenu bira nju kao cenu, umesto iznosa iz fajla ponude.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-rucni">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-rucni">
                                    9. Ručni unos jedinične cene
                                </button>
                            </h2>
                            <div id="ap-c-rucni" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <p class="mb-2">Blok <strong>Ručni unos cena (bez Excela)</strong> otvara prozor za ponudu koja nema Excel, ili za dopunu.</p>
                                    <ul class="mb-0">
                                        <li>Količina je iz predmera. Unesite jediničnu. Ukupno u prozoru se popuni samo (jedinična × količina).</li>
                                        <li>Ako je ta ponuda već izabrana na poziciji, predmer odmah uzme novu jediničnu, sabere izabrane jedinične, doda FI i upiše ukupno. Vezane formule i rekapitulacija sheeta krenu u istom prolazu.</li>
                                        <li>Plus na početku reda ubacuje naknadnu poziciju odmah ispod tog reda. Unos ima iste kolone kao taj predmer.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-kopiraj">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-kopiraj">
                                    10. Kopiranje ćelija i cele kolone
                                </button>
                            </h2>
                            <div id="ap-c-kopiraj" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <p><code>Selektuj ćelije</code> uključuje režim označavanja. Dok traje, olovka, stoperica, unos, dupli klik za cenu i kopiranje cele kolone ne rade, da se ništa slučajno ne izmeni.</p>
                                    <ul class="mb-3">
                                        <li>Jedan klik označava ćeliju.</li>
                                        <li>Shift pravi pravougaonik od prve do ove ćelije.</li>
                                        <li>Ctrl dodaje ili skida jednu ćeliju.</li>
                                        <li>Dugme tada piše <code>Kopiraj (broj)</code> i stavlja oznaku u clipboard, tako da Excel dobije jednu ćeliju po polju.</li>
                                        <li><code>Prekini kopiranje</code> ili Escape gasi režim bez kopiranja.</li>
                                    </ul>
                                    <p class="mb-0">Ikona clipboard u zaglavlju kolone, van tog režima, kopira celu kolonu svih redova. Zelena selekcija je samo za kopiranje. Pečat pored naziva ponude otvara svoj izbor: označavaju se jedinične cene te ponude, tamnim okvirom, pa <code>Potvrdi pečat</code>. Dok traje pečat, kopiranje je neaktivno, i obrnuto. Ako nijedna jedinična nije označena, u prozoru stoji <em>Sve jedinične ove ponude</em>.</p>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-td">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-td">
                                    11. Tenderska dokumentacija i rekapitulacija
                                </button>
                            </h2>
                            <div id="ap-c-td" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <ul class="mb-0">
                                        <li>Blok <strong>Tenderska dokumentacija</strong> pokazuje fajlove predmera, popunjenost (izabrano / ukupno) i zbir sa FI.</li>
                                        <li>Oko pored fajla ili ponude sakriva tu kolonu u tabeli. Izbor se pamti za vas.</li>
                                        <li><strong>Rekapitulacija spremnih sheetova</strong> prikazuje sačuvan obračun za predmer sheetove označene kao spremne, sa popunjenošću i vrednošću. Zbir je količina izabrane kolone puta jedinična sa FI. U podnožju je ukupno svih tih sheetova.</li>
                                        <li>Otvaranje analize prikazuje sačuvanu rekapitulaciju i ne obračunava ponovo sve spremne sheetove. Ako obračun još ne postoji, prikazuje se obaveštenje.</li>
                                        <li>Redosled: <strong>1. Obradi formule</strong> računa formule sheeta koji je otvoren i u zbir stavlja poslednju unetu vrednost. Drugi sheet ostaje na svom poslednjem obračunu dok ga ne otvoriš i ne klikneš ponovo. <strong>2. Učitaj rekapitulaciju</strong> ne računa, otvara sheet rekapitulacije da se zbirovi pročitaju. <strong>3. FI lista po sheetovima</strong> snima uporedni zbir po sheetu, bez FI i sa FI. <strong>Osveži</strong> na listi analiza radi isti treći korak. Lista drži poslednji snimak dok se treći korak ne klikne.</li>
                                        <li>Jedinična upisana direktno u predmer ulazi u taj zbir i kad ponuda nije izabrana. Unos je cena bez FI. Sa FI je sačuvani TEP 0. Ako FI nije sačuvan, piše <em>nije unesen</em>. Kad je FI jednom unesen na jediničnoj predmera, olovka i procenat ponovo otvaraju izmenu.</li>
                                        <li>U tabeli <strong>Međuzbirovi i podgrupe ispod predmera</strong> broj pored naziva grupe je broj različitih pozicija koje su ušle u taj zbir. Isti broj se vidi tek kad ih ima dve ili više. Kad broja nema, u grupi je tačno jedna pozicija: iznos je ta pozicija, a šifra se na redu ne ispisuje. Broj pored ukupnog reda nije zbir brojeva podgrupa, jer ista pozicija ulazi i u svoju grupu i u red koji je sabira.</li>
                                        <li><code>Čitaj komentare</code> otvara nalaze AI analize dokumentacije, ako je odrađena.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-ponude">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-ponude">
                                    12. Sheetovi ponuda i dodavanje ponude
                                </button>
                            </h2>
                            <div id="ap-c-ponude" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <ul class="mb-0">
                                        <li><strong>Sheetovi ponuda</strong> — po sheetu dugme spremnosti i komentar. Značka gore broji koliko je sheetova spremno.</li>
                                        <li><strong>Dodaj ponudu u ovu obradu</strong> — dokumenti sa liste upita koji još nisu u poređenju. Izabrane cene ostaju.</li>
                                        <li><strong>Dodaj ponudu za ručnu kalkulaciju</strong> — dok izlazna nije objavljena. Prozor: oznaka, partner (opciono), tip Rad / Materijal / Rad i materijal. Kolona u gridu nosi bedž <em>Ručna kalkulacija</em>. Opis, jedinica i količina dolaze iz predmera tog sheeta; jedinična je prazna.</li>
                                        <li>Na jediničnoj ceni ponude <strong>olovka</strong> čuva tekst odmah. Broj posle poslednjeg znaka = je jedinična cena. <strong>Digitron</strong> je na kolonama ponude i na jediničnoj predmera: brojevi, + − × ÷, <strong>zagrade ( )</strong>, zarez. <code>=</code> izračuna izraz, npr. <code>(120+30)×1,1=165</code>. <code>Sačuvaj izraz</code> čuva celu formulu. Ako je cena ponude izabrana, predmer te pozicije se odmah preračuna (zbir, FI, ukupno) i otvori se pregled. Digitron na predmeru upisuje broj posle = kao jediničnu te ćelije, ukupno je ta cena puta količina, i otvara isti pregled. Svaka izmena računa vezane formule i rekapitulaciju sheeta. <strong>Obradi formule</strong> računa samo otvoreni sheet. Olovka na jediničnoj predmera otvara FI i iznos. Kad je FI jednom unesen, isti prozor ga menja ponovo.</li>
                                        <li>Na kartici ponude može se ostaviti komentar ekipe.</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="accordion-item">
                            <h2 class="accordion-header" id="ap-h-izlaz">
                                <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#ap-c-izlaz">
                                    13. Izlazna ponuda
                                </button>
                            </h2>
                            <div id="ap-c-izlaz" class="accordion-collapse collapse" data-bs-parent="#analizaPoredjenjeAccordion">
                                <div class="accordion-body">
                                    <ul class="mb-0">
                                        <li>Gore levo je <strong>Naša vrednost</strong>: količine investitora puta izabrane jedinične, sa FI, i procenat popunjenosti aktivnog sheeta.</li>
                                        <li><code>Preuzmi izlaznu (ZIP)</code> daje Excel fajlove predmera. Sheetovi i izgled ostaju kao kod investitora, a upisane su izabrane cene. Izbor je <strong>bez dodatnih pozicija</strong> ili <strong>sa dodatnim pozicijama</strong> (ručno ubaceni redovi ulaze u sheet). Dostupno je kad je za svaku poziciju pokriven rad i materijal (jedna puna ponuda ili posebno rad i posebno materijal).</li>
                                        <li><code>Sačuvaj verziju</code> pravi snimak obrade. <code>Objavi</code> otvara formu izlazne ponude i prilaže ZIP te varijante na Upload ponude. Tu se ponuda čuva, ili čuva i šalje mejlom. Posle čuvanja izmene na toj analizi više ne prolaze.</li>
                                        <li><code>Preuzmi dokument obrade</code> skida pregled onoga što je trenutno vidljivo u tabeli.</li>
                                    </ul>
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
