@php
    $rows = $rows ?? [];
    $showNabavka = $showNabavka ?? true;
    $showAkvizacioniAction = $showAkvizacioniAction ?? false;
    $akvizacioniOn = $akvizacioniOn ?? false;
    $akvizacioniProject = $akvizacioniProject ?? ($project ?? null);
@endphp
<div class="table-responsive mt-1">
    <table class="table table-sm table-bordered align-middle mb-0" style="font-size:0.82rem;">
        <thead class="table-light">
            <tr>
                <th>POZ</th>
                <th>Šifra</th>
                <th>Opis</th>
                <th class="text-end">Kol.</th>
                <th>Grupa</th>
                <th>Izvođenje</th>
                <th>Podizvođač</th>
                @if($showNabavka)
                    <th>Plan nabavke</th>
                @endif
                @if($showAkvizacioniAction)
                    <th>Labela</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                <tr>
                    <td>{{ ($row['poz'] ?? '') !== '' ? $row['poz'] : '—' }}</td>
                    <td>{{ ($row['sifra'] ?? '') !== '' ? $row['sifra'] : '—' }}</td>
                    <td>
                        {{ \Illuminate\Support\Str::limit($row['opis'] ?: '—', 70) }}
                        @if(! empty($row['predmer_veza']))
                            <div class="small text-muted">{{ $row['predmer_veza'] }}</div>
                        @endif
                        @if(! empty($row['akvizacioni_trosak']))
                            <div><span class="badge bg-dark">Direktni troškovi</span></div>
                        @endif
                    </td>
                    <td class="text-end">{{ number_format((float) ($row['kolicina'] ?? 0), 2, ',', '.') }}</td>
                    <td>{{ $row['grupa'] ?? '—' }}</td>
                    <td>
                        @if(! empty($row['akvizacioni_trosak']))
                            <span class="badge bg-dark">Direktni troškovi</span>
                        @elseif(! empty($row['izvodjenje']))
                            <span class="badge bg-success">Ugovoreno</span>
                        @else
                            <span class="badge bg-danger">Nije</span>
                        @endif
                    </td>
                    <td>{{ $row['podizvodjac'] ?: '—' }}</td>
                    @if($showNabavka)
                        <td>
                            @if(! empty($row['na_planu_nabavke']))
                                <a href="{{ $row['nabavka_url'] }}">
                                    @if(! empty($row['nabavka_ugovoreno']))
                                        Ugovoreno sa dobavljačem
                                    @else
                                        Na planu
                                    @endif
                                </a>
                                @if(! empty($row['nabavka_partner']))
                                    <div class="small text-muted">{{ $row['nabavka_partner'] }}</div>
                                @elseif(! empty($row['nabavka_status']))
                                    <div class="small text-muted">{{ $row['nabavka_status'] }}</div>
                                @endif
                            @else
                                <span class="text-muted">Nema stavke</span>
                                @if(! empty($row['nabavka_url']))
                                    <a class="small d-block" href="{{ $row['nabavka_url'] }}">Plan nabavke</a>
                                @endif
                            @endif
                        </td>
                    @endif
                    @if($showAkvizacioniAction)
                        <td class="text-nowrap">
                            @if($akvizacioniProject && ! empty($row['dinamika_id']))
                                <form method="POST"
                                      action="{{ route('plan-ugovaranja.gantt-akvizacioni.toggle', [$akvizacioniProject, $row['dinamika_id']]) }}"
                                      class="d-inline">
                                    @csrf
                                    <input type="hidden" name="akvizacioni_trosak" value="{{ $akvizacioniOn ? 0 : 1 }}">
                                    <button type="submit"
                                            class="btn btn-sm {{ $akvizacioniOn ? 'btn-outline-secondary' : 'btn-outline-dark' }}"
                                            onclick="return confirm('{{ $akvizacioniOn ? 'Ukloniti labelu direktni troškovi sa ove pozicije?' : 'Označiti poziciju kao direktne troškove (ne ide u ugovor za izvođenje)?' }}');">
                                        {{ $akvizacioniOn ? 'Ukloni labelu' : 'Direktni troškovi' }}
                                    </button>
                                </form>
                            @endif
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
