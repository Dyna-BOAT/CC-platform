@php
    $rows = $rows ?? [];
    $showNabavka = $showNabavka ?? true;
    $showAkcizaAction = $showAkcizaAction ?? false;
    $akcizaOn = $akcizaOn ?? false;
    $akcizaProject = $akcizaProject ?? ($project ?? null);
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
                @if($showAkcizaAction)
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
                        @if(! empty($row['akcizacioni_trosak']))
                            <div><span class="badge bg-dark">Akcizacioni trošak firme</span></div>
                        @endif
                    </td>
                    <td class="text-end">{{ number_format((float) ($row['kolicina'] ?? 0), 2, ',', '.') }}</td>
                    <td>{{ $row['grupa'] ?? '—' }}</td>
                    <td>
                        @if(! empty($row['akcizacioni_trosak']))
                            <span class="badge bg-dark">Akciza firme</span>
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
                    @if($showAkcizaAction)
                        <td class="text-nowrap">
                            @if($akcizaProject && ! empty($row['dinamika_id']))
                                <form method="POST"
                                      action="{{ route('plan-ugovaranja.gantt-akcizacioni.toggle', [$akcizaProject, $row['dinamika_id']]) }}"
                                      class="d-inline">
                                    @csrf
                                    <input type="hidden" name="akcizacioni_trosak" value="{{ $akcizaOn ? 0 : 1 }}">
                                    <button type="submit"
                                            class="btn btn-sm {{ $akcizaOn ? 'btn-outline-secondary' : 'btn-outline-dark' }}"
                                            onclick="return confirm('{{ $akcizaOn ? 'Ukloniti labelu akcizacioni trošak firme sa ove pozicije?' : 'Označiti poziciju kao akcizacioni trošak firme (ne ide u ugovor za izvođenje)?' }}');">
                                        {{ $akcizaOn ? 'Ukloni labelu' : 'Akcizacioni trošak' }}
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
