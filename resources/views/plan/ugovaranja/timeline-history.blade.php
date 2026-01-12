@extends('layouts.app')
@include('layouts.navigation')
@section('content')

<div style="margin-left: 50px; margin-right:30px !important;" class="row">
    <div class="col-12">
        <h2 class="mb-4">Timeline izmena - {{ $plan->grupaRadova->naziv ?? 'N/A' }}</h2>
        
        <!-- Info o planu -->
        <div class="alert alert-info mb-4">
            <div class="row">
                <div class="col-md-4">
                    <strong>Grupa radova:</strong> {{ $plan->grupaRadova->naziv ?? 'N/A' }}
                </div>
                <div class="col-md-4">
                    <strong>Vrsta radova:</strong> {{ $plan->vrstaRadova->naziv ?? 'N/A' }}
                </div>
                <div class="col-md-4">
                    <strong>Pozicija radova:</strong> {{ $plan->pozicijaRadova->naziv ?? 'N/A' }}
                </div>
            </div>
        </div>

        @if($history->isEmpty())
            <div class="alert alert-warning">
                Nema zapisane istorije izmena za ovaj plan ugovaranja.
            </div>
        @else
            <!-- Timeline -->
            <div class="timeline">
                @foreach($history as $change)
                    <div class="timeline-item mb-4 p-3 border rounded" style="border-left: 4px solid #007bff !important;">
                        <div class="row">
                            <div class="col-md-3">
                                <h6 class="mb-2">
                                    <span class="badge badge-primary">Verzija {{ $change->verzija_br }}</span>
                                </h6>
                                <small class="text-muted d-block">
                                    📅 {{ $change->created_at->format('d.m.Y H:i:s') }}
                                </small>
                                @if($change->user)
                                    <small class="text-muted d-block">
                                        👤 {{ $change->user->name ?? 'Nepoznat korisnik' }}
                                    </small>
                                @endif
                                <small class="text-muted d-block mt-2">
                                    {{ $change->change_type === 'import' ? '📥 Import' : '✏️ Ručna izmena' }}
                                </small>
                            </div>
                            <div class="col-md-9">
                                @php
                                    $changedFields = $change->getChangedFields();
                                @endphp
                                
                                @if(count($changedFields) > 0)
                                    <table class="table table-sm table-borderless">
                                        <thead>
                                            <tr class="border-bottom">
                                                <th>Polje</th>
                                                <th style="width: 35%;">Stara vrednost</th>
                                                <th style="width: 35%;">Nova vrednost</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($changedFields as $fieldName => $fieldChange)
                                                <tr>
                                                    <td>
                                                        <strong>{{ __("plan.fields.$fieldName") ?? ucfirst(str_replace('_', ' ', $fieldName)) }}</strong>
                                                    </td>
                                                    <td>
                                                        @if($fieldChange['old'] === null)
                                                            <span class="text-muted">-</span>
                                                        @else
                                                            <code class="bg-light p-2 d-block text-truncate">{{ $fieldChange['old'] }}</code>
                                                        @endif
                                                    </td>
                                                    <td>
                                                        @if($fieldChange['new'] === null)
                                                            <span class="text-muted">-</span>
                                                        @else
                                                            <code class="bg-light p-2 d-block text-truncate" style="background-color: #e8f5e9 !important;">{{ $fieldChange['new'] }}</code>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @else
                                    <p class="text-muted mb-0">Nema promenjena polja za ovu verziju.</p>
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <!-- Sažetak izmena -->
            <div class="mt-5 pt-4 border-top">
                <h4>Sažetak izmena</h4>
                @php
                    $allChanges = [];
                    foreach($history as $change) {
                        foreach($change->getChangedFields() as $field => $data) {
                            if(!isset($allChanges[$field])) {
                                $allChanges[$field] = [
                                    'count' => 0,
                                    'first' => $data['old'],
                                    'last' => $data['new']
                                ];
                            }
                            $allChanges[$field]['count']++;
                            $allChanges[$field]['last'] = $data['new'];
                        }
                    }
                @endphp
                
                <table class="table">
                    <thead>
                        <tr>
                            <th>Polje</th>
                            <th>Broj izmena</th>
                            <th>Početna vrednost</th>
                            <th>Trenutna vrednost</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($allChanges as $fieldName => $data)
                            <tr>
                                <td><strong>{{ __("plan.fields.$fieldName") ?? ucfirst(str_replace('_', ' ', $fieldName)) }}</strong></td>
                                <td><span class="badge badge-info">{{ $data['count'] }}</span></td>
                                <td><code>{{ $data['first'] }}</code></td>
                                <td><code style="background-color: #e8f5e9;">{{ $data['last'] }}</code></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <!-- Dugme nazad -->
        <div class="mt-4">
            <a href="{{ route('plan-ugovaranja-projekta', $plan->project_id) }}" class="btn btn-secondary">
                ← Nazad na plan ugovaranja
            </a>
        </div>
    </div>
</div>

<style>
    .timeline {
        position: relative;
    }

    .timeline-item {
        background-color: #f9f9f9;
        transition: all 0.3s ease;
    }

    .timeline-item:hover {
        background-color: #f0f7ff;
        box-shadow: 0 2px 8px rgba(0, 123, 255, 0.15);
    }

    code {
        font-size: 0.85rem;
        word-break: break-word;
        white-space: normal;
    }
</style>

@endsection
