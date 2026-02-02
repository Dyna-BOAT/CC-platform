<div class="nav-item dropdown position-relative" style="padding-left:20px;">
    <a class="nav-link dropdown-toggle d-flex align-items-center btn-outline-dark" 
    href="#" id="notificationsDropdown" 
    style="padding:10px; border-radius: 15px; background-color:#ffd400;"
    data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-bell" style="font-size: 1.3rem;"></i>🔔
        @php
        $notifications = Auth::user()?->unreadNotifications()->take(5)->get() ?? collect();
        @endphp
        @if($notifications->count() > 0)
        <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
            {{ $notifications->count() }}
            <span class="visually-hidden">nepročitana obaveštenja</span>
        </span>
        @endif
    </a>

    <div class="dropdown-menu dropdown-menu-end shadow-lg" aria-labelledby="notificationsDropdown" style="min-width: 420px; max-height: 600px; overflow-y: auto; padding-left:5px; padding-right:5px;">
        <h6 class="dropdown-header bg-light fw-bold text-center text-primary">
            Obaveštenja (poslednjih 5)
        </h6>

        @forelse($notifications as $notification)
        <div class="list-group-item list-group-item-action {{ $notification->read_at ? 'bg-light' : 'bg-white' }} p-0">
            <div class="d-flex justify-content-between align-items-start" style="border-bottom:1px solid darkgray;">
                <a href="{{ $notification->data['url'] ?? '#' }}" class="flex-grow-1 text-decoration-none text-dark p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div class="flex-grow-1">
                            <h6 class="mb-1 text-dark fw-semibold">
                                {{ $notification->data['title'] ?? 'Nova notifikacija' }}
                            </h6>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <p class="mb-0 text-muted small">
                                    {{ $notification->data['message'] ?? '' }}
                                </p>
                                @if(!empty($notification->data['iz_importa']))
                                <span class="badge bg-primary" title="Verzija kreirana iz Excel importa"><i class="bi bi-file-earmark-excel"></i> Import</span>
                                @else
                                <span class="badge bg-secondary" title="Verzija kreirana ručnim izmenama"><i class="bi bi-pencil"></i> Izmene</span>
                                @endif
                            </div>
                            @if(!empty($notification->data['izmene']) && count($notification->data['izmene']) > 0)
                            <div class="mt-2">
                                <small class="text-warning d-block mb-2"><strong>📋 Izmene ({{ $notification->data['izmene_count'] ?? count($notification->data['izmene']) }}):</strong></small>
                                @if(count($notification->data['izmene']) > 1)
                                <div class="table-responsive" style="max-height: 150px; overflow-y: auto;">
                                    <table class="table table-sm table-bordered small mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 40%;">Stavka</th>
                                                <th>Izmena</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach(array_slice($notification->data['izmene'], 0, 3) as $izmena)
                                            <tr>
                                                <td class="fw-semibold">{{ $izmena['opis'] ?? '' }}</td>
                                                <td class="text-muted">{{ $izmena['izmena'] ?? '' }}</td>
                                            </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                @if(count($notification->data['izmene']) > 3)
                                <small class="text-muted fst-italic d-block mt-1 text-center">... i još {{ count($notification->data['izmene']) - 3 }} izmena</small>
                                @endif
                                @else
                                <div class="alert alert-light small mb-0 p-2">
                                    <strong>{{ $notification->data['izmene'][0]['opis'] ?? '' }}</strong><br>
                                    <span class="text-muted">{{ $notification->data['izmene'][0]['izmena'] ?? '' }}</span>
                                </div>
                                @endif
                            </div>
                            @endif
                            <small class="text-secondary mt-2 d-block">
                                📅 {{ $notification->created_at->diffForHumans() }}
                            </small>
                        </div>
                    </div>
                </a>

                <div class="d-flex flex-column align-items-center gap-2 p-2">
                    @if(!$notification->read_at)
                    <span class="badge bg-danger rounded-pill">Novo</span>
                    <form method="POST" action="{{ route('notifications.markAsRead', $notification->id) }}" class="m-0">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-warning" title="Označi kao pročitano" data-bs-toggle="tooltip">
                            <i class="bi bi-check2"></i>
                        </button>
                    </form>
                    @else
                    <form method="POST" action="{{ route('notifications.markAsUnread', $notification->id) }}" class="m-0">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-dark" title="Označi kao nepročitano" data-bs-toggle="tooltip">
                            <i class="bi bi-envelope"></i>
                        </button>
                    </form>
                    @endif
                </div>
                <hr>
            </div>
        </div>
        @empty
        <div class="dropdown-item text-center text-muted py-3">
            Nema novih obaveštenja
        </div>
        @endforelse

        <div class="dropdown-divider"></div>

        <a href="{{ route('notifications.index') }}" class="dropdown-item text-center text-primary fw-semibold">
            🔍 Vidi sva obaveštenja
        </a>
    </div>
</div>